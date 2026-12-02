<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Models\PackagePrice;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServiceType;
use Apps\catalog\Services\Pricing;
use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Apps\jobs\Models\Job;
use Core\App;
use Core\Auth\Auth;
use Core\Http\Kernel;
use Core\Http\Request;
use Core\Security\Csrf;
use Core\Session\Session;
use Tests\TestCase;

/**
 * Port of D:\trustlab\api\tests_workflows.py (the booking / checkout / walk-in part).
 * Tests that need later phases (job update, certificates, top-ups, cancellations, reports)
 * are ported with those phases.
 */
final class BookingWorkflowTest extends TestCase
{
    use WorkflowHarness;

    public function testPhotoPriceNoDiscountOrShipping(): void
    {
        $q = Pricing::quote(['service_package' => 'photo_review', 'delivery_method' => 'shipping'] + $this->data, $this->customer);
        $this->assertSame('500.00', $q['total']);
        $this->assertSame('0.00', $q['shipping_fee']);
        $this->assertSame('32.71', $q['vat_amount']);
        $this->assertSame(0, $q['validity_days']);
    }

    /**
     * The old test expected 400 here, but the old commerce.quote() it ran against auto-approves
     * the policy and prices unknown brands with the category default (1000 / Watch 1500), so the
     * old system answered 200. We keep the old system's behaviour.
     */
    public function testUnapprovedPolicyAndUnknownBrandBehaveLikeOldQuote(): void
    {
        CheckoutPolicy::objects()->update(['approved' => false]);
        $this->assertSame(200, $this->call('POST', '/api/checkout/quote', $this->data)[0]);
        $this->assertTrue(CheckoutPolicy::objects()->get(['pk' => 1])->approved);
        [$s, $q] = $this->call('POST', '/api/checkout/quote', ['brand' => 'Unknown'] + $this->data);
        $this->assertSame(200, $s);
        $this->assertSame('1000.00', $q['service_amount']);
        $this->assertSame(400, $this->call('POST', '/api/checkout/quote', ['brand' => ''] + $this->data)[0]);
    }

    public function testQuoteTamperAndChangedPriceRejected(): void
    {
        $q = $this->call('POST', '/api/checkout/quote', $this->data)[1];
        PackagePrice::objects()->filter(['package' => 'cert_15d'])->update(['amount' => '2000']);
        $this->assertSame(400, $this->call('POST', '/api/bookings', ['quote_token' => $q['quote_token']] + $this->data)[0]);
        $this->assertSame(0, Booking::objects()->count());
    }

    public function testWalletChargedOnceAndSnapshotPreserved(): void
    {
        [$b, $data] = $this->createBooking(['payment_method' => 'wallet', 'total_amount' => '1']);
        $this->assertSame(200, $this->call('POST', '/api/bookings', $data)[0]);
        $this->customer->refreshFromDb();
        $this->assertSame('930.00', (string) $this->customer->credit_balance);
        $this->assertSame(1, CreditEntry::objects()->count());
        $this->assertSame('1070.00', $b->price_snapshot['total']);
        $this->assertSame('paid', $b->payment_status);
        $this->assertSame('confirmed', $b->status);
    }

    public function testSlipPendingAndOnlyAdminCanApprove(): void
    {
        [$b] = $this->createBooking(['payment_method' => 'promptpay', 'slip_base64' => self::photo()]);
        $this->assertSame('pending', $b->status);
        $this->assertSame('pending_review', $b->payment_status);
        $path = "/api/bookings/{$b->pk}/payment-review";
        $this->assertSame(403, $this->call('POST', $path, ['action' => 'approve'])[0]);
        $this->login($this->admin);
        $this->assertStringStartsWith('data:image/png;base64,', $this->call('GET', $path)[1]['evidence']);
        $this->assertSame(400, $this->call('POST', $path, ['action' => 'approve', 'amount' => '1', 'reference' => 'slip'])[0]);
        $this->assertSame(200, $this->call('POST', $path, ['action' => 'approve', 'amount' => '1070', 'reference' => 'slip'])[0]);
        $b->refreshFromDb();
        $this->assertSame('confirmed', $b->status);
        $this->assertSame('paid', $b->payment_status);
        $this->login($this->user);
        $this->assertNotSame('', $b->payment_evidence);
        // Without a slip a customer cannot book with PromptPay.
        $this->assertSame(400, $this->call('POST', '/api/bookings', ['payment_method' => 'promptpay', 'request_key' => self::uuid()] + $this->data)[0]);
    }

    public function testShippingSavedAndCheckinIdempotent(): void
    {
        $address = array_fill_keys(['return_address_name', 'return_phone', 'return_address_detail', 'return_subdistrict', 'return_district', 'return_province', 'return_postal_code'], 'Test');
        [$b] = $this->createBooking(['delivery_method' => 'shipping'] + $address);
        $j = $this->checkin($b);
        $this->checkin($b);
        $this->assertSame(1, Job::objects()->count());
        $this->assertSame('pending_return', $j->shipping_status);
        $this->assertSame('1170.00', $j->price_snapshot['total']);
        $this->assertSame('Test', $b->return_address_detail);
        $this->assertSame("{$this->branch->pk}-001", $j->queue_no);
    }

    public function testReceiptSignatureAndPhotoResultNoCertificate(): void
    {
        [$b, $data] = $this->createBooking(['service_package' => 'photo_review', 'photos' => [self::photo()]]);
        [, $replay] = $this->call('POST', '/api/bookings', $data);
        $token = $replay['receipt_token'];
        $j = $this->checkin($b);
        $j->status = 'completed';
        $j->result = 'fake';
        $j->save();
        $this->login(null);
        [$s, $r] = $this->call('GET', '/api/booking-receipt', ['token' => $token]);
        $this->assertSame(200, $s);
        $this->assertSame('fake', $r['result']);
        $this->assertArrayNotHasKey('certificate_id', $r);
        $this->assertArrayNotHasKey('customer_name', $r);
        $this->assertSame(403, $this->call('GET', '/api/booking-receipt', ['token' => $token . 'x'])[0]);
    }

    public function testCameraValidatesImagesAndReturnsCount(): void
    {
        [$b] = $this->createBooking();
        $this->login($this->front);
        $path = "/api/bookings/{$b->pk}/photos";
        [$s, $r] = $this->call('POST', $path, ['photos' => [self::photo()]]);
        $this->assertSame(201, $s);
        $this->assertSame(1, $r['added']);
        $this->assertSame(400, $this->call('POST', $path, ['photos' => ['data:image/png;base64,broken']])[0]);
        $this->assertSame(1, BookingPhoto::objects()->filter(['booking' => $b])->count());
        $this->assertSame(400, $this->call('POST', $path, ['photos' => array_fill(0, 30, self::photo())])[0]);
        $id = BookingPhoto::objects()->filter(['booking' => $b])->first()->pk;
        $this->assertSame(200, $this->call('DELETE', "/api/bookings/{$b->pk}/photos/{$id}")[0]);
        $this->assertSame(0, BookingPhoto::objects()->filter(['booking' => $b])->count());
    }

    public function testReusingRequestKeyWithChangedPayloadIsRejected(): void
    {
        [$b, $data] = $this->createBooking();
        $data['model'] = 'Changed after timeout';
        $this->assertSame(400, $this->call('POST', '/api/bookings', $data)[0]);
        $this->assertSame(1, Booking::objects()->count());
        $b->refreshFromDb();
        $this->assertSame('Classic', $b->model);
    }

    public function testPastDateRejectedForCustomers(): void
    {
        $data = ['date' => localtime_of(now())->modify('-1 day')->format('Y-m-d')] + $this->data;
        $q = $this->call('POST', '/api/checkout/quote', $data)[1];
        $this->assertSame(400, $this->call('POST', '/api/bookings', ['quote_token' => $q['quote_token']] + $data)[0]);
    }

    public function testExclusiveVatRounding(): void
    {
        CheckoutPolicy::objects()->update(['prices_include_vat' => false, 'shipping_taxable' => true]);
        $q = Pricing::quote(['service_package' => 'photo_review'] + $this->data, $this->customer);
        $this->assertSame('535.00', $q['total']);
        $this->assertSame('35.00', $q['vat_amount']);
    }

    public function testCustomerCannotReadStaffData(): void
    {
        foreach (['/api/bookings', '/api/customers/search', '/api/walk-in'] as $path) {
            $this->assertSame(403, $this->call('GET', $path)[0], $path);
        }
        $this->login(null);
        $this->assertSame(401, $this->call('GET', '/api/customers/search')[0]);
    }

    private function walkinPayload(array $changes = []): array
    {
        $this->login($this->front);
        $data = $changes + [
            'customer_id' => $this->customer->pk, 'mark_paid' => true, 'method' => 'cash',
            'payment_method' => 'cash', 'reference' => 'CASH-TEST', 'amount' => '1070.00',
            'color' => 'Black', 'material' => 'Leather', 'serial_number' => 'SERIAL-1',
            'accessories' => 'Box', 'expert_instruction' => 'Check stitching',
        ] + $this->data;
        [$s, $q] = $this->call('POST', '/api/checkout/quote', $data);
        $this->assertSame(200, $s, json_encode($q, JSON_UNESCAPED_UNICODE));
        $data['quote_token'] = $q['quote_token'];
        return $data;
    }

    public function testWalkinAtomicPaidJobAndRetry(): void
    {
        $data = $this->walkinPayload();
        for ($i = 0; $i < 2; $i++) {
            [$s, $r] = $this->call('POST', '/api/walk-in', $data);
            $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
            $this->assertSame('paid', $r['booking']['payment_status']);
            $this->assertSame('paid', $r['job']['payment_status']);
            $this->assertSame('Box', $r['job']['accessories']);
        }
        $this->assertSame(1, Booking::objects()->count());
        $this->assertSame(1, Job::objects()->count());
        $job = Job::objects()->get();
        $this->assertSame('Leather', $job->material);
        $this->assertSame('Check stitching', $job->expert_instruction);
        $this->assertSame('1070.00', (string) $job->price);
    }

    /**
     * A new walk-in with mark_paid is created already paid (old create_booking), so the old
     * test's wrong amount never reached the payment check. The rollback is tested where it
     * happens: receiving an existing booking whose payment fails must not leave a job behind.
     */
    public function testWalkinFailedPaymentRollsBackIntake(): void
    {
        [$b] = $this->createBooking();
        $this->login($this->front);
        $payload = ['booking_id' => $b->pk, 'mark_paid' => true, 'method' => 'cash', 'reference' => 'CASH-1', 'amount' => '1'];
        $this->assertSame(400, $this->call('POST', '/api/walk-in', $payload)[0]);
        $this->assertFalse(Job::objects()->exists());
        $b->refreshFromDb();
        $this->assertSame('unpaid', $b->payment_status);
    }

    public function testWalkinUnpaidReceiveExistingWithoutDuplicate(): void
    {
        [$s, $r] = $this->call('POST', '/api/walk-in', $this->walkinPayload(['mark_paid' => false]));
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $booking = $r['booking'];
        $this->assertSame('unpaid', $booking['payment_status']);
        [$s, $r] = $this->call('POST', '/api/walk-in', ['booking_id' => $booking['booking_id'], 'mark_paid' => true, 'method' => 'credit_card', 'reference' => 'EDC-12', 'amount' => '1070']);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('paid', $r['job']['payment_status']);
        $this->assertSame(1, Job::objects()->count());
        $this->assertSame('credit_card', $this->call('GET', '/api/walk-in', ['booking_id' => $booking['booking_id']])[1]['booking']['payment_method']);
    }

    public function testWalkinStaffManualPriceIsExplicitAndSigned(): void
    {
        $data = $this->walkinPayload(['brand' => 'Other', 'manual_service_amount' => '1250', 'price_reason' => 'Agreed quote 123', 'amount' => '1250']);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('1250.00', $r['booking']['price_snapshot']['total']);
        $this->assertSame('Agreed quote 123', $r['booking']['price_snapshot']['price_reason']);
        // A customer cannot set a manual price: it is ignored and the normal price is used.
        $this->login($this->user);
        [$s, $q] = $this->call('POST', '/api/checkout/quote', $data);
        $this->assertSame(200, $s);
        $this->assertSame('1000.00', $q['service_amount']);
        $this->assertSame('', $q['price_reason']);
    }

    /** Old create_booking tolerates a stale quote for the front desk and books at today's price. */
    public function testWalkinStaleQuoteUsesCurrentPrice(): void
    {
        $data = $this->walkinPayload(['mark_paid' => false]);
        PackagePrice::objects()->filter(['package' => 'cert_15d'])->update(['amount' => '2000']);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('2000.00', $r['booking']['price_snapshot']['total']);
        // ...but a customer booking with a stale quote is refused.
        $this->login($this->user);
        $q = $this->call('POST', '/api/checkout/quote', $this->data)[1];
        PackagePrice::objects()->filter(['package' => 'cert_15d'])->update(['amount' => '2100']);
        $this->assertSame(400, $this->call('POST', '/api/bookings', ['quote_token' => $q['quote_token']] + $this->data)[0]);
    }

    public function testWalkinCustomerForbiddenAndCounterTransfers(): void
    {
        $this->assertSame(403, $this->call('GET', '/api/walk-in')[0]);
        foreach (['transfer', 'promptpay'] as $method) {
            [$s, $r] = $this->call('POST', '/api/walk-in', $this->walkinPayload(['method' => $method, 'payment_method' => $method, 'request_key' => self::uuid()]));
            $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
            $this->assertSame($method, $r['job']['payment_method']);
        }
        $this->assertSame(200, $this->call('GET', '/api/walk-in')[0]);
    }

    public function testWalkinOnlineSlipStillRequiresAdminReview(): void
    {
        [$booking] = $this->createBooking(['payment_method' => 'promptpay', 'slip_base64' => self::photo()]);
        $this->login($this->front);
        $payload = ['booking_id' => $booking->pk, 'mark_paid' => true, 'method' => 'promptpay', 'amount' => '1070', 'reference' => 'BANK-1'];
        $this->assertSame(403, $this->call('POST', '/api/walk-in', $payload)[0]);
        $this->assertFalse(Job::objects()->exists());
        $this->login($this->admin);
        $this->assertSame(200, $this->call('POST', '/api/walk-in', $payload)[0]);
    }

    public function testWalkinWalletRetryChargesOnce(): void
    {
        $data = $this->walkinPayload(['payment_method' => 'wallet', 'method' => 'wallet']);
        for ($i = 0; $i < 2; $i++) {
            [$s, $r] = $this->call('POST', '/api/walk-in', $data);
            $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        }
        $this->customer->refreshFromDb();
        $this->assertSame('930.00', (string) $this->customer->credit_balance);
        $this->assertSame(1, CreditEntry::objects()->count());
    }

    public function testWalkinQrAmountAndPhotoJob(): void
    {
        $data = $this->walkinPayload(['service_package' => 'photo_review', 'photos' => [self::photo()], 'amount' => '500', 'mark_paid' => false]);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        [$s, $r] = $this->call('POST', '/api/walk-in/qr', ['booking_id' => $r['booking']['id']]);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('500.00', $r['amount']);
        $this->assertStringStartsWith('data:image/png', $r['qr_image']);
    }

    public function testWalkinResolvesServiceForEachPackageWithoutCatalog(): void
    {
        $this->assertFalse(ServiceType::objects()->exists());
        foreach (['cert_15d', 'cert_90d', 'photo_review'] as $code) {
            $data = $this->walkinPayload(['service_package' => $code, 'mark_paid' => false, 'request_key' => self::uuid(), 'photos' => $code === 'photo_review' ? [self::photo()] : []]);
            [$s, $r] = $this->call('POST', '/api/walk-in', $data);
            $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
            $booking = Booking::objects()->get(['pk' => $r['booking']['id']]);
            $this->assertSame($code, $booking->service_type->service_name);
            $this->assertTrue(Job::objects()->filter(['booking' => $booking])->exists());
            [$s, $retry] = $this->call('POST', '/api/walk-in', $data);
            $this->assertSame(200, $s);
            $this->assertSame($booking->pk, $retry['booking']['id']);
        }
        $this->assertSame(3, ServiceType::objects()->count());
        $this->assertSame(3, Booking::objects()->count());
        $this->assertSame(3, Job::objects()->count());
    }

    public function testWalkinNewCustomerReusesMatchingService(): void
    {
        ServiceType::create(['service_name' => 'Unrelated legacy service']);
        $matching = ServiceType::create(['service_name' => 'cert_15d']);
        $data = $this->walkinPayload(['customer_id' => null, 'customerName' => 'Walk-in regression', 'phone' => '0899999999', 'mark_paid' => false]);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $booking = Booking::objects()->get(['pk' => $r['booking']['id']]);
        $this->assertSame($matching->pk, $booking->service_type_id);
        $this->assertSame('0899999999', $booking->customer->phone_number);
        $this->assertSame(2, ServiceType::objects()->count());
    }

    public function testGeneralIntakeDoesNotFallBackToSilver(): void
    {
        MembershipLevel::objects()->all()->delete();
        MembershipLevel::create(['level_name' => 'Silver', 'certificate_price' => '0']);
        $data = $this->walkinPayload(['customer_id' => null, 'customerName' => 'General customer', 'phone' => '0899999911', 'membership_level' => 'general', 'mark_paid' => false]);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $booking = Booking::objects()->get(['pk' => $r['booking']['id']]);
        $this->assertNull($booking->customer->membership_level_id);
        $this->assertSame('general', $r['booking']['member_badge']);
        $this->assertSame('ทั่วไป', $r['booking']['customer_type']);
    }

    public function testSaleMembershipUsesIntakeSnapshotNotCurrentCustomer(): void
    {
        $silver = MembershipLevel::create(['level_name' => 'Silver', 'certificate_price' => '0']);
        $this->customer->membership_level = $silver;
        $this->customer->save();
        $data = $this->walkinPayload(['membership_level' => 'general', 'mark_paid' => false]);
        [$s, $r] = $this->call('POST', '/api/walk-in', $data);
        $this->assertSame(200, $s, json_encode($r, JSON_UNESCAPED_UNICODE));
        $booking = Booking::objects()->get(['pk' => $r['booking']['id']]);
        $this->assertSame('general', BookingSerializer::toArray($booking)['member_badge']);
        $this->assertSame('ทั่วไป', BookingSerializer::toArray($booking)['customer_type']);
        $this->customer->refreshFromDb();
        $this->assertSame($silver->pk, $this->customer->membership_level_id);
        $this->assertSame('general', $this->call('GET', '/api/walk-in', ['booking_id' => $booking->pk])[1]['booking']['member_badge']);
        $booking->price_snapshot = ['member_tier' => 'gold'] + $booking->price_snapshot;
        $booking->save();
        $this->assertSame('gold', BookingSerializer::toArray($booking)['member_badge']);
        $this->assertSame('Gold', BookingSerializer::toArray($booking)['customer_type']);
    }

    public function testPromoCodeAppliedToQuoteAndCounted(): void
    {
        PromoCode::create(['code' => 'PROMO1000', 'description' => 'Test 1000 THB discount', 'discount_type' => 'fixed', 'discount_value' => '1000', 'min_spend' => '1000', 'is_active' => true]);
        [$s, $q] = $this->call('POST', '/api/checkout/quote', ['date' => localtime_of(now())->format('Y-m-d'), 'promo_code' => 'PROMO1000'] + $this->data);
        $this->assertSame(200, $s, json_encode($q, JSON_UNESCAPED_UNICODE));
        $this->assertSame('PROMO1000', $q['promo_code']);
        $this->assertSame('1000.00', $q['promo_discount_amount']);
        $this->assertSame('70.00', $q['service_amount']);
        $this->createBooking(['date' => localtime_of(now())->format('Y-m-d'), 'promo_code' => 'PROMO1000']);
        $this->assertSame(1, PromoCode::objects()->get(['code' => 'PROMO1000'])->used_count);
    }

    /** Old administator/layout.tsx: anonymous -> /login, customers -> /member, staff see the page. */
    public function testWalkinPageAccess(): void
    {
        $page = function (?StaffUser $u): \Core\Http\Response {
            $session = Session::array();
            $r = Request::create('GET', '/authenzs/administator/walk-in');
            $r->attributes['session'] = $session;
            if ($u !== null) {
                Auth::login($r, $u);
            }
            return $this->kernel->handle($r);
        };
        $anon = $page(null);
        $this->assertSame(302, $anon->status);
        $this->assertStringContainsString('/login?next=', (string) $anon->getHeader('Location'));
        $this->assertSame('/member', $page($this->user)->getHeader('Location'));
        $res = $page($this->front);
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('id="tl-walkin"', $res->content);
        $this->assertStringContainsString('class="is-on"', $res->content);
        $this->assertStringContainsString('Walk-in (New Sale)', $res->content);
    }

    public function testApiSuccessIsEnvelopedLikeTheOldRenderer(): void
    {
        $this->login(null);
        $r = Request::create('GET', '/api/service-packages');
        $r->attributes['session'] = Session::array();
        $res = $this->kernel->handle($r);
        $body = json_decode($res->content, true);
        $this->assertSame(['data'], array_keys($body));
        $this->assertSame('cert_15d', $body['data'][0]['code']);
    }
}
