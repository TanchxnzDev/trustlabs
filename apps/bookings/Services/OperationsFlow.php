<?php

declare(strict_types=1);

namespace Apps\bookings\Services;

use Apps\accounts\Models\StaffUser;
use Apps\accounts\Support\Perm;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\CancellationRequest;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\PackagePrice;
use Apps\catalog\Models\ServicePackage;
use Apps\catalog\Services\Pricing;
use Apps\certificates\Models\Certificate;
use Apps\customers\Models\CreditEntry;
use Apps\customers\Models\Customer;
use Apps\customers\Models\TopupRequest;
use Apps\customers\Services\Credit;
use Apps\jobs\Models\Job;
use Apps\jobs\Serializers\JobSerializer;
use Apps\jobs\Services\JobFlow;
use Apps\jobs\Services\WorkflowLog;
use Apps\payments\PromptPay;
use Core\Db\DB;
use Core\Forms\ValidationError;
use Core\Http\HttpException;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Storage\Base64Image;
use Core\Support\Decimal;

/**
 * Port of the money and dispatch parts of api/workflows.py: cancellations and refunds, return
 * shipping, credit top-ups and adjustments, checkout price settings and the operations feed.
 * Each public method runs in one transaction like @transaction.atomic.
 */
final class OperationsFlow
{
    /** Decimals in plain DRF Response dicts were written as JSON numbers (float). */
    private static function num(mixed $v): float
    {
        return (float) $v;
    }

    private static function cancellationRow(CancellationRequest $c): array
    {
        return [
            'id' => $c->id, 'booking_id' => $c->booking_id, 'reason' => $c->reason, 'status' => $c->status,
            'requested_by_id' => $c->requested_by_id, 'reviewed_by_id' => $c->reviewed_by_id,
            'refund_amount' => self::num($c->refund_amount), 'refund_status' => $c->refund_status,
            'refund_reference' => $c->refund_reference, 'created_at' => $c->created_at,
        ];
    }

    /** GET operations (staff): latest bookings, jobs and cancellations (+ pending top-ups for admins). */
    public static function feed(Request $r): array
    {
        $u = $r->user;
        $out = [
            'role' => $u->is_superuser ? 'admin' : $u->role,
            'bookings' => array_map([BookingSerializer::class, 'toArray'], Booking::objects()->orderBy('-created_at')->limit(200)->toList()),
            'jobs' => array_map([JobSerializer::class, 'toArray'], Job::objects()->orderBy('-created_at')->limit(200)->toList()),
            'cancellations' => array_map([self::class, 'cancellationRow'], CancellationRequest::objects()->orderBy('-created_at')->limit(200)->toList()),
        ];
        if (Perm::isAdministrator($u)) {
            $out['topups'] = array_map(fn (TopupRequest $t) => [
                'id' => $t->id, 'customer_id' => $t->customer_id, 'customer__full_name' => $t->customer->full_name, 'amount' => self::num($t->amount),
            ], TopupRequest::objects()->filter(['status' => 'pending'])->orderBy('id')->toList());
        }
        return $out;
    }

    /**
     * PUT/POST bookings/<pk>/cancel (workflows.cancel_request). Unpaid bookings and admins cancel at
     * once; a paid booking cancelled by anyone else becomes a request for an admin to review.
     *
     * Tightened from the old view (which allowed anyone): a login is required, customers may only
     * cancel their own bookings, and "direct_cancel" counts only when staff send it.
     */
    public static function cancelRequest(Request $r, string $pk): array
    {
        $actorUser = $r->user;
        if ($actorUser === null) {
            throw PermissionDenied::for(null);
        }
        return DB::atomic(function () use ($r, $pk, $actorUser): array {
            $data = $r->data();
            $booking = Booking::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No Booking matches the given query.');
            $staff = Perm::isStaff($actorUser);
            if (!$staff && $booking->customer?->user_id !== $actorUser->pk) {
                throw HttpException::notFound('No Booking matches the given query.');
            }
            $reason = trim(JobFlow::pyStr($data['cancel_reason'] ?? ''));
            if ($reason === '') {
                $reason = 'ลูกค้ายกเลิกการจอง';
            }
            if ($booking->status === 'cancelled') {
                throw new ValidationError('รายการนี้ถูกยกเลิกไปแล้ว');
            }
            $actor = $staff ? $actorUser : null; // the old code kept only staff accounts as the actor
            $direct = ($staff && !empty($data['direct_cancel']))
                || ($actor !== null && ($actor->is_superuser || in_array($actor->role, ['admin', 'manager'], true)))
                || $booking->payment_status !== 'paid';
            if ($direct) {
                self::cancelBooking($booking, $reason, $actor, null);
                [$item] = CancellationRequest::objects()->updateOrCreate(['booking' => $booking], [
                    'reason' => $reason, 'status' => 'approved', 'requested_by' => $actor, 'reviewed_by' => $actor,
                    'refund_status' => 'not_required', 'refund_amount' => '0',
                ]);
                WorkflowLog::record($actorUser, 'cancel_approved', $booking, null, ['reason' => $reason]);
                return ['id' => $item->id, 'status' => 'cancelled', 'message' => 'ยกเลิกการจองเรียบร้อยแล้ว'];
            }
            [$item] = CancellationRequest::objects()->updateOrCreate(['booking' => $booking], ['reason' => $reason, 'requested_by' => $actor, 'status' => 'pending']);
            WorkflowLog::record($actorUser, 'cancel_requested', $booking, null, ['reason' => $reason]);
            return ['id' => $item->id, 'status' => $item->status, 'message' => 'ส่งคำขอยกเลิกแล้ว รอ Admin ตรวจสอบยอดคืนเงิน'];
        });
    }

    /** Booking + its jobs cancelled, certificates revoked (shared by both cancel paths). */
    private static function cancelBooking(Booking $booking, string $reason, ?StaffUser $actor, ?StaffUser $approver): void
    {
        $now = now();
        $booking->status = 'cancelled';
        $booking->cancel_reason = $reason;
        $booking->cancelled_by = $actor;
        $booking->cancelled_at = $now;
        $booking->save();
        $values = ['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_by' => $actor, 'cancelled_at' => $now];
        if ($approver !== null) {
            $values['cancel_approved_by'] = $approver;
        }
        Job::objects()->filter(['booking' => $booking])->update($values);
        $jobIds = Job::objects()->filter(['booking' => $booking])->valuesList('id');
        if ($jobIds) {
            Certificate::objects()->filter(['job__in' => $jobIds])->update(['cert_status' => 'revoked', 'revoke_reason' => $reason]);
        }
    }

    /** POST cancellations/<pk>/review (front desk): approve / reject a request, or record the refund payout. */
    public static function cancelReview(Request $r, int $pk): array
    {
        return DB::atomic(function () use ($r, $pk): array {
            $data = $r->data();
            $item = CancellationRequest::objects()->filter(['pk' => $pk])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No CancellationRequest matches the given query.');
            $booking = Booking::objects()->filter(['pk' => $item->booking_id])->selectForUpdate()->get();
            $action = $data['action'] ?? null;
            if ($action === 'refund') {
                if ($item->status !== 'approved' || !in_array($item->refund_status, ['pending', 'paid_out'], true)) {
                    throw new ValidationError('ยังไม่มีรายการคืนเงินที่อนุมัติ');
                }
                if ($item->refund_status === 'paid_out') {
                    return ['status' => 'paid_out'];
                }
                $reference = trim(JobFlow::pyStr($data['reference'] ?? ''));
                if ($reference === '') {
                    throw new ValidationError('กรุณาระบุเลขอ้างอิงหลักฐานคืนเงิน');
                }
                $item->refund_status = 'paid_out';
                $item->refund_reference = $reference;
                $item->save();
                WorkflowLog::record($r->user, 'refund_paid_out', $booking, null, ['reference' => $reference, 'amount' => Pricing::money($item->refund_amount)]);
                return ['status' => 'paid_out'];
            }
            if ($item->status !== 'pending') {
                return ['status' => $item->status];
            }
            if (!in_array($action, ['approve', 'reject'], true)) {
                throw new ValidationError('คำสั่งไม่ถูกต้อง');
            }
            $amount = Pricing::money($data['refund_amount'] ?? 0);
            $max = $booking->payment_status === 'paid' ? Pricing::money($booking->price_snapshot['total'] ?? 0) : '0.00';
            if (Decimal::cmp($amount, '0') < 0 || Decimal::cmp($amount, $max) > 0) {
                throw new ValidationError('ยอดคืนต้องไม่เกินยอดชำระจริง');
            }
            $item->status = $action === 'approve' ? 'approved' : 'rejected';
            $item->reviewed_by = $r->user;
            if ($action === 'approve') {
                $item->refund_amount = $amount;
                $item->refund_status = Decimal::cmp($amount, '0') !== 0 ? 'pending' : 'not_required';
                self::cancelBooking($booking, $item->reason, $r->user, $r->user);
            }
            $item->save();
            WorkflowLog::record($r->user, 'cancel_' . $action, $booking, null, ['refund_amount' => $amount]);
            return ['status' => $item->status];
        });
    }

    /** POST bookings/<pk>/cancel-review (front desk): the same review, found by booking. */
    public static function bookingCancelReview(Request $r, string $pk): array
    {
        return DB::atomic(function () use ($r, $pk): array {
            $booking = Booking::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No Booking matches the given query.');
            $item = CancellationRequest::objects()->filter(['booking' => $booking])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No CancellationRequest matches the given query.');
            return self::cancelReview($r, $item->id);
        });
    }

    /** POST jobs/<pk>/shipping (front desk): one step along the return-shipping path. */
    public static function shipping(Request $r, string $pk): array
    {
        return DB::atomic(function () use ($r, $pk): array {
            $data = $r->data();
            $job = Job::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No Job matches the given query.');
            if (!in_array($job->status, ['completed', 'cancelled'], true)) {
                throw new ValidationError('งานยังไม่พร้อมคืนสินค้า');
            }
            if ($job->service_package === 'photo_review') {
                throw new ValidationError('Photo Review ไม่มีการส่งคืนสินค้า');
            }
            $new = $data['shipping_status'] ?? null;
            $transitions = ['not_applicable' => ['delivered'], 'pending_return' => ['ready_to_ship'], 'ready_to_ship' => ['shipped'], 'shipped' => ['delivered'], 'delivered' => []];
            if ($new === $job->shipping_status) {
                // The Operations page saves a tracking number by sending the current status; the old
                // view returned here without saving it. Store it (no status change, nothing else).
                if (array_key_exists('tracking_number', $data) && $job->shipping_status !== 'delivered') {
                    $tracking = trim(JobFlow::pyStr($data['tracking_number']));
                    if ($tracking !== (string) ($job->tracking_number ?? '')) {
                        $job->tracking_number = $tracking;
                        $job->save(['tracking_number']);
                        WorkflowLog::record($r->user, 'shipping', null, $job, ['status' => $new, 'tracking_number' => $tracking]);
                    }
                }
                return ['status' => $new];
            }
            if (!in_array($new, $transitions[$job->shipping_status] ?? [], true)) {
                throw new ValidationError('ลำดับสถานะส่งคืนไม่ถูกต้อง');
            }
            $tracking = trim(array_key_exists('tracking_number', $data) ? JobFlow::pyStr($data['tracking_number']) : (string) ($job->tracking_number ?? ''));
            if ($new === 'shipped' && $tracking === '') {
                throw new ValidationError('กรุณาระบุเลขพัสดุหรืออ้างอิงการจัดส่ง');
            }
            $job->shipping_status = $new;
            $job->tracking_number = $tracking;
            $job->save();
            WorkflowLog::record($r->user, 'shipping', null, $job, ['status' => $new, 'tracking_number' => $tracking]);
            return ['status' => $new];
        });
    }

    private static function ownCustomer(Request $r): Customer
    {
        return Customer::objects()->filter(['user' => $r->user])->first() ?? throw HttpException::notFound('No Customer matches the given query.');
    }

    /** POST customer/topup/initiate (logged in): PromptPay QR for a credit top-up of at least 100 baht. */
    public static function topupInitiate(Request $r): array
    {
        $customer = self::ownCustomer($r);
        $data = $r->data();
        $amount = Pricing::money($data['amount'] ?? null);
        if (Decimal::cmp($amount, '100') < 0 || ($data['payment_method'] ?? 'promptpay') !== 'promptpay') {
            throw new ValidationError('เติมขั้นต่ำ 100 บาท ผ่าน PromptPay');
        }
        $qr = PromptPay::qrImage($amount);
        $topup = TopupRequest::create(['customer' => $customer, 'amount' => $amount]);
        return ['topup_id' => $topup->pk, 'amount' => $amount, 'qr_image' => $qr, 'payment_method' => 'promptpay'];
    }

    /** POST customer/topup/submit-slip (logged in): attach the transfer slip; an admin reviews it. */
    public static function topupSlip(Request $r): array
    {
        return DB::atomic(function () use ($r): array {
            $data = $r->data();
            $id = $data['topup_id'] ?? null;
            $topup = is_numeric($id) ? TopupRequest::objects()->filter(['pk' => (int) $id, 'customer__user' => $r->user])->selectForUpdate()->first() : null;
            if ($topup === null) {
                throw HttpException::notFound('No TopupRequest matches the given query.');
            }
            if ($topup->status !== 'pending') {
                throw new ValidationError('รายการถูกตรวจสอบแล้ว');
            }
            $topup->evidence = Base64Image::check($data['slip_base64'] ?? null);
            $topup->save(['evidence']);
            return ['status' => 'pending', 'message' => 'รับสลิปแล้ว รอผู้ดูแลตรวจสอบก่อนเพิ่มเครดิต'];
        });
    }

    /** GET/POST topups/<pk>/review (administrator): show the slip, then approve (adds credit) or reject. */
    public static function topupReview(Request $r, int $pk): array
    {
        return DB::atomic(function () use ($r, $pk): array {
            $topup = TopupRequest::objects()->filter(['pk' => $pk])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No TopupRequest matches the given query.');
            if ($r->method === 'GET') {
                return ['evidence' => $topup->evidence, 'amount' => Pricing::money($topup->amount)];
            }
            if ($topup->status !== 'pending') {
                return ['status' => $topup->status];
            }
            $data = $r->data();
            $action = $data['action'] ?? null;
            $reference = trim(JobFlow::pyStr($data['reference'] ?? ''));
            if (!in_array($action, ['approve', 'reject'], true) || $reference === '') {
                throw new ValidationError('กรุณาระบุผลและเลขอ้างอิง/เหตุผล');
            }
            if ($action === 'approve') {
                if ($topup->evidence === '' || Decimal::cmp(Pricing::money($data['amount'] ?? null), Pricing::money($topup->amount)) !== 0) {
                    throw new ValidationError('กรุณาตรวจหลักฐานและยอดให้ตรง');
                }
                Credit::change($topup->customer, Pricing::money($topup->amount), 'topup:' . $topup->pk, $reference, $r->user);
                $topup->approved_at = now();
            }
            $topup->status = $action === 'approve' ? 'approved' : 'rejected';
            $topup->save();
            WorkflowLog::record($r->user, 'topup_' . $action, null, null, ['topup_id' => $topup->pk, 'reference' => $reference]);
            return ['status' => $topup->status];
        });
    }

    /** POST members/credit (administrator): manual credit add / deduct with an idempotency key. */
    public static function creditAdjust(Request $r): array
    {
        $data = $r->data();
        $id = $data['customer_id'] ?? null;
        $customer = is_numeric($id) ? Customer::objects()->filter(['pk' => (int) $id])->first() : null;
        if ($customer === null) {
            throw HttpException::notFound('No Customer matches the given query.');
        }
        $amount = Pricing::money($data['amount'] ?? null);
        $reason = trim(JobFlow::pyStr($data['reason'] ?? ''));
        $key = strtolower(trim(JobFlow::pyStr($data['request_key'] ?? '')));
        // uuid.UUID() accepts the plain hex form too; store the canonical dashed form.
        $hex = str_replace(['urn:uuid:', '{', '}', '-'], '', $key);
        if (!preg_match('/^[0-9a-f]{32}$/', $hex)) {
            throw new ValidationError('กรุณาระบุรหัสรายการ');
        }
        $uuid = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
        $type = $data['type'] ?? null;
        if (Decimal::cmp($amount, '0') <= 0 || $reason === '' || !in_array($type, ['add', 'deduct'], true)) {
            throw new ValidationError('ระบุจำนวนเงินบวก เหตุผล และประเภทปรับยอด');
        }
        $entry = Credit::change($customer, $type === 'add' ? $amount : '-' . $amount, 'adjust:' . $uuid, $reason, $r->user);
        return ['credit_balance' => Pricing::money($entry->balance_after)];
    }

    /** GET members/transactions (staff): the last 200 credit ledger rows. */
    public static function creditHistory(): array
    {
        return array_map(function (CreditEntry $x): array {
            $c = $x->customer;
            $amount = Pricing::money($x->amount);
            return [
                'transaction_id' => $x->reference, 'full_name' => $c->full_name, 'phone' => $c->phone_number,
                'description' => $x->reason, 'amount' => ltrim($amount, '-'), 'balance_after' => Pricing::money($x->balance_after),
                'type' => Decimal::cmp($amount, '0') > 0 ? 'topup' : 'deduct', 'created_at' => JobFlow::isoUtc($x->created_at),
            ];
        }, CreditEntry::objects()->orderBy('-created_at')->limit(200)->toList());
    }

    /** GET/PUT settings/checkout (administrator): checkout policy, package prices and validity days. */
    public static function pricingSettings(Request $r): array
    {
        return DB::atomic(function () use ($r): array {
            [$policy] = CheckoutPolicy::objects()->getOrCreate(['pk' => 1]);
            if ($r->method === 'PUT') {
                $d = $r->data();
                foreach (['approved', 'prices_include_vat', 'shipping_taxable'] as $f) {
                    if (array_key_exists($f, $d)) {
                        if (!is_bool($d[$f])) {
                            throw new ValidationError('ค่าการตั้งค่าไม่ถูกต้อง');
                        }
                        $policy->{$f} = $d[$f];
                    }
                }
                if (array_key_exists('shipping_fee', $d)) {
                    $fee = Pricing::money($d['shipping_fee']);
                    if (Decimal::cmp($fee, '0') < 0) {
                        throw new ValidationError('ค่าส่งต้องไม่ติดลบ');
                    }
                    $policy->shipping_fee = $fee;
                }
                if (!empty($d['delete_rate_id']) && is_numeric($d['delete_rate_id'])) {
                    PackagePrice::objects()->filter(['pk' => (int) $d['delete_rate_id']])->delete();
                }
                if (!empty($d['rate']) && is_array($d['rate'])) {
                    $rate = $d['rate'];
                    $package = ServicePackage::objects()->filter(['code' => JobFlow::pyStr($rate['package'] ?? '')])->first()
                        ?? throw HttpException::notFound('No ServicePackage matches the given query.');
                    if ($package->code === 'photo_review') {
                        throw new ValidationError('Photo Review ใช้ราคา 500 คงที่');
                    }
                    $amount = Pricing::money($rate['amount'] ?? null);
                    $brand = trim(JobFlow::pyStr($rate['brand'] ?? ''));
                    if (Decimal::cmp($amount, '0') < 0 || !in_array($rate['category'] ?? null, ['Bag', 'Watch', 'Clothes', 'Shoes', 'Accessories'], true) || $brand === '') {
                        throw new ValidationError('ราคา ประเภท หรือแบรนด์ไม่ถูกต้อง');
                    }
                    $tier = strtolower(trim(JobFlow::pyStr($rate['member_tier'] ?? 'general')));
                    if (array_key_exists($tier, Pricing::MEMBER_PRICE_FACTORS) && $tier !== 'general') {
                        throw new ValidationError('กรุณาแก้ราคาทั่วไป: Silver ราคาเท่าทั่วไป, Gold ลด 15%, Platinum ลด 5% อัตโนมัติ');
                    }
                    PackagePrice::objects()->updateOrCreate(['package' => $package, 'category' => $rate['category'], 'brand' => $brand, 'member_tier' => $tier], ['amount' => $amount]);
                }
                if (!empty($d['package']) && is_array($d['package'])) {
                    $p = $d['package'];
                    $package = ServicePackage::objects()->filter(['code' => JobFlow::pyStr($p['code'] ?? '')])->first()
                        ?? throw HttpException::notFound('No ServicePackage matches the given query.');
                    $days = $p['validity_days'] ?? null;
                    if ($package->code === 'photo_review' || !is_int($days) || $days < 1 || $days > 365) {
                        throw new ValidationError('อายุรับรองต้องเป็นจำนวนวัน 1–365 สำหรับแพ็กเกจตรวจจริง');
                    }
                    $package->validity_days = $days;
                    $package->save();
                }
                // The old view changed the policy in memory but never saved it; this saves it.
                $policy->save();
                WorkflowLog::record($r->user, 'pricing_update', null, null, ['approved' => $policy->approved]);
            }
            $rates = [];
            foreach (PackagePrice::objects()->orderBy('id')->toList() as $p) {
                $tier = strtolower((string) $p->member_tier);
                if (!array_key_exists($tier, Pricing::MEMBER_PRICE_FACTORS) || $tier === 'general') {
                    $rates[] = ['id' => $p->id, 'package_id' => $p->package_id, 'category' => $p->category, 'brand' => $p->brand, 'member_tier' => $p->member_tier, 'amount' => self::num($p->amount)];
                }
            }
            $packages = array_map(fn ($p) => ['code' => $p->code, 'name' => $p->name, 'validity_days' => $p->validity_days, 'sort_order' => $p->sort_order, 'enabled' => $p->enabled],
                ServicePackage::objects()->orderBy('sort_order')->toList());
            return [
                'policy' => ['approved' => $policy->approved, 'prices_include_vat' => $policy->prices_include_vat, 'shipping_taxable' => $policy->shipping_taxable, 'shipping_fee' => Pricing::money($policy->shipping_fee)],
                'rates' => $rates,
                'packages' => $packages,
            ];
        });
    }
}
