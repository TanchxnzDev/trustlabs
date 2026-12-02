<?php

declare(strict_types=1);

namespace Apps\bookings\Services;

use Apps\accounts\Models\Branch;
use Apps\accounts\Support\Perm;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Models\CancellationRequest;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServiceType;
use Apps\catalog\Services\Pricing;
use Apps\certificates\Models\Certificate;
use Apps\customers\Models\Customer;
use Apps\customers\Services\Credit;
use Apps\jobs\Models\Job;
use Apps\jobs\Serializers\JobSerializer;
use Apps\jobs\Services\WorkflowLog;
use Apps\notifications\Services\Line;
use Apps\notifications\Services\Mailer;
use Apps\notifications\Services\StaffOutbox;
use Apps\payments\PromptPay;
use Core\Db\DB;
use Core\Db\DoesNotExist;
use Core\Db\Fields\UUIDField;
use Core\Forms\ValidationError;
use Core\Http\HttpException;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Security\Signer;
use Core\Storage\Base64Image;
use Core\Support\AfterResponse;
use Core\Support\Decimal;

/**
 * Port of the booking parts of api/workflows.py: create_booking, receive_booking (check-in),
 * receive_payment (counter payment), walkin, walkin_qr and booking_receipt.
 * Every public method runs inside one database transaction, like @transaction.atomic.
 */
final class BookingFlow
{
    private const ADDRESS_FIELDS = ['return_address_name', 'return_phone', 'return_address_detail', 'return_subdistrict', 'return_district', 'return_province', 'return_postal_code'];

    /** workflows.pk_value(): "BK-260101-012" -> 12 */
    public static function pkValue(mixed $value): int
    {
        $last = (string) (explode('-', (string) $value)[substr_count((string) $value, '-')] ?? '');
        if (!preg_match('/^\s*[+-]?\d+\s*$/', $last)) {
            throw new ValidationError('รหัสรายการไม่ถูกต้อง');
        }
        return (int) $last;
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /** commerce.customer_for() */
    public static function customerFor(Request $request, array $data): ?Customer
    {
        $user = $request->user;
        if (Perm::isStaff($user) && !empty($data['customer_id'])) {
            $c = is_numeric($data['customer_id']) ? Customer::objects()->filter(['pk' => (int) $data['customer_id']])->first() : null;
            return $c ?? throw new ValidationError('ไม่พบลูกค้า');
        }
        if ($user !== null) {
            return Customer::objects()->filter(['user' => $user])->first();
        }
        return null;
    }

    /** Python json.dumps(sort_keys=True, ensure_ascii=False) used for the request fingerprint. */
    public static function pyJson(mixed $v): string
    {
        if (is_array($v)) {
            if (array_is_list($v)) {
                return '[' . implode(', ', array_map([self::class, 'pyJson'], $v)) . ']';
            }
            ksort($v, SORT_STRING);
            $parts = [];
            foreach ($v as $k => $x) {
                $parts[] = json_encode((string) $k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ': ' . self::pyJson($x);
            }
            return '{' . implode(', ', $parts) . '}';
        }
        if ($v === null) {
            return 'null';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_float($v)) {
            return fmod($v, 1.0) === 0.0 && abs($v) < 1e16 ? sprintf('%.1f', $v) : (string) $v;
        }
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function receiptToken(Booking $b): string
    {
        return Signer::dumps(['booking_id' => $b->pk, 'request_key' => (string) $b->request_key], 'receipt');
    }

    private static function schedulePaymentConfirmation(Booking $booking): void
    {
        $id = $booking->pk;
        DB::onCommit(static function () use ($id): void {
            AfterResponse::run(static function () use ($id): void {
                $b = Booking::objects()->filter(['pk' => $id])->first();
                if ($b !== null) {
                    Mailer::paymentConfirmation($b);
                }
            });
        });
    }

    /**
     * workflows.create_booking(). Returns [response data, http status].
     * @return array{0: array, 1: int}
     */
    public static function create(Request $request, array $data): array
    {
        return DB::atomic(function () use ($request, $data): array {
            $user = $request->user;
            $key = strtolower(trim(self::str($data['request_key'] ?? '')));
            if (!preg_match('/^[0-9a-f]{8}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{12}$/', $key)) {
                throw new ValidationError('กรุณาส่งรหัสรายการ request_key');
            }
            $key = preg_replace('/^(.{8})-?(.{4})-?(.{4})-?(.{4})-?(.{12})$/', '$1-$2-$3-$4-$5', $key);
            $withoutToken = $data;
            unset($withoutToken['quote_token']);
            $fingerprint = hash('sha256', self::pyJson($withoutToken));
            $customer = self::customerFor($request, $data);
            if ($customer !== null) {
                Customer::objects()->filter(['pk' => $customer->pk])->selectForUpdate()->get();
            }
            $branchId = $data['branch_id'] ?? null;
            $branch = !empty($branchId) && is_numeric($branchId) ? Branch::objects()->filter(['pk' => (int) $branchId, 'is_active' => true])->first() : null;
            $branch ??= Branch::objects()->filter(['is_active' => true])->orderBy('id')->first() ?? Branch::objects()->orderBy('id')->first();
            $branch ??= Branch::create(['name' => 'สาขาหลัก (Head Office)', 'is_active' => true]);

            $previous = Booking::objects()->filter(['request_key' => $key])->first();
            if ($previous !== null) {
                if ($previous->request_fingerprint !== $fingerprint) {
                    throw new ValidationError('รหัสรายการนี้บันทึกข้อมูลชุดอื่นแล้ว กรุณาตรวจรายการเดิมก่อนสร้างใหม่');
                }
                if ($customer !== null && $previous->customer_id !== $customer->pk) {
                    throw PermissionDenied::for($user);
                }
                return [['booking_id' => $previous->pk, 'status' => $previous->status, 'payment_status' => $previous->payment_status, 'receipt_token' => self::receiptToken($previous)], 200];
            }
            $isFrontDesk = Perm::isFrontDesk($user);
            $snapshot = Pricing::quote($data, $customer, $isFrontDesk);
            if (!$isFrontDesk || !empty($data['quote_token'])) {
                try {
                    Pricing::verifyQuote(is_string($data['quote_token'] ?? null) ? $data['quote_token'] : null, $snapshot, $customer);
                } catch (\Throwable $e) {
                    if (!$isFrontDesk) {
                        throw $e;
                    }
                }
            }

            if ($customer === null) {
                $name = trim(self::str($data['customerName'] ?? ''));
                $phone = preg_replace('/\D/u', '', self::str($data['phone'] ?? ''));
                if ($name === '' || strlen($phone) < 9) {
                    throw new ValidationError('กรุณาระบุชื่อและเบอร์โทรให้ครบ');
                }
                $customer = Customer::objects()->filter(['phone_number' => $phone])->first();
                if ($customer === null) {
                    $tier = mb_strtolower(trim((string) ($snapshot['member_tier'] ?? 'general')));
                    $membership = MembershipLevel::objects()->filter(['level_name__iexact' => $tier])->first();
                    if ($membership === null && $tier !== 'general') {
                        throw new ValidationError('ไม่พบระดับสมาชิกที่เลือก กรุณาตรวจสอบข้อมูลสมาชิก');
                    }
                    $customer = Customer::create([
                        'full_name' => $name, 'phone_number' => $phone,
                        'email' => self::str($data['email'] ?? '') ?: null, 'line_id' => self::str($data['line_id'] ?? '') ?: null,
                        'membership_level' => $membership, 'note' => self::str($data['customer_note'] ?? ''),
                    ]);
                }
            }

            $dateRaw = self::str($data['date'] ?? '');
            $tsRaw = trim(explode('-', self::str($data['timeSlot'] ?? ''))[0]);
            if (strlen($tsRaw) === 5) {
                $tsRaw .= ':00';
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateRaw, local_tz());
            if ($date === false || $date->format('Y-m-d') !== $dateRaw || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $tsRaw)) {
                throw new ValidationError('กรุณาระบุวันและเวลานัดหมาย');
            }
            if ($dateRaw < localtime_of(now())->format('Y-m-d') && !Perm::isStaff($user)) {
                throw new ValidationError('วันนัดหมายต้องไม่เป็นวันที่ผ่านมาแล้ว');
            }
            if (trim(self::str($data['model'] ?? '')) === '') {
                throw new ValidationError('กรุณาระบุรุ่นสินค้า');
            }
            $address = [];
            foreach (self::ADDRESS_FIELDS as $k) {
                $address[$k] = $snapshot['delivery_method'] === 'shipping' ? trim(self::str($data[$k] ?? '')) : '';
                $limit = Booking::meta()->field($k)->maxLength ?? 2000;
                if (mb_strlen($address[$k]) > $limit) {
                    throw new ValidationError('ข้อมูลที่อยู่ยาวเกินกำหนด');
                }
            }
            if ($snapshot['delivery_method'] === 'shipping' && in_array('', $address, true)) {
                throw new ValidationError('กรุณากรอกที่อยู่ส่งคืนให้ครบ');
            }
            $payment = $data['payment_method'] ?? 'shop';
            $allowed = $isFrontDesk ? ['shop', 'promptpay', 'wallet', 'cash', 'credit_card', 'transfer'] : ['shop', 'promptpay', 'wallet', 'transfer'];
            if (!in_array($payment, $allowed, true)) {
                throw new ValidationError('ไม่รองรับช่องทางชำระนี้');
            }
            if ($payment === 'transfer' && !$isFrontDesk && !PromptPay::bankDetails()['enabled']) {
                throw new ValidationError('ช่องทางโอนบัญชียังไม่เปิด กรุณาติดต่อร้าน');
            }
            if ($payment === 'wallet' && $user === null) {
                throw PermissionDenied::for(null, 'กรุณาเข้าสู่ระบบก่อนใช้เครดิต');
            }
            $evidence = (!empty($data['slip_base64']) && in_array($payment, ['promptpay', 'transfer'], true)) ? Base64Image::check($data['slip_base64']) : '';
            if (in_array($payment, ['promptpay', 'transfer'], true) && $evidence === '' && !$isFrontDesk) {
                throw new ValidationError('กรุณาแนบสลิปชำระเงิน');
            }
            $paidInitial = $payment === 'wallet' || ($isFrontDesk && (!empty($data['mark_paid']) || !empty($data['paid'])));
            $paymentStatus = $evidence !== '' ? 'pending_review' : ($paidInitial ? 'paid' : 'unpaid');
            $bookingStatus = $paymentStatus === 'paid' ? 'confirmed' : 'pending';

            [$service] = ServiceType::objects()->getOrCreate(['service_name' => $snapshot['service_package']], ['description' => 'Inspection Service']);

            $promo = null;
            $promoStr = (string) ($snapshot['promo_code'] ?? '');
            if ($promoStr !== '') {
                $promo = PromoCode::objects()->filter(['code__iexact' => $promoStr])->first();
                if ($promo !== null) {
                    $promo->used_count = $promo->used_count + 1;
                    $promo->save(['used_count']);
                }
            }

            $booking = Booking::create([
                'customer' => $customer, 'branch' => $branch, 'booking_date' => $dateRaw, 'booking_time' => $tsRaw,
                'service_type' => $service, 'service_package' => $snapshot['service_package'], 'category' => $snapshot['category'],
                'brand_name' => $snapshot['brand'], 'model' => self::str($data['model']), 'note' => self::str($data['note'] ?? ''),
                'price_snapshot' => $snapshot, 'promo_code' => $promo, 'promo_code_str' => $promoStr,
                'delivery_method' => $snapshot['delivery_method'], 'shipping_fee' => $snapshot['shipping_fee'],
                'payment_method' => $payment, 'payment_evidence' => $evidence, 'request_key' => $key, 'request_fingerprint' => $fingerprint,
                'payment_status' => $paymentStatus, 'status' => $bookingStatus,
            ] + $address);
            if ($payment === 'wallet') {
                Credit::change($customer, '-' . Pricing::money($snapshot['total']), "booking:{$booking->pk}", 'ชำระค่าบริการ', $user);
                WorkflowLog::record($user, 'wallet_payment', $booking, null, ['amount' => $snapshot['total']]);
            }
            if ($booking->payment_status === 'paid') {
                if ($payment !== 'wallet') {
                    WorkflowLog::record($user, 'counter_payment', $booking, null, ['method' => $payment, 'amount' => $snapshot['total'], 'reference' => trim(self::str($data['reference'] ?? ''))]);
                }
                self::schedulePaymentConfirmation($booking);
            }

            $photos = $data['photos'] ?? [];
            if (!is_array($photos) || !array_is_list($photos) || count($photos) > 20) {
                throw new ValidationError('แนบภาพได้สูงสุด 20 ภาพ');
            }
            if ($snapshot['service_package'] === 'photo_review' && $photos === []) {
                throw new ValidationError('Photo Review ต้องแนบภาพสินค้า');
            }
            foreach ($photos as $photo) {
                $path = Base64Image::store(Base64Image::check($photo), BookingPhoto::meta()->field('photo')->uploadDirectory());
                BookingPhoto::create(['booking' => $booking, 'photo' => $path, 'photo_type' => 'customer']);
            }

            StaffOutbox::queue("booking:{$booking->pk}:created", 'booking_created', ['booking_id' => $booking->pk], ['line']);
            $id = $booking->pk;
            DB::onCommit(static function () use ($id): void {
                AfterResponse::run(static function () use ($id): void {
                    $b = Booking::objects()->filter(['pk' => $id])->first();
                    if ($b !== null) {
                        Line::bookingNotification($b);
                    }
                });
            });

            return [[
                'booking_id' => $booking->pk, 'status' => $booking->status, 'payment_status' => $booking->payment_status,
                'quote' => $snapshot, 'receipt_token' => self::receiptToken($booking),
            ], 201];
        });
    }

    /**
     * workflows.receive_booking() (check-in): create the job once, or update the existing one.
     * @return array{0: array, 1: int}
     */
    public static function checkIn(Request $request, int $bookingId, array $data): array
    {
        return DB::atomic(function () use ($request, $bookingId, $data): array {
            $booking = Booking::objects()->filter(['pk' => $bookingId])->selectForUpdate()->first() ?? throw HttpException::notFound('No Booking matches the given query.');
            if ($booking->status === 'cancelled') {
                throw new ValidationError('รายการถูกยกเลิกแล้ว');
            }
            $existing = Job::objects()->filter(['booking' => $booking])->first();
            if ($existing !== null) {
                foreach (['serial_number', 'color', 'material', 'accessories', 'notes', 'expert_instruction'] as $f) {
                    if (array_key_exists($f, $data)) {
                        $existing->{$f} = trim(self::pyStr($data[$f]));
                    }
                }
                if (array_key_exists('brand', $data) || array_key_exists('brand_name', $data)) {
                    $existing->brand = trim(self::pyStr(($data['brand'] ?? null) ?: ($data['brand_name'] ?? null)));
                }
                if (array_key_exists('model', $data)) {
                    $existing->model = trim(self::pyStr($data['model']));
                }
                $existing->save();
                return [JobSerializer::toArray($existing), 200];
            }
            $snap = is_array($booking->price_snapshot) ? $booking->price_snapshot : [];
            if ($snap === [] || !$booking->service_package) {
                throw new ValidationError('รายการเดิมต้องตรวจทานแพ็กเกจและราคาใหม่ก่อนรับงาน');
            }
            $job = self::newJob($booking, $data, [
                'category' => $booking->category,
                'brand' => $data['brand'] ?? $booking->brand_name,
                'model' => $data['model'] ?? $booking->model,
                'color' => $data['color'] ?? '',
                'serial_number' => $data['serial_number'] ?? '',
                'material' => $data['material'] ?? '',
                'sub_category' => $data['sub_category'] ?? '',
                'accessories' => $data['accessories'] ?? '',
                'notes' => $data['note'] ?? $booking->note,
                'expert_instruction' => $data['expert_instruction'] ?? '',
                'price_snapshot' => $snap,
                'price' => $snap['total'],
                'vat_amount' => $snap['vat_amount'],
            ]);
            WorkflowLog::record($request->user, 'check_in', $booking, $job);
            StaffOutbox::queue("job:{$job->pk}:created", 'job_created', ['job_id' => $job->pk, 'booking_id' => $booking->pk]);
            return [JobSerializer::toArray($job), 201];
        });
    }

    /** Python str() of a JSON value (True -> "True", None -> "None"). */
    private static function pyStr(mixed $v): string
    {
        return match (true) {
            $v === null => 'None',
            $v === true => 'True',
            $v === false => 'False',
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            default => (string) $v,
        };
    }

    /** Daily queue number "<branch>-<nnn>" under a branch lock, then the Job row. */
    private static function newJob(Booking $booking, array $data, array $fields): Job
    {
        Branch::objects()->filter(['pk' => $booking->branch_id])->selectForUpdate()->get();
        $count = Job::objects()->filter(['created_at__date' => localtime_of(now())->format('Y-m-d')])->count();
        $tag = trim(self::str(($data['tag_code'] ?? null) ?: ($data['cert_code'] ?? null) ?: ''));
        return Job::create($fields + [
            'booking' => $booking,
            'customer' => $booking->customer_id,
            'tag_code' => $tag,
            'queue_no' => sprintf('%d-%03d', $booking->branch_id, $count + 1),
            'service_package' => $booking->service_package,
            'payment_method' => $booking->payment_method,
            'payment_status' => $booking->payment_status,
            'shipping_status' => $booking->delivery_method === 'shipping' ? 'pending_return' : 'not_applicable',
        ]);
    }

    /** workflows.receive_payment() (counter payment: cash / card / transfer / PromptPay). */
    public static function receivePayment(Request $request, int $bookingId, array $data): array
    {
        return DB::atomic(function () use ($request, $bookingId, $data): array {
            $booking = Booking::objects()->filter(['pk' => $bookingId])->selectForUpdate()->first() ?? throw HttpException::notFound('No Booking matches the given query.');
            if ($booking->payment_status === 'paid') {
                return ['status' => 'paid'];
            }
            $method = $data['method'] ?? null;
            $reference = trim(self::str($data['reference'] ?? ''));
            $snap = is_array($booking->price_snapshot) ? $booking->price_snapshot : [];
            if (!in_array($method, ['cash', 'credit_card', 'transfer', 'promptpay'], true) || $reference === '' || $booking->status === 'cancelled' || $snap === []) {
                throw new ValidationError('เลือกช่องทางรับเงินพร้อมเลขอ้างอิงรายการ');
            }
            if (Pricing::money($data['amount'] ?? null) !== Pricing::money($snap['total'])) {
                throw new ValidationError('ยอดรับชำระไม่ตรง');
            }
            if ($booking->payment_status === 'pending_review' && !Perm::isAdministrator($request->user)) {
                throw PermissionDenied::for($request->user, 'รายการแนบสลิปออนไลน์ต้องให้ผู้ดูแลตรวจสอบก่อน');
            }
            $booking->payment_status = 'paid';
            $booking->payment_method = $method;
            if ($booking->status === 'pending') {
                $booking->status = 'confirmed';
            }
            $booking->save();
            Job::objects()->filter(['booking' => $booking])->update(['payment_status' => 'paid', 'payment_method' => $method]);
            WorkflowLog::record($request->user, 'counter_payment', $booking, null, ['method' => $method, 'reference' => $reference]);
            self::schedulePaymentConfirmation($booking);
            return ['status' => 'paid'];
        });
    }

    /** workflows.payment_review(): admins see the slip (GET) and approve / reject it (POST). */
    public static function paymentReview(Request $request, int $bookingId, array $data): array
    {
        return DB::atomic(function () use ($request, $bookingId, $data): array {
            $booking = Booking::objects()->filter(['pk' => $bookingId])->selectForUpdate()->first() ?? throw HttpException::notFound('No Booking matches the given query.');
            if ($request->method === 'GET') {
                return ['evidence' => $booking->payment_evidence, 'quote' => $booking->price_snapshot ?: new \stdClass()];
            }
            $snap = is_array($booking->price_snapshot) ? $booking->price_snapshot : [];
            if ($booking->status === 'cancelled' || $snap === []) {
                throw new ValidationError('ไม่สามารถรับชำระรายการนี้');
            }
            if ($booking->payment_status === 'paid') {
                return ['status' => 'paid'];
            }
            $action = $data['action'] ?? null;
            $reference = trim(self::pyStr($data['reference'] ?? ''));
            if (!in_array($action, ['approve', 'reject'], true) || $reference === '') {
                throw new ValidationError('กรุณาระบุผลและเลขอ้างอิง/เหตุผล');
            }
            if ($action === 'approve' && !in_array($booking->payment_method, ['promptpay', 'transfer'], true)) {
                throw new ValidationError('รายการหน้าร้านให้ใช้บันทึกเงินสด/EDC');
            }
            if ($action === 'approve' && Pricing::money($data['amount'] ?? null) !== Pricing::money($snap['total'])) {
                throw new ValidationError('ยอดที่ตรวจสอบไม่ตรงกับยอดรายการ');
            }
            $booking->payment_status = $action === 'approve' ? 'paid' : 'rejected';
            if ($action === 'approve' && $booking->status === 'pending') {
                $booking->status = 'confirmed';
            }
            $booking->save();
            Job::objects()->filter(['booking' => $booking])->update(['payment_status' => $booking->payment_status]);
            WorkflowLog::record($request->user, 'payment_' . $action, $booking, null, ['reference' => $reference, 'amount' => $snap['total']]);
            return ['status' => $booking->payment_status];
        });
    }

    public static function walkinDetail(Booking $booking): array
    {
        $job = Job::objects()->filter(['booking' => $booking])->first();
        $c = CancellationRequest::objects()->filter(['booking' => $booking])->first();
        return [
            'booking' => BookingSerializer::toArray($booking),
            'job' => $job !== null ? JobSerializer::toArray($job) : null,
            'cancellation' => $c !== null ? ['id' => $c->id, 'status' => $c->status, 'reason' => $c->reason, 'refund_status' => $c->refund_status, 'refund_amount' => $c->refund_amount] : null,
        ];
    }

    /** workflows.walkin GET */
    public static function walkinList(?string $bookingId): array
    {
        if ($bookingId !== null && $bookingId !== '') {
            $b = Booking::objects()->filter(['pk' => self::pkValue($bookingId)])->first() ?? throw HttpException::notFound('No Booking matches the given query.');
            return self::walkinDetail($b);
        }
        return array_map([self::class, 'walkinDetail'], Booking::objects()->orderBy('-created_at')->limit(100)->toList());
    }

    /** workflows.walkin POST / PUT: one counter transaction (intake, queue, optional payment). */
    public static function walkin(Request $request, array $data): array
    {
        return DB::atomic(function () use ($request, $data): array {
            if (!empty($data['booking_id'])) {
                $booking = Booking::objects()->filter(['pk' => self::pkValue($data['booking_id'])])->selectForUpdate()->first() ?? throw HttpException::notFound('No Booking matches the given query.');
                if ($booking->status === 'cancelled') {
                    throw new ValidationError('รายการนี้ถูกยกเลิกแล้ว');
                }
                self::walkinUpdate($booking, $data);
            } else {
                [$created] = self::create($request, $data);
                $booking = Booking::objects()->filter(['pk' => $created['booking_id']])->selectForUpdate()->get();
            }

            if (($data['action'] ?? null) === 'update_only' || $request->method === 'PUT') {
                self::walkinSyncJob($booking, $data);
                return self::walkinDetail(Booking::objects()->get(['pk' => $booking->pk]));
            }

            self::checkIn($request, $booking->pk, $data);
            $booking->refreshFromDb();
            if (($data['mark_paid'] ?? null) === true && $booking->payment_status !== 'paid') {
                self::receivePayment($request, $booking->pk, $data);
            }
            return self::walkinDetail(Booking::objects()->get(['pk' => $booking->pk]));
        });
    }

    private static function walkinUpdate(Booking $booking, array $data): void
    {
        $c = $booking->customer;
        if ($c !== null) {
            $changed = false;
            if (!empty($data['customer_name'])) {
                $c->full_name = trim(self::pyStr($data['customer_name']));
                $changed = true;
            }
            if (!empty($data['customer_phone'])) {
                $c->phone_number = trim(self::pyStr($data['customer_phone']));
                $changed = true;
            }
            if (array_key_exists('customer_email', $data)) {
                $c->email = trim(self::pyStr($data['customer_email'])) ?: null;
                $changed = true;
            }
            if ($changed) {
                $c->save();
            }
        }
        $changed = false;
        if (array_key_exists('brand', $data) || array_key_exists('brand_name', $data)) {
            $booking->brand_name = trim(self::pyStr(($data['brand'] ?? null) ?: ($data['brand_name'] ?? null)));
            $changed = true;
        }
        foreach (['model', 'category', 'note'] as $f) {
            if (array_key_exists($f, $data)) {
                $booking->{$f} = trim(self::pyStr($data[$f]));
                $changed = true;
            }
        }
        $packageChanged = false;
        if (!empty($data['service_package'])) {
            $pkg = trim(self::pyStr($data['service_package']));
            if (in_array($pkg, ['cert_15d', 'cert_90d', 'photo_review'], true) && $pkg !== $booking->service_package) {
                $booking->service_package = $pkg;
                $changed = $packageChanged = true;
            }
        }
        if (!empty($data['delivery_method'])) {
            $dm = trim(self::pyStr($data['delivery_method']));
            if (in_array($dm, ['self_pickup', 'shipping'], true) && $dm !== $booking->delivery_method) {
                $booking->delivery_method = $dm;
                $changed = true;
            }
        }
        foreach (self::ADDRESS_FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $val = trim(self::pyStr($data[$f]));
                if ($booking->{$f} !== $val) {
                    $booking->{$f} = $val;
                    $changed = true;
                }
            }
        }
        if ($booking->payment_status !== 'paid') {
            $snap = is_array($booking->price_snapshot) ? $booking->price_snapshot : [];
            $tier = $c?->membership_level !== null ? mb_strtolower($c->membership_level->level_name) : 'general';
            $payload = [
                'service_package' => $booking->service_package, 'category' => $booking->category, 'brand' => $booking->brand_name,
                'delivery_method' => $booking->delivery_method, 'membership_level' => $tier, 'customer_id' => $booking->customer_id,
                'promo_code' => $booking->promo_code_str ?: '',
            ];
            $recalc = false;
            $override = $data['override_price'] ?? null;
            $manual = $data['manual_service_amount'] ?? null;
            if ($override === true || ($manual !== null && trim(self::pyStr($manual)) !== '')) {
                $payload['manual_service_amount'] = $manual;
                $payload['price_reason'] = trim(self::pyStr(($data['price_reason'] ?? null) ?: 'ราคาพิเศษ / โปรโมชั่น'));
                $recalc = true;
            } elseif ($packageChanged || array_key_exists('service_package', $data) || array_key_exists('category', $data) || array_key_exists('brand', $data) || array_key_exists('delivery_method', $data)) {
                if (!empty($snap['price_reason']) && $override !== false) {
                    $payload['manual_service_amount'] = $snap['service_amount'] ?? null;
                    $payload['price_reason'] = $snap['price_reason'];
                }
                $recalc = true;
            } elseif ($override === false && !empty($snap['price_reason'])) {
                $recalc = true;
            }
            if ($recalc) {
                try {
                    $new = Pricing::quote($payload, $c, true);
                    $booking->price_snapshot = $new;
                    $booking->shipping_fee = Decimal::of($new['shipping_fee'] ?? 0);
                    $changed = true;
                } catch (\Throwable $e) {
                    // The old code logged a warning and kept the previous price.
                    \Core\Http\Kernel::log($e);
                }
            }
        }
        if ($changed) {
            $booking->save();
        }
    }

    private static function walkinSyncJob(Booking $booking, array $data): void
    {
        $snap = is_array($booking->price_snapshot) ? $booking->price_snapshot : [];
        $job = Job::objects()->filter(['booking' => $booking])->first();
        if ($job === null) {
            self::newJob($booking, $data, [
                'category' => $data['category'] ?? $booking->category,
                'brand' => ($data['brand'] ?? null) ?: $booking->brand_name,
                'model' => $data['model'] ?? $booking->model,
                'color' => trim(self::pyStr($data['color'] ?? '')),
                'serial_number' => trim(self::pyStr($data['serial_number'] ?? '')),
                'material' => trim(self::pyStr($data['material'] ?? '')),
                'accessories' => trim(self::pyStr($data['accessories'] ?? '')),
                'notes' => trim(self::pyStr($data['note'] ?? $booking->note)),
                'expert_instruction' => trim(self::pyStr($data['expert_instruction'] ?? '')),
                'price_snapshot' => $snap,
                'price' => $snap['total'] ?? 0,
                'vat_amount' => $snap['vat_amount'] ?? 0,
            ]);
            return;
        }
        foreach (['serial_number', 'tag_code', 'color', 'material', 'accessories', 'notes', 'expert_instruction'] as $f) {
            if (array_key_exists($f, $data)) {
                $job->{$f} = trim(self::pyStr($data[$f]));
            }
        }
        if (array_key_exists('brand', $data) || array_key_exists('brand_name', $data)) {
            $job->brand = trim(self::pyStr(($data['brand'] ?? null) ?: ($data['brand_name'] ?? null)));
        }
        foreach (['model', 'category'] as $f) {
            if (array_key_exists($f, $data)) {
                $job->{$f} = trim(self::pyStr($data[$f]));
            }
        }
        if (!empty($data['service_package'])) {
            $job->service_package = trim(self::pyStr($data['service_package']));
        } elseif ($booking->service_package) {
            $job->service_package = $booking->service_package;
        }
        if ($snap !== []) {
            $job->price_snapshot = $snap;
            if (isset($snap['total']) && Decimal::isValid($snap['total'])) {
                $job->price = $snap['total'];
            }
            if (isset($snap['vat_amount']) && Decimal::isValid($snap['vat_amount'])) {
                $job->vat_amount = $snap['vat_amount'];
            }
        }
        $cert = Certificate::objects()->filter(['job' => $job])->first();
        if ($cert !== null && in_array($job->service_package, ['cert_15d', 'cert_90d'], true)) {
            $days = $job->service_package === 'cert_15d' ? 15 : 90;
            $cert->validity_days = $days;
            $cert->expires_at = ($cert->created_at ?? now())->modify("+{$days} days");
            $cert->save(['validity_days', 'expires_at']);
        }
        if ($booking->delivery_method === 'shipping' && $job->shipping_status === 'not_applicable') {
            $job->shipping_status = 'pending_return';
        } elseif ($booking->delivery_method === 'self_pickup' && $job->shipping_status === 'pending_return') {
            $job->shipping_status = 'not_applicable';
        }
        $job->save();
    }

    /** workflows.walkin_qr */
    public static function walkinQr(mixed $bookingId): array
    {
        $b = Booking::objects()->filter(['pk' => self::pkValue($bookingId)])->first() ?? throw HttpException::notFound('No Booking matches the given query.');
        $snap = is_array($b->price_snapshot) ? $b->price_snapshot : [];
        if ($b->status === 'cancelled' || $b->payment_status === 'paid' || $snap === []) {
            throw new ValidationError('รายการนี้ไม่อยู่ในสถานะรับชำระ');
        }
        return ['qr_image' => PromptPay::qrImage((string) $snap['total']), 'amount' => $snap['total']];
    }

    /** workflows.booking_receipt: what a customer may see with their signed link (no personal data). */
    public static function receipt(?string $token): array
    {
        try {
            $signed = Signer::loads($token, 'receipt', 180 * 86400);
        } catch (\Throwable) {
            throw HttpException::forbidden('ลิงก์ไม่ถูกต้องหรือหมดอายุ กรุณาติดต่อเจ้าหน้าที่');
        }
        $b = Booking::objects()->filter(['pk' => (int) ($signed['booking_id'] ?? 0), 'request_key' => (string) ($signed['request_key'] ?? '')])->first()
            ?? throw HttpException::notFound('No Booking matches the given query.');
        $job = Job::objects()->filter(['booking' => $b])->first();
        return [
            'booking_id' => $b->pk, 'status' => $b->status, 'payment_status' => $b->payment_status,
            'service_package' => $b->service_package,
            'result' => $job !== null && $job->status === 'completed' ? $job->result : null,
            'total' => $b->price_snapshot['total'] ?? null,
            'shipping_status' => $job?->shipping_status,
        ];
    }
}
