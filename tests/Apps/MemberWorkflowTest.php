<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\StaffUser;
use Apps\catalog\Models\MembershipLevel;
use Apps\customers\Models\Customer;
use Apps\notifications\Services\Line;
use Core\Auth\Auth;
use Tests\TestCase;

/** Phase 8: member sign-up, dashboard, profile, LINE Login and the member pages. */
final class MemberWorkflowTest extends TestCase
{
    use WorkflowHarness;

    protected function tearDown(): void
    {
        Line::$http = null;
        putenv('LINE_CHANNEL_ID');
        putenv('LINE_CHANNEL_SECRET');
        unset($_ENV['LINE_CHANNEL_ID'], $_ENV['LINE_CHANNEL_SECRET'], $_SERVER['LINE_CHANNEL_ID'], $_SERVER['LINE_CHANNEL_SECRET']);
        parent::tearDown();
    }

    private function loggedInUser(): ?StaffUser
    {
        $q = \Core\Http\Request::create('GET', '/');
        $q->attributes['session'] = $this->session;
        return Auth::user($q);
    }

    public function testRegisterCreatesCustomerAndLogsIn(): void
    {
        MembershipLevel::create(['level_name' => 'General', 'level_type' => 'general', 'entry_requirement' => '-', 'certificate_price' => '0']);
        $this->login(null);
        $body = ['username' => 'newbie', 'full_name' => 'New Bie', 'phone_number' => '0899990000', 'email' => 'n@example.com', 'password' => 'secret12'];
        [$s, $r] = $this->call('POST', '/api/auth/customer/register', $body);
        $this->assertSame(201, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame(['success', 'customer', '0.00', 'General'], [$r['status'], $r['user']['role'], $r['user']['credit_balance'], $r['user']['membership_level']]);
        $this->assertSame('newbie', $this->loggedInUser()?->username);
        $c = Customer::objects()->get(['phone_number' => '0899990000']);
        $this->assertSame('New Bie', $c->full_name);
        $this->assertNotNull(Auth::authenticate('newbie', 'secret12'));
        $this->assertSame(400, $this->call('POST', '/api/auth/customer/register', ['username' => 'other'] + $body)[0]); // phone taken
        $this->assertSame(400, $this->call('POST', '/api/auth/customer/register', ['phone_number' => '0800000001', 'username' => 'NEWBIE'] + $body)[0]);
        $this->assertSame(400, $this->call('POST', '/api/auth/customer/register', ['username' => 'x', 'password' => ''])[0]);
    }

    public function testDashboardProfileAndLookup(): void
    {
        [$b] = $this->createBooking();
        $this->login($this->user);
        [$s, $r] = $this->call('GET', '/api/customer/dashboard');
        $this->assertSame(200, $s);
        $this->assertSame('2000.00', $r['wallet']['credit_balance']);
        $this->assertSame([$b->pk], array_column($r['bookings'], 'id'));
        [, $look] = $this->call('GET', '/api/public/customer-lookup');
        $this->assertTrue($look['found']);
        $this->assertSame('Test Customer', $look['customer']['full_name']);

        [$s, $r] = $this->call('PUT', '/api/customer/profile', ['full_name' => 'Renamed', 'email' => 'r@example.com', 'password' => 'newpass99']);
        $this->assertSame(200, $s);
        $this->assertSame('Renamed', Customer::objects()->get(['pk' => $this->customer->pk])->full_name);
        $this->assertNotNull(Auth::authenticate('customer-test', 'newpass99'));
        $this->assertNotNull($this->loggedInUser(), 'still logged in after the password change');

        $this->login(null);
        $this->assertSame(401, $this->call('GET', '/api/customer/dashboard')[0]);
        $this->assertSame(['found' => false], $this->call('GET', '/api/public/customer-lookup')[1]);
        $this->login($this->front);
        $this->assertSame(404, $this->call('GET', '/api/customer/dashboard')[0]); // staff has no customer profile
        $this->assertSame(200, $this->call('GET', '/api/members')[0]);
        $this->login(StaffUser::objects()->get(['pk' => $this->user->pk]));
        $this->assertSame(403, $this->call('GET', '/api/members')[0]);
    }

    public function testLineLoginMatchesLinkedStaffOnly(): void
    {
        $this->login(null);
        $this->assertSame(400, $this->call('POST', '/api/auth/line-login', [])[0]);
        $this->assertSame(['status' => 'ok'], $this->call('POST', '/api/auth/line-login', ['events' => []])[1]);
        // Not configured: no made-up profile, no login.
        [$s] = $this->call('POST', '/api/auth/line-login', ['code' => 'abc', 'redirect_uri' => 'http://x/login/line-callback']);
        $this->assertSame(400, $s);
        $this->assertNull($this->loggedInUser());

        putenv('LINE_CHANNEL_ID=123');
        putenv('LINE_CHANNEL_SECRET=shh');
        $_ENV['LINE_CHANNEL_ID'] = '123';
        $_ENV['LINE_CHANNEL_SECRET'] = 'shh';
        Line::$http = static fn (string $url) => str_contains($url, 'token')
            ? [200, ['access_token' => 'at']] : [200, ['userId' => 'U-staff-1', 'displayName' => 'Front LINE']];
        $this->assertSame(403, $this->call('POST', '/api/auth/line-login', ['code' => 'abc'])[0]);
        $this->assertNull($this->loggedInUser());

        StaffUser::objects()->filter(['pk' => $this->front->pk])->update(['line_user_id' => 'U-staff-1']);
        [$s, $r] = $this->call('POST', '/api/auth/line-login', ['code' => 'abc']);
        $this->assertSame(200, $s);
        $this->assertSame(['front-test', 'Front LINE'], [$r['user']['username'], $r['user']['line_display_name']]);
        $this->assertSame('front-test', $this->loggedInUser()?->username);

        StaffUser::objects()->filter(['pk' => $this->user->pk])->update(['line_user_id' => 'U-cust']);
        Line::$http = static fn (string $url) => str_contains($url, 'token') ? [200, ['access_token' => 'at']] : [200, ['userId' => 'U-cust']];
        $this->assertSame(403, $this->call('POST', '/api/auth/line-login', ['code' => 'abc'])[0]); // customers cannot use it
    }

    public function testLineWebhookNeedsNoCsrf(): void
    {
        $req = \Core\Http\Request::create('POST', '/api/notifications/line/webhook', [], [], json: json_encode(['events' => [['source' => ['groupId' => 'C1']]]]));
        $req->attributes['session'] = \Core\Session\Session::array();
        $res = $this->kernel->handle($req);
        $this->assertSame(200, $res->status);
    }

    public function testMemberPagesGate(): void
    {
        $this->login(null);
        foreach (['/member/login', '/member/register', '/login/line-callback'] as $p) {
            $this->assertSame(200, $this->page($p)->status, $p);
        }
        foreach (['/member', '/member/profile'] as $p) {
            $res = $this->page($p);
            $this->assertSame(302, $res->status, $p);
            $this->assertStringContainsString('/member/login', (string) $res->getHeader('Location'));
        }
        $this->login($this->user);
        $this->assertSame(200, $this->page('/member')->status);
        $this->assertSame(200, $this->page('/member/profile')->status);
    }

    private function page(string $path): \Core\Http\Response
    {
        $this->session = \Core\Session\Session::array();
        $boot = \Core\Http\Request::create('GET', '/');
        $boot->attributes['session'] = $this->session;
        if ($this->as !== null) {
            Auth::login($boot, $this->as);
        }
        $req = \Core\Http\Request::create('GET', $path);
        $req->attributes['session'] = $this->session;
        return $this->kernel->handle($req);
    }
}
