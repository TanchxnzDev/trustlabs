<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\PackagePrice;
use Apps\customers\Models\Customer;
use Apps\jobs\Models\Job;
use Core\App;
use Core\Auth\Auth;
use Core\Http\Kernel;
use Core\Http\Request;
use Core\Security\Csrf;
use Core\Session\Session;

/** setUp() and the API client of the old WorkflowTests (tests_workflows.py), shared by the workflow test classes. */
trait WorkflowHarness
{
    private Kernel $kernel;
    private Session $session;
    private ?StaffUser $as = null;
    private StaffUser $admin;
    private StaffUser $front;
    private StaffUser $user;
    private Customer $customer;
    private Branch $branch;
    private array $data;

    private static function photo(): string
    {
        $im = imagecreatetruecolor(8, 8);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 0, 0));
        ob_start();
        imagepng($im);
        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    private static function uuid(): string
    {
        $h = bin2hex(random_bytes(16));
        return sprintf('%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Core\Conf\Settings::set('PROMPTPAY_RECEIVER_ID', '0812345678');
        $this->kernel = App::kernel();
        $mk = fn (string $name, string $role) => StaffUser::create(['username' => $name, 'password' => '!', 'role' => $role]);
        $this->admin = $mk('admin-test', 'admin');
        $this->front = $mk('front-test', 'front');
        $this->user = $mk('customer-test', 'customer');
        $this->customer = Customer::create(['user' => $this->user, 'full_name' => 'Test Customer', 'phone_number' => '0811111111', 'credit_balance' => '2000']);
        $this->branch = Branch::create(['name' => 'Test branch']);
        CheckoutPolicy::objects()->updateOrCreate(['pk' => 1], ['approved' => true, 'prices_include_vat' => true, 'shipping_fee' => '100']);
        foreach (['cert_15d' => '1070', 'cert_90d' => '2140'] as $code => $amount) {
            PackagePrice::create(['package' => $code, 'category' => 'Bag', 'brand' => 'Chanel', 'member_tier' => 'general', 'amount' => $amount]);
        }
        $this->login($this->user);
        $this->data = [
            'service_package' => 'cert_15d', 'category' => 'Bag', 'brand' => 'Chanel', 'model' => 'Classic',
            'branch_id' => $this->branch->pk, 'date' => localtime_of(now())->modify('+10 days')->format('Y-m-d'), 'timeSlot' => '10:30',
            'payment_method' => 'shop', 'delivery_method' => 'self_pickup', 'request_key' => self::uuid(),
        ];
    }

    private function login(?StaffUser $u): void
    {
        $this->as = $u;
    }

    /** Send a request as $this->as (DRF force_authenticate) and return [status, unwrapped data]. */
    private function call(string $method, string $path, array $body = []): array
    {
        $this->session = Session::array();
        $boot = Request::create('GET', '/');
        $boot->attributes['session'] = $this->session;
        if ($this->as !== null) {
            Auth::login($boot, $this->as);
        }
        $headers = $method === 'GET' ? [] : ['X-CSRFToken' => Csrf::token($this->session)];
        $r = Request::create($method, $path, $method === 'GET' ? $body : [], $headers, json: $method === 'GET' ? null : json_encode($body));
        $r->attributes['session'] = $this->session;
        $res = $this->kernel->handle($r);
        $data = json_decode($res->content, true);
        if ($res->status < 300 && is_array($data) && array_key_exists('data', $data) && count($data) === 1) {
            $data = $data['data'];
        }
        return [$res->status, $data];
    }

    private function createBooking(array $changes = []): array
    {
        $data = $changes + $this->data;
        [$s, $q] = $this->call('POST', '/api/checkout/quote', $data);
        $this->assertSame(200, $s, json_encode($q, JSON_UNESCAPED_UNICODE));
        $data['quote_token'] = $q['quote_token'];
        [$s, $r] = $this->call('POST', '/api/bookings', $data);
        $this->assertSame(201, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        return [Booking::objects()->get(['pk' => $r['booking_id']]), $data, $r];
    }

    private function checkin(Booking $b): Job
    {
        $this->login($this->front);
        [$s, $r] = $this->call('POST', "/api/bookings/{$b->pk}/check-in", []);
        $this->assertContains($s, [200, 201], json_encode($r, JSON_UNESCAPED_UNICODE));
        return Job::objects()->get(['booking' => $b]);
    }

}
