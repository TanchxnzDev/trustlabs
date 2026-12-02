<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\CancellationRequest;
use Apps\catalog\Models\Brand;
use Apps\catalog\Models\PromoCode;
use Apps\customers\Models\Customer;
use Apps\jobs\Pdf\DailyReportPdf;
use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;
use Core\Auth\Auth;
use Tests\TestCase;

/** Phase 9: reports, users, promo codes, master data, customers and inquiries (old views.py). */
final class AdminApiTest extends TestCase
{
    use WorkflowHarness;

    public function testReportCountsPaidSnapshotsOnceAndRefundsSeparately(): void
    {
        [$b] = $this->createBooking(['payment_method' => 'wallet']);
        $this->checkin($b);
        $this->login($this->admin);
        [$s, $r] = $this->call('GET', '/api/reports/daily');
        $this->assertSame(200, $s, json_encode($r));
        $this->assertSame(1070.0, $r['stats']['revenue_member']);
        $this->assertSame(1070.0, $r['stats']['total_revenue']);
        // The old test cancelled as admin, which cancels at once without a refund step (old code too),
        // so the customer asks here and the admin reviews.
        $this->login($this->user);
        $this->call('PUT', "/api/bookings/{$b->pk}/cancel", ['cancel_reason' => 'Cancelled']);
        $this->login($this->admin);
        $c = CancellationRequest::objects()->get(['booking' => $b]);
        $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'approve', 'refund_amount' => '1070']);
        $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'refund', 'reference' => 'bank-refund']);
        [, $r] = $this->call('GET', '/api/reports/daily');
        $this->assertSame(1070.0, $r['stats']['refunds']);
        $this->assertSame(0.0, $r['stats']['total_revenue']);
        $today = (new \DateTimeImmutable('now', local_tz()));
        $this->assertSame($today->format('d/m/Y'), $r['date']);
        [, $m] = $this->call('GET', '/api/reports/daily', ['month' => $today->format('Y-m')]);
        $this->assertSame($today->format('Y-m-01'), $m['date_from']);
        $this->assertSame(400, $this->call('GET', '/api/reports/daily', ['date_from' => '2026-12-05', 'date_to' => '2026-12-01'])[0]);
        $this->assertStringStartsWith('%PDF', DailyReportPdf::render($r['stats'], $r['date']));
        $this->login($this->user);
        $this->assertSame(403, $this->call('GET', '/api/reports/daily')[0]);
    }

    public function testPromoCodeValidationAndCrud(): void
    {
        PromoCode::create(['code' => 'PROMO1000', 'description' => 'Test 1000 THB discount', 'discount_type' => 'fixed', 'discount_value' => '1000', 'min_spend' => '1000', 'is_active' => true]);
        [$s, $r] = $this->call('POST', '/api/promo-codes/validate', ['code' => 'promo1000']);
        $this->assertSame([200, true], [$s, $r['valid']]);
        $this->assertSame(404, $this->call('POST', '/api/promo-codes/validate', ['code' => 'NOPE'])[0]);
        [$s, $q] = $this->call('POST', '/api/checkout/quote', ['promo_code' => 'PROMO1000'] + $this->data);
        $this->assertSame(['PROMO1000', '1000.00', '70.00'], [$q['promo_code'], $q['promo_discount_amount'], $q['service_amount']]);

        $this->assertSame(403, $this->call('POST', '/api/promo-codes', ['code' => 'X1', 'discount_value' => 10])[0]);
        $this->login($this->front);
        $this->assertSame(200, $this->call('GET', '/api/promo-codes')[0]);
        $this->login($this->admin);
        [$s, $p] = $this->call('POST', '/api/promo-codes', ['code' => ' new10 ', 'discount_type' => 'percentage', 'discount_value' => 10, 'max_discount' => null, 'valid_to' => '2027-01-31T23:59', 'is_active' => true]);
        $this->assertSame(201, $s, json_encode($p));
        $this->assertSame(['NEW10', '10.00', null], [$p['code'], $p['discount_value'], $p['max_discount']]);
        $this->assertSame(400, $this->call('POST', '/api/promo-codes', ['code' => 'NEW10', 'discount_value' => 5])[0]);
        [$s, $p] = $this->call('PUT', "/api/promo-codes/{$p['id']}", ['is_active' => false]);
        $this->assertFalse($p['is_active']);
        $used = PromoCode::objects()->get(['code' => 'PROMO1000']);
        $used->used_count = 2;
        $used->save();
        $this->assertSame('deactivated', $this->call('DELETE', "/api/promo-codes/{$used->pk}")[1]['status']);
        $this->assertSame('deleted', $this->call('DELETE', "/api/promo-codes/{$p['id']}")[1]['status']);
    }

    public function testUserCrud(): void
    {
        $this->login($this->admin);
        [$s, $u] = $this->call('POST', '/api/users', ['username' => 'newstaff', 'password' => 'pw123456', 'full_name' => 'New Staff', 'role' => 'expert', 'email' => 'n@example.com']);
        $this->assertSame(201, $s, json_encode($u));
        $this->assertNotNull(Auth::authenticate('newstaff', 'pw123456'));
        $this->assertSame(400, $this->call('POST', '/api/users', ['username' => 'NEWSTAFF', 'password' => 'x'])[0]);
        $this->assertSame(400, $this->call('POST', '/api/users', ['username' => 'bad role', 'role' => 'boss'])[0]);
        [$s, $u2] = $this->call('PUT', "/api/users/{$u['user_id']}", ['role' => 'front', 'password' => '', 'line_user_id' => 'U-line-1']);
        $this->assertSame(['front', 'U-line-1'], [$u2['role'], $u2['line_user_id']]);
        $this->assertNotNull(Auth::authenticate('newstaff', 'pw123456'), 'blank password keeps the old one');
        $this->assertSame(400, $this->call('DELETE', "/api/users/{$this->admin->pk}")[0]);
        $this->assertSame('success', $this->call('DELETE', "/api/users/{$u['user_id']}")[1]['status']);
        $this->login($this->front);
        $this->assertSame(403, $this->call('POST', '/api/users', ['username' => 'hack', 'role' => 'admin'])[0]);
    }

    public function testMasterDataAndCustomers(): void
    {
        $this->login($this->front);
        [$s, $b] = $this->call('POST', '/api/brands', ['brand_name' => 'Loewe']);
        $this->assertSame([201, 'Loewe'], [$s, $b['brand_name']]);
        $this->assertSame(400, $this->call('POST', '/api/brands', ['brand_name' => 'Loewe'])[0]);
        $this->assertSame('success', $this->call('DELETE', "/api/brands/{$b['brand_id']}")[1]['status']);
        $this->assertFalse(Brand::objects()->filter(['brand_name' => 'Loewe'])->exists());
        $this->assertSame(['is_fallback' => true], array_intersect_key($this->call('GET', '/api/brands/pricing', ['category' => 'B', 'brand' => 'Nope'])[1], ['is_fallback' => 1]));
        $this->assertCount(5, $this->call('GET', '/api/public/booking-availability')[1]);
        $this->assertSame(403, $this->call('GET', '/api/services')[0]);
        $this->login($this->admin);
        [$s, $svc] = $this->call('POST', '/api/services', ['service_name' => 'Spa', 'description' => 'x', 'price_note' => 'y']);
        $this->assertSame(201, $s);
        $this->assertSame('Spa 2', $this->call('PUT', "/api/services/{$svc['id']}", ['service_name' => 'Spa 2'])[1]['service_name']);

        [$s, $c] = $this->call('POST', '/api/customers', ['full_name' => 'Walk', 'phone' => '081-234-5678']);
        $this->assertSame([201, '0812345678'], [$s, $c['customer']['phone_number']]);
        [, $again] = $this->call('POST', '/api/customers', ['full_name' => 'Other', 'phone_number' => '0812345678']);
        $this->assertSame($c['customer_id'], $again['customer_id']);
        $this->assertSame(1, Customer::objects()->filter(['phone_number' => '0812345678'])->count());
        $this->assertSame(['status' => 'mock'], array_intersect_key($this->call('POST', '/api/notifications/wechat/trigger', [])[1], ['status' => 1]));
    }

    public function testInquiriesAdmin(): void
    {
        $c = Contact::create(['name' => 'A', 'email' => 'a@example.com', 'message' => 'hi']);
        $p = Partner::create(['business_name' => 'Shop', 'contact_name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'message' => '']);
        $this->login($this->user);
        $this->assertSame(403, $this->call('GET', '/api/contacts')[0]);
        $this->login($this->front);
        [, $rows] = $this->call('GET', '/api/contacts');
        $this->assertSame('unread', $rows[0]['status']);
        $this->call('PUT', "/api/contacts/{$c->pk}", ['status' => 'read']);
        $this->assertSame('read', Contact::objects()->get(['pk' => $c->pk])->status);
        $this->call('PUT', "/api/partners/{$p->pk}", []);
        $this->assertSame('approved', Partner::objects()->get(['pk' => $p->pk])->status);
        $this->call('DELETE', "/api/contacts/{$c->pk}");
        $this->assertFalse(Contact::objects()->filter(['pk' => $c->pk])->exists());
    }
}
