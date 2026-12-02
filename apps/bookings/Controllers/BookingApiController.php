<?php

declare(strict_types=1);

namespace Apps\bookings\Controllers;

use Apps\accounts\Models\Branch;
use Apps\accounts\Support\Perm;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\bookings\Services\BookingFlow;
use Apps\catalog\Models\Brand;
use Apps\catalog\Models\ServicePackage;
use Apps\catalog\Services\Pricing;
use Apps\certificates\Models\Certificate;
use Apps\customers\Models\Customer;
use Apps\customers\Serializers\CustomerSerializer;
use Apps\jobs\Models\Job;
use Apps\jobs\Services\WorkflowLog;
use Apps\notifications\Services\StaffOutbox;
use Apps\payments\PromptPay;
use Core\Db\DB;
use Core\Db\Q;
use Core\Forms\ValidationError;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\Signer;
use Core\Storage\Base64Image;

/** The old booking / checkout / walk-in API views (same paths, permissions and payloads). */
final class BookingApiController
{
    private static function require(bool $ok, Request $r): void
    {
        if (!$ok) {
            throw PermissionDenied::for($r->user);
        }
    }

    /** GET service-packages (AllowAny) */
    public function packages(Request $r): array
    {
        return array_map(fn ($p) => ['code' => $p->code, 'name' => $p->name, 'validity_days' => $p->validity_days],
            ServicePackage::objects()->filter(['enabled' => true])->toList());
    }

    /** POST checkout/quote (AllowAny) */
    public function quote(Request $r): array
    {
        $data = $r->data();
        $customer = BookingFlow::customerFor($r, $data);
        $snap = Pricing::quote($data, $customer, Perm::isFrontDesk($r->user));
        return $snap + ['quote_token' => Pricing::signedQuote($snap, $customer)];
    }

    /** POST payments/promptpay/generate (AllowAny): QR for a signed quote. */
    public function promptpay(Request $r): array
    {
        try {
            $token = $r->data()['quote_token'] ?? null;
            $value = Signer::loads(is_string($token) ? $token : null, 'checkout', 1800);
            $total = $value['quote']['total'];
        } catch (\Throwable) {
            throw new ValidationError('กรุณาคำนวณยอดใหม่ก่อนสร้าง QR');
        }
        return [
            'qr_image' => PromptPay::qrImage((string) $total),
            'amount' => $total,
            'bank_name' => 'ธนาคารกสิกรไทย (KBANK)',
            'account_name' => 'บจก.เซอร์ติฟิเคชั่น แอนด์ อินสเปคชั่น(ไทยแลนด์)',
            'account_no' => '238-344-8460',
            'promptpay_no' => '0105569150179',
        ];
    }

    /** GET payments/bank-transfer (AllowAny) */
    public function bankTransfer(Request $r): array
    {
        return PromptPay::bankDetails();
    }

    /** GET bookings (staff list) / POST bookings (create; customers or front desk). */
    public function bookings(Request $r): Response
    {
        if ($r->method === 'GET') {
            self::require(Perm::isStaff($r->user), $r);
            return new JsonResponse(array_map([BookingSerializer::class, 'toArray'], Booking::objects()->orderBy('-created_at')->toList()));
        }
        if (Perm::isStaff($r->user) && !Perm::isFrontDesk($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        [$data, $status] = BookingFlow::create($r, $r->data());
        return new JsonResponse($data, $status);
    }

    /** GET bookings/today?date=YYYY-MM-DD (staff): bookings for that day or created that day (Lab Cam list). */
    public function today(Request $r): array
    {
        self::require(Perm::isStaff($r->user), $r);
        $param = trim((string) ($r->query['date'] ?? ''));
        $day = null;
        if ($param !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $param)) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $param, local_tz());
            $day = $d !== false && $d->format('Y-m-d') === $param ? $param : null;
        }
        // date.today() of the server (Bangkok time here).
        $day ??= (new \DateTimeImmutable('now', local_tz()))->format('Y-m-d');
        $rows = Booking::objects()->filter(Q::any(['booking_date' => $day], ['created_at__date' => $day]))->orderBy('booking_time', '-id')->toList();
        return array_map([BookingSerializer::class, 'toArray'], $rows);
    }

    /** GET bookings/<pk> (staff): "BK-0012" or 12. */
    public function detail(Request $r, string $pk): array
    {
        self::require(Perm::isStaff($r->user), $r);
        $id = $pk;
        if (str_starts_with(strtoupper($pk), 'BK-')) {
            $parts = explode('-', $pk);
            $id = (string) end($parts);
        }
        $booking = preg_match('/^\s*[+-]?\d+\s*$/', $id) ? Booking::objects()->filter(['pk' => (int) $id])->first() : null;
        return BookingSerializer::toArray($booking ?? throw HttpException::notFound('No Booking matches the given query.'));
    }

    /** GET public/qrcode?text=... or ?amount=... (AllowAny): QR code PNG (text, or a PromptPay payload). */
    public function qrcode(Request $r): Response
    {
        $payload = (string) ($r->query['text'] ?? '');
        if ($payload === '') {
            $amount = Pricing::money(is_numeric($r->query['amount'] ?? null) ? (string) $r->query['amount'] : '0');
            PromptPay::qrImage($amount); // checks the receiver account is set up
            $payload = PromptPay::payload((string) settings('PROMPTPAY_RECEIVER_ID'), $amount);
        }
        // qrcode.QRCode(error_correction=M, box_size=10, border=4)
        return new Response(\Core\Support\QrCode::png($payload, 10, 4), 200, ['Content-Type' => 'image/png']);
    }

    /** POST bookings/<pk>/check-in (front desk) */
    public function checkIn(Request $r, int $pk): Response
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        [$data, $status] = BookingFlow::checkIn($r, $pk, $r->data());
        return new JsonResponse($data, $status);
    }

    /** GET/POST bookings/<pk>/payment-review (administrator) */
    public function paymentReview(Request $r, int $pk): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        return BookingFlow::paymentReview($r, $pk, $r->data());
    }

    /** POST bookings/<pk>/counter-payment (front desk) */
    public function counterPayment(Request $r, int $pk): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        return BookingFlow::receivePayment($r, $pk, $r->data());
    }

    /** GET/POST/PUT walk-in (front desk) */
    public function walkin(Request $r): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        if ($r->method === 'GET') {
            $id = $r->query['booking_id'] ?? null;
            return BookingFlow::walkinList(is_scalar($id) ? (string) $id : null);
        }
        return BookingFlow::walkin($r, $r->data());
    }

    /** POST walk-in/qr (front desk) */
    public function walkinQr(Request $r): array
    {
        self::require(Perm::isFrontDesk($r->user), $r);
        return BookingFlow::walkinQr($r->data()['booking_id'] ?? null);
    }

    /** GET booking-receipt?token= (AllowAny) */
    public function receipt(Request $r): array
    {
        $token = $r->query['token'] ?? null;
        return BookingFlow::receipt(is_string($token) ? $token : null);
    }

    /** GET branches (AllowAny) */
    public function branches(Request $r): array
    {
        $out = [];
        foreach (Branch::objects()->filter(['is_active' => true])->orderBy('id') as $b) {
            $nameEn = match ($b->id) { 1 => 'Siam Square One', 2 => 'Central Chidlom', default => $b->name };
            $out[] = [
                'id' => $b->id, 'name' => $b->name, 'nameEn' => "BKK - {$nameEn}",
                'details' => 'เปิดบริการทุกวัน 11:30 - 20:30 น.', 'detailsEn' => 'Open daily 11:30 AM - 8:30 PM',
                'open_hours' => '11:30 - 20:30 น.', 'phone_number' => '0640678666',
                'branch_id' => $b->id, 'branch_name' => $b->name, 'address' => 'เปิดบริการทุกวัน 11:30 - 20:30 น.',
            ];
        }
        return $out;
    }

    /** GET brands (AllowAny) */
    /** GET brands (AllowAny) · POST brands (staff, see CatalogApiController::addBrand) */
    public function brands(Request $r): array|Response
    {
        if ($r->method === 'POST') {
            return (new \Apps\catalog\Controllers\CatalogApiController())->addBrand($r);
        }
        return array_map(fn ($b) => ['brand_id' => $b->id, 'brand_name' => $b->brand_name, 'created_at' => $b->created_at],
            Brand::objects()->orderBy('brand_name')->toList());
    }

    /**
     * GET customers/search (staff). Reads ?phone= exactly, else ?q= (or ?query=, which the
     * old booking page sent but the old view ignored, so it listed every customer).
     */
    public function customerSearch(Request $r): array
    {
        self::require(Perm::isStaff($r->user), $r);
        $phone = (string) ($r->query['phone'] ?? '');
        $q = (string) ($r->query['q'] ?? ($r->query['query'] ?? ''));
        $qs = Customer::objects()->all();
        if ($phone !== '') {
            $qs = $qs->filter(['phone_number' => $phone]);
        } elseif ($q !== '') {
            $qs = $qs->filter(Q::any(['full_name__icontains' => $q], ['phone_number__contains' => $q]));
        }
        return array_map([CustomerSerializer::class, 'toArray'], $qs->orderBy('id')->toList());
    }

    /** GET/POST/DELETE bookings/<pk>/photos (staff): staff camera photos. */
    public function photos(Request $r, string $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        return DB::atomic(function () use ($r, $pk): Response {
            $booking = Booking::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No Booking matches the given query.');
            if ($r->method === 'GET') {
                $out = [];
                foreach (['customer', 'staff'] as $kind) {
                    $out[$kind] = array_map(fn ($p) => $r->absoluteUrl('/media/' . ltrim($p->photo, '/')),
                        BookingPhoto::objects()->filter(['booking' => $booking, 'photo_type' => $kind])->orderBy('id')->toList());
                }
                return new JsonResponse($out);
            }
            if ($r->method === 'DELETE') {
                $photoId = ($r->data()['photo_id'] ?? null) ?: ($r->query['photo_id'] ?? null);
                if (!$photoId) {
                    throw new ValidationError('กรุณาระบุรหัสรูปภาพที่ต้องการลบ');
                }
                return self::deletePhoto($r, $booking, $photoId);
            }
            $photos = $r->data()['photos'] ?? [];
            $existing = BookingPhoto::objects()->filter(['booking' => $booking, 'photo_type' => 'staff'])->count();
            if (!is_array($photos) || !array_is_list($photos) || $photos === [] || count($photos) + $existing > 30) {
                throw new ValidationError('แนบภาพเจ้าหน้าที่ได้สูงสุด 30 ภาพต่อรายการ');
            }
            if (array_sum(array_map(fn ($p) => is_string($p) ? strlen($p) : 0, $photos)) > 40 * 1024 * 1024) {
                throw new ValidationError('ภาพรวมเกิน 30 MB กรุณาแบ่งอัปโหลดเป็นชุดเล็ก');
            }
            $dir = BookingPhoto::meta()->field('photo')->uploadDirectory();
            $checked = array_map([Base64Image::class, 'check'], $photos);
            foreach ($checked as $p) {
                Base64Image::decode($p);
            }
            $ids = [];
            foreach ($checked as $p) {
                $ids[] = BookingPhoto::create(['booking' => $booking, 'photo' => Base64Image::store($p, $dir), 'photo_type' => 'staff'])->pk;
            }
            $job = Job::objects()->filter(['booking' => $booking])->first();
            StaffOutbox::queue("photos:{$ids[0]}:" . end($ids), 'staff_photos_added', ['booking_id' => $booking->pk, 'job_id' => $job?->pk, 'photo_ids' => $ids], ['wechat']);
            WorkflowLog::record($r->user, 'photos_added', $booking, null, ['count' => count($ids)]);
            return new JsonResponse(['added' => count($ids)], 201);
        });
    }

    /** DELETE bookings/<pk>/photos/<photo_id> (staff) */
    public function deletePhotoRoute(Request $r, string $pk, int $photoId): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        return DB::atomic(function () use ($r, $pk, $photoId): Response {
            $booking = Booking::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->first()
                ?? throw HttpException::notFound('No Booking matches the given query.');
            return self::deletePhoto($r, $booking, $photoId);
        });
    }

    private static function deletePhoto(Request $r, Booking $booking, mixed $photoId): Response
    {
        $photo = is_numeric($photoId) ? BookingPhoto::objects()->filter(['pk' => (int) $photoId, 'booking' => $booking])->first() : null;
        if ($photo === null) {
            throw HttpException::notFound('No BookingPhoto matches the given query.');
        }
        $job = Job::objects()->filter(['booking' => $booking])->first();
        $cert = $job !== null ? Certificate::objects()->filter(['job' => $job])->first() : null;
        if ($cert !== null && in_array($photo->id, $cert->selected_photos ?? [], false)) {
            $cert->selected_photos = array_values(array_filter($cert->selected_photos, fn ($id) => $id != $photo->id));
            $cert->save();
        }
        $photo->delete();
        WorkflowLog::record($r->user, 'photo_deleted', $booking, null, ['photo_id' => $photoId]);
        return new JsonResponse(['status' => 'success', 'message' => 'ลบรูปภาพเรียบร้อย']);
    }
}
