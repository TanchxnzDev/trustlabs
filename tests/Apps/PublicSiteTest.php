<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\Branch;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\catalog\Models\ServiceType;
use Apps\certificates\Models\Certificate;
use Apps\customers\Models\Customer;
use Apps\jobs\Models\Job;
use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;
use Core\App;
use Core\Http\Kernel;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Csrf;
use Core\Session\Session;
use Tests\TestCase;

final class PublicSiteTest extends TestCase
{
    private Kernel $kernel;
    private Session $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kernel = App::kernel();
        $this->session = Session::array();
    }

    private function get(string $path, string $lang = 'en'): Response
    {
        $r = new Request('GET', parse_url($path, PHP_URL_PATH), $this->query($path), [], [], ['lang' => $lang], ['HTTP_HOST' => 'localhost']);
        $r->attributes['session'] = $this->session;
        return $this->kernel->handle($r);
    }

    private function query(string $path): array
    {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $q);
        return $q;
    }

    private function postJson(string $path, array $body, bool $withToken = true): Response
    {
        $headers = $withToken ? ['X-CSRFToken' => Csrf::token($this->session)] : [];
        $r = Request::create('POST', $path, [], $headers, json: json_encode($body));
        $r->attributes['session'] = $this->session;
        return $this->kernel->handle($r);
    }

    public function testSeoMetadataSchemaAndSitemap(): void
    {
        // Each page has its own title and description; account pages are noindex.
        $services = $this->get('/services')->content;
        $this->assertStringContainsString('<title>บริการและราคา', $services);
        $this->assertStringContainsString('<link rel="canonical" href="https://www.trustlabthailand.com/services">', $services);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $services);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $this->get('/member/login')->content);

        // JSON-LD parses, and FAQPage holds exactly the questions shown on /faq.
        foreach (['/' => ['ProfessionalService', 'WebSite'], '/services' => ['ProfessionalService', 'WebSite', 'BreadcrumbList', 'Service'],
            '/faq' => ['ProfessionalService', 'WebSite', 'BreadcrumbList', 'FAQPage']] as $path => $types) {
            $html = $this->get($path, 'th')->content;
            preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
            $schemas = array_map(fn ($j) => json_decode($j, true, 512, JSON_THROW_ON_ERROR), $m[1]);
            $this->assertSame($types, array_column($schemas, '@type'), $path);
            if ($path === '/faq') {
                $faq = \Apps\public_site\Support\Faq::items('th');
                $this->assertSame(array_column($faq, 'q'), array_column($schemas[3]['mainEntity'], 'name'));
                foreach ($faq as $item) {
                    $this->assertStringContainsString(htmlspecialchars($item['q'], ENT_QUOTES), $html);
                }
            }
        }

        $sitemap = $this->get('/sitemap.xml');
        $this->assertStringStartsWith('application/xml', $sitemap->headers['Content-Type']);
        $this->assertNotFalse(simplexml_load_string($sitemap->content));
        $this->assertStringContainsString('<loc>https://www.trustlabthailand.com/faq</loc>', $sitemap->content);
    }

    public function testAllPublicPagesRender(): void
    {
        foreach (['/', '/about', '/services', '/authentication-process', '/terms', '/privacy-policy', '/contact', '/partner', '/verify', '/faq'] as $path) {
            $res = $this->get($path);
            $this->assertSame(200, $res->status, $path);
            $this->assertStringContainsString('TRUST LAB', $res->content, $path);
        }
    }

    public function testLanguageCookieSwitchesStrings(): void
    {
        $en = $this->get('/')->content;
        $th = $this->get('/', 'th')->content;
        $this->assertStringContainsString('Why TRUST LAB', $en);
        $this->assertStringContainsString('Book Authentication', $en);
        $this->assertStringContainsString('ทำไมต้อง TRUST LAB', $th);
        $this->assertStringContainsString('จองคิวตรวจสอบ', $th);
        $this->assertStringContainsString('<option value="th" selected>', $th);
        $this->assertStringContainsString('ทำไมต้อง', $this->get('/', 'th')->content);
        $this->assertStringContainsString('Why TRUST LAB', $this->get('/', 'xx')->content, 'unknown language falls back to en');
    }

    public function testActiveNavLink(): void
    {
        $html = $this->get('/about')->content;
        $this->assertMatchesRegularExpression('#href="/about" class="tl-header__link is-active"#', $html);
    }

    public function testContactFormStoresMessage(): void
    {
        $res = $this->postJson('/api/public/contacts', ['name' => 'สมชาย', 'email' => 'a@b.co', 'phone' => '0812345678', 'subject' => 'ราคา', 'message' => 'สอบถาม']);
        $this->assertSame(201, $res->status);
        $c = Contact::objects()->get(['email' => 'a@b.co']);
        $this->assertSame("หัวข้อ: ราคา\n\nสอบถาม", $c->message);
        $this->assertSame('unread', $c->status);

        $bad = $this->postJson('/api/public/contacts', ['name' => '', 'email' => 'nope', 'message' => '']);
        $this->assertSame(400, $bad->status);
        $this->assertSame(['name', 'email', 'message'], array_keys($bad->data['errors']));

        $this->assertSame(403, $this->postJson('/api/public/contacts', ['name' => 'x'], false)->status, 'CSRF required');
    }

    public function testPartnerFormStoresApplication(): void
    {
        $res = $this->postJson('/api/public/partners', [
            'contact_name' => 'คุณเอ', 'business_name' => 'Shop', 'email' => 'shop@x.co', 'phone' => '02', 'website' => 'https://fb.com/shop', 'message' => '', 'status' => 'approved',
        ]);
        $this->assertSame(201, $res->status);
        $p = Partner::objects()->get(['email' => 'shop@x.co']);
        $this->assertSame('pending', $p->status, 'clients cannot set status');
        $this->assertSame('เว็บไซต์/เพจ: https://fb.com/shop', $p->message);
    }

    public function testVerifyPageAndApi(): void
    {
        $branch = Branch::create(['name' => 'Siam']);
        $customer = Customer::create(['full_name' => 'ก', 'phone_number' => '0899999999']);
        $type = ServiceType::create(['service_name' => 'V', 'description' => '', 'price_note' => '']);
        $booking = Booking::create(['customer' => $customer, 'branch' => $branch, 'booking_date' => '2026-10-13', 'booking_time' => '10:00', 'service_type' => $type]);
        $p1 = BookingPhoto::create(['booking' => $booking, 'photo' => 'booking_photos/a.jpg', 'photo_type' => 'customer']);
        $p2 = BookingPhoto::create(['booking' => $booking, 'photo' => 'booking_photos/b.jpg', 'photo_type' => 'staff']);
        $job = Job::create(['booking' => $booking, 'customer' => $customer, 'category' => 'Bag', 'brand' => 'Hermès', 'model' => 'Kelly', 'color' => 'Black',
            'queue_no' => 'A012', 'payment_method' => 'cash', 'price' => '3000', 'result' => 'fake', 'service_package' => 'cert_90d']);
        $cert = Certificate::create(['job' => $job, 'cert_code' => 'TL-TEST9', 'expires_at' => '2026-12-04 10:00']);
        // created_at is auto_now_add, so backdate it with an UPDATE (like a queryset update in Django).
        Certificate::objects()->filter(['pk' => $cert->pk])->update(['created_at' => '2026-09-05 10:00']);

        $api = $this->get('/api/public/verify/tl-test9');
        $this->assertSame(200, $api->status);
        $d = $api->data['data'];
        $this->assertSame('TL-TEST9', $d['certificate_id']);
        $this->assertSame(['http://localhost/media/booking_photos/b.jpg'], $d['photos'], 'fallback to staff photos');
        $this->assertSame([$p1->pk, $p2->pk], array_column($d['all_photos'], 'photo_id'));
        $this->assertSame('2026-12-04', $d['expire_date']);
        $this->assertSame($api->content, $this->get('/api/public/verify/' . $booking->pk . '-A012')->content, 'booking-queue composite id');

        $page = $this->get('/verify?id=TL-TEST9')->content;
        $this->assertStringContainsString('NOT AUTHENTICATED — ไม่ผ่านเกณฑ์การรับรองว่าเป็นของแท้', $page);
        $this->assertStringContainsString('HERMÈS', mb_strtoupper('Hermès'));
        $this->assertStringContainsString('05 SEPT 2026', $page, 'en-GB short month like the old page');
        $this->assertStringContainsString('04 DEC 2026', $page);
        $this->assertStringContainsString('/api/certificates/TL-TEST9/pdf', $page);

        $this->assertStringContainsString('CERTIFICATE NOT FOUND', $this->get('/verify?id=TL2500001')->content, 'old demo certificates are gone');
        $this->assertSame(404, $this->get('/api/public/verify/NOPE')->status);
    }
}
