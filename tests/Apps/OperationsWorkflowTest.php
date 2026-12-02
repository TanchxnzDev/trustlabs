<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\CancellationRequest;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\PackagePrice;
use Apps\certificates\Models\Certificate;
use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Apps\customers\Models\TopupRequest;
use Apps\jobs\Models\Job;
use Apps\jobs\Pdf\ReturnLabelPdf;
use Tests\TestCase;

/**
 * Phase 7: cancellations and refunds, return shipping, credit top-ups and adjustments, checkout
 * settings and the payment stubs. Ports of the old tests_workflows.py cases, written to the old
 * code's real behaviour, plus the new checks.
 */
final class OperationsWorkflowTest extends TestCase
{
    use WorkflowHarness;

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

    private function fresh(object $m): object
    {
        return $m::objects()->get(['pk' => $m->pk]);
    }

    public function testTopupSlipDoesNotCreditAndReplayApprovalIsSafe(): void
    {
        $t = TopupRequest::create(['customer' => $this->customer, 'amount' => '500']);
        [$s] = $this->call('POST', '/api/customer/topup/submit-slip', ['topup_id' => $t->pk, 'slip_base64' => self::photo()]);
        $this->assertSame(200, $s);
        $this->assertSame('2000.00', $this->fresh($this->customer)->credit_balance);
        $this->login($this->admin);
        for ($i = 0; $i < 2; $i++) {
            [$s, $r] = $this->call('POST', "/api/topups/{$t->pk}/review", ['action' => 'approve', 'amount' => '500', 'reference' => 'bank-01']);
            $this->assertSame(200, $s, json_encode($r));
        }
        $this->assertSame('2500.00', $this->fresh($this->customer)->credit_balance);
        $this->assertSame(1, CreditEntry::objects()->count());
        [, $r] = $this->call('GET', "/api/topups/{$t->pk}/review");
        $this->assertSame('500.00', $r['amount']);
    }

    public function testTopupInitiateAndOwnership(): void
    {
        [$s, $r] = $this->call('POST', '/api/customer/topup/initiate', ['amount' => '99']);
        $this->assertSame(400, $s);
        // Old test_nonfinite_amount_and_inactive_login (the login half is in the auth tests).
        foreach (['NaN', 'Infinity', '-100'] as $bad) {
            $this->assertSame(400, $this->call('POST', '/api/customer/topup/initiate', ['amount' => $bad])[0], $bad);
        }
        [$s, $r] = $this->call('POST', '/api/customer/topup/initiate', ['amount' => '150']);
        $this->assertSame(201, $s);
        $this->assertStringStartsWith('data:image/png;base64,', $r['qr_image']);
        $this->assertSame('150.00', $r['amount']);
        // Another customer cannot attach a slip to it.
        $other = StaffUser::create(['username' => 'cust2', 'password' => '!', 'role' => 'customer']);
        Customer::create(['user' => $other, 'full_name' => 'Other', 'phone_number' => '0822222222']);
        $this->login($other);
        $this->assertSame(404, $this->call('POST', '/api/customer/topup/submit-slip', ['topup_id' => $r['topup_id'], 'slip_base64' => self::photo()])[0]);
    }

    public function testPaidCancellationNeedsReviewAndRefundEvidence(): void
    {
        [$b] = $this->createBooking(['payment_method' => 'wallet']);
        $j = $this->checkin($b);
        [$s, $r] = $this->call('PUT', "/api/bookings/{$b->pk}/cancel", ['cancel_reason' => 'Cannot inspect']);
        $this->assertSame(200, $s);
        $this->assertSame('pending', $r['status']);
        $this->assertNotSame('cancelled', $this->fresh($b)->status);
        $c = CancellationRequest::objects()->get(['booking' => $b]);
        $this->login($this->user);
        $this->assertSame(403, $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'approve'])[0]);
        $this->login($this->admin);
        $this->assertSame(400, $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'approve', 'refund_amount' => '2000'])[0]);
        $this->assertSame(200, $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'approve', 'refund_amount' => '1070'])[0]);
        $j = $this->fresh($j);
        $this->assertSame('cancelled', $j->status);
        $this->assertSame($this->admin->pk, $j->cancel_approved_by_id);
        $this->assertSame('pending', $this->fresh($c)->refund_status);
        $this->assertSame(400, $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'refund'])[0]);
        $this->assertSame(200, $this->call('POST', "/api/cancellations/{$c->pk}/review", ['action' => 'refund', 'reference' => 'bank-refund-01'])[0]);
        $this->assertSame('paid_out', $this->fresh($c)->refund_status);
        // Replays answer with the current state.
        $this->assertSame(['paid_out'], array_values($this->call('POST', "/api/bookings/{$b->pk}/cancel-review", ['action' => 'refund'])[1]));
    }

    public function testUnpaidOrAdminCancelIsDirectAndRevokesCertificate(): void
    {
        [$b] = $this->createBooking();
        [$s, $r] = $this->call('PUT', "/api/bookings/{$b->pk}/cancel", []);
        $this->assertSame([200, 'cancelled'], [$s, $r['status']]);
        $this->assertSame('ลูกค้ายกเลิกการจอง', $this->fresh($b)->cancel_reason);
        $this->assertSame(400, $this->call('PUT', "/api/bookings/{$b->pk}/cancel", [])[0]);

        $this->login($this->user);
        [$b2] = $this->createBooking(['request_key' => self::uuid(), 'payment_method' => 'wallet']);
        $j = $this->checkin($b2);
        $this->login($this->admin);
        $this->call('PUT', "/api/jobs/{$j->pk}", ['status' => 'completed', 'result' => 'authentic', 'expert_source' => 'X']);
        [$s, $r] = $this->call('PUT', "/api/bookings/{$b2->pk}/cancel", ['cancel_reason' => 'Admin cancel', 'direct_cancel' => true]);
        $this->assertSame('cancelled', $r['status']);
        $this->assertSame('revoked', Certificate::objects()->get(['job' => $j])->cert_status);
        $this->assertSame('not_required', CancellationRequest::objects()->get(['booking' => $b2])->refund_status);
    }

    public function testCancelNeedsLoginAndOwnBooking(): void
    {
        [$b] = $this->createBooking();
        $this->login(null);
        $this->assertSame(401, $this->call('PUT', "/api/bookings/{$b->pk}/cancel", [])[0]);
        $other = StaffUser::create(['username' => 'cust3', 'password' => '!', 'role' => 'customer']);
        $this->login($other);
        $this->assertSame(404, $this->call('PUT', "/api/bookings/{$b->pk}/cancel", ['direct_cancel' => true])[0]);
        $this->assertSame('pending', $this->fresh($b)->status);
    }

    public function testShippingTransitionsAndPickup(): void
    {
        [$b] = $this->createBooking();
        $j = $this->checkin($b);
        $this->assertSame(400, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'delivered'])[0]);
        $j->status = 'completed';
        $j->result = 'fake';
        $j->save();
        $this->assertSame(200, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'delivered'])[0]);
        $this->assertSame('delivered', $this->fresh($j)->shipping_status);
    }

    public function testShippingReturnPathAndLabel(): void
    {
        [$b] = $this->createBooking(['delivery_method' => 'shipping', 'request_key' => self::uuid(), 'return_address_name' => 'สมชาย', 'return_phone' => '0811111111',
            'return_address_detail' => '99/1 ถนนพระราม 1', 'return_subdistrict' => 'ปทุมวัน', 'return_district' => 'ปทุมวัน', 'return_province' => 'กรุงเทพมหานคร', 'return_postal_code' => '10330']);
        $j = $this->checkin($b);
        $this->assertSame('pending_return', $j->shipping_status);
        $j->status = 'completed';
        $j->result = 'authentic';
        $j->save();
        $this->assertSame(400, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'shipped'])[0]);
        $this->assertSame(200, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'ready_to_ship'])[0]);
        $this->assertSame(400, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'shipped', 'tracking_number' => ' '])[0]);
        $this->assertSame(200, $this->call('POST', "/api/jobs/{$j->pk}/shipping", ['shipping_status' => 'shipped', 'tracking_number' => 'TH123'])[0]);
        $j = $this->fresh($j);
        $this->assertSame(['shipped', 'TH123'], [$j->shipping_status, $j->tracking_number]);
        $lines = ReturnLabelPdf::lines($j);
        $this->assertSame("ส่งคืน / RETURN — JOB {$j->pk}", $lines[0]);
        $this->assertSame('Tracking: TH123', $lines[6]);
        $this->assertStringStartsWith('%PDF', ReturnLabelPdf::render($j));
    }

    public function testCustomerCannotReadStaffDataOrMutate(): void
    {
        foreach (['/api/jobs', '/api/bookings', '/api/users', '/api/operations', '/api/settings/checkout', '/api/customers/search', '/api/members/transactions'] as $p) {
            $this->assertSame(403, $this->call('GET', $p)[0], $p);
        }
        $this->assertSame(403, $this->call('POST', '/api/members/credit', ['customer_id' => $this->customer->pk, 'amount' => 100])[0]);
    }

    public function testPaymentStubsFailClosed(): void
    {
        $this->login(null);
        foreach (['/api/payments/charge', '/api/payments/promptpay/webhook', '/api/customer/topup/charge-card'] as $p) {
            $this->assertSame(409, $this->call('POST', $p, ['token' => 'tokn_fake'])[0], $p);
        }
    }

    public function testAdminAdjustmentReplayAndNegativeAmount(): void
    {
        $this->login($this->admin);
        $payload = ['customer_id' => $this->customer->pk, 'amount' => '100', 'type' => 'add', 'reason' => 'LINE bank transfer', 'request_key' => self::uuid()];
        for ($i = 0; $i < 2; $i++) {
            $this->assertSame(200, $this->call('POST', '/api/members/credit', $payload)[0]);
        }
        $this->assertSame('2100.00', $this->fresh($this->customer)->credit_balance);
        $payload['amount'] = '-10';
        $payload['request_key'] = self::uuid();
        $this->assertSame(400, $this->call('POST', '/api/members/credit', $payload)[0]);
        $payload = ['customer_id' => $this->customer->pk, 'amount' => '5000', 'type' => 'deduct', 'reason' => 'too much', 'request_key' => self::uuid()];
        $this->assertSame(400, $this->call('POST', '/api/members/credit', $payload)[0]);
        [, $rows] = $this->call('GET', '/api/members/transactions');
        $this->assertSame(['100.00', 'topup', '2100.00'], [$rows[0]['amount'], $rows[0]['type'], $rows[0]['balance_after']]);
    }

    public function testCheckoutSettingsAreSaved(): void
    {
        $this->login($this->admin);
        [$s, $r] = $this->call('PUT', '/api/settings/checkout', ['shipping_fee' => '150', 'approved' => true,
            'rate' => ['package' => 'cert_15d', 'category' => 'Bag', 'brand' => 'Dior', 'amount' => '1200']]);
        $this->assertSame(200, $s, json_encode($r));
        $this->assertSame('150.00', $r['policy']['shipping_fee']);
        $this->assertSame('150.00', CheckoutPolicy::objects()->get(['pk' => 1])->shipping_fee);
        $this->assertSame('1200.00', PackagePrice::objects()->get(['brand' => 'Dior'])->amount);
        $this->assertSame(400, $this->call('PUT', '/api/settings/checkout', ['rate' => ['package' => 'cert_15d', 'category' => 'Bag', 'brand' => 'Dior', 'amount' => '1', 'member_tier' => 'gold']])[0]);
        $this->assertSame(400, $this->call('PUT', '/api/settings/checkout', ['approved' => 'yes'])[0]);
        $this->assertSame(400, $this->call('PUT', '/api/settings/checkout', ['package' => ['code' => 'cert_15d', 'validity_days' => 400]])[0]);
    }

    public function testOperationsFeed(): void
    {
        [$b] = $this->createBooking(['payment_method' => 'wallet']);
        $this->checkin($b);
        $this->call('PUT', "/api/bookings/{$b->pk}/cancel", ['cancel_reason' => 'x']);
        TopupRequest::create(['customer' => $this->customer, 'amount' => '300']);
        [, $front] = $this->call('GET', '/api/operations');
        $this->assertSame('front', $front['role']);
        $this->assertArrayNotHasKey('topups', $front);
        $this->assertCount(1, $front['cancellations']);
        $this->login($this->admin);
        [, $admin] = $this->call('GET', '/api/operations');
        $this->assertSame([['id' => TopupRequest::objects()->first()->pk, 'customer_id' => $this->customer->pk, 'customer__full_name' => 'Test Customer', 'amount' => 300.0]], $admin['topups']);
        $this->assertSame($b->pk, $admin['jobs'][0]['booking']);
    }
}
