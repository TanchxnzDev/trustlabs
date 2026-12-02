<?php

declare(strict_types=1);

namespace Apps\catalog\Controllers;

use Apps\accounts\Support\Perm;
use Apps\catalog\Models\Brand;
use Apps\catalog\Models\BrandPricing;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServiceType;
use Apps\catalog\Services\Pricing;
use Apps\jobs\Services\JobFlow;
use Core\Db\IntegrityError;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;
use Core\Support\Decimal;

/**
 * Master data of the old views.py: service types, brands, brand pricing, membership pricing,
 * booking slots, promo codes and the WeChat alert stub (same paths and permissions).
 */
final class CatalogApiController
{
    private static function require(bool $ok, Request $r): void
    {
        if (!$ok) {
            throw PermissionDenied::for($r->user);
        }
    }

    private static function bad(string $msg): JsonResponse
    {
        return new JsonResponse(['error' => $msg], 400);
    }

    // ------------------------------------------------------------------ service types

    public static function serviceArray(ServiceType $s): array
    {
        return ['id' => $s->id, 'service_name' => $s->service_name, 'service_name_th' => $s->service_name_th, 'description' => $s->description, 'price_note' => $s->price_note];
    }

    /** GET / POST services (administrator) */
    public function services(Request $r): Response
    {
        self::require(Perm::isAdministrator($r->user), $r);
        if ($r->method === 'GET') {
            return new JsonResponse(array_map([self::class, 'serviceArray'], ServiceType::objects()->orderBy('id')->toList()));
        }
        $s = new ServiceType();
        $err = $this->fillService($s, $r->data(), true);
        if ($err !== null) {
            return self::bad($err);
        }
        return new JsonResponse(self::serviceArray($s), 201);
    }

    /** GET / PUT / DELETE services/<pk> (administrator) */
    public function service(Request $r, int $pk): Response
    {
        self::require(Perm::isAdministrator($r->user), $r);
        $s = ServiceType::objects()->filter(['pk' => $pk])->first() ?? throw HttpException::notFound('No ServiceType matches the given query.');
        if ($r->method === 'DELETE') {
            try {
                $s->delete();
            } catch (IntegrityError) {
                return self::bad('ไม่สามารถลบบริการที่มีการจองใช้งานอยู่ได้');
            }
            return new JsonResponse(['status' => 'success']);
        }
        if ($r->method === 'PUT') {
            $err = $this->fillService($s, $r->data(), false);
            if ($err !== null) {
                return self::bad($err);
            }
        }
        return new JsonResponse(self::serviceArray($s));
    }

    private function fillService(ServiceType $s, array $d, bool $create): ?string
    {
        foreach (['service_name', 'service_name_th', 'description', 'price_note'] as $f) {
            if (array_key_exists($f, $d)) {
                $s->{$f} = $d[$f] === null ? null : JobFlow::pyStr($d[$f]);
            }
        }
        if (trim((string) $s->service_name) === '' || ($create && ($s->description === null || $s->price_note === null))) {
            return 'กรุณาระบุชื่อบริการ รายละเอียด และหมายเหตุราคา';
        }
        if (mb_strlen((string) $s->service_name) > 100 || ServiceType::objects()->filter(['service_name' => $s->service_name])->exclude(['pk' => $s->pk ?? 0])->exists()) {
            return 'ชื่อบริการนี้มีอยู่แล้ว หรือยาวเกิน 100 ตัวอักษร';
        }
        $s->description ??= '';
        $s->price_note ??= '';
        $s->save();
        return null;
    }

    // ------------------------------------------------------------------ brands

    /** POST brands (staff): add a brand. GET is BookingApiController::brands. */
    public function addBrand(Request $r): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        $name = trim(JobFlow::pyStr($r->data()['brand_name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            return self::bad('กรุณาระบุชื่อแบรนด์ (ไม่เกิน 100 ตัวอักษร)');
        }
        if (Brand::objects()->filter(['brand_name' => $name])->exists()) {
            return self::bad('แบรนด์นี้มีอยู่แล้ว');
        }
        $b = Brand::create(['brand_name' => $name]);
        return new JsonResponse(['brand_id' => $b->id, 'brand_name' => $b->brand_name, 'created_at' => $b->created_at], 201);
    }

    /** DELETE brands/<pk> (staff) */
    public function deleteBrand(Request $r, int $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        $b = Brand::objects()->filter(['pk' => $pk])->first() ?? throw HttpException::notFound('No Brand matches the given query.');
        $b->delete();
        return new JsonResponse(['status' => 'success']);
    }

    /** GET brands/pricing?category=&brand= (AllowAny): the brand price row, or the old placeholder prices. */
    public function brandPricing(Request $r): array
    {
        $category = is_string($r->query['category'] ?? null) ? $r->query['category'] : '';
        $brand = is_string($r->query['brand'] ?? null) ? $r->query['brand'] : '';
        $map = ['B' => 'Bag', 'BAG' => 'Bag', 'W' => 'Watch', 'WATCH' => 'Watch', 'C' => 'Clothes', 'CLOTHES' => 'Clothes', 'S' => 'Shoes', 'SHOES' => 'Shoes', 'A' => 'Accessories', 'ACCESSORIES' => 'Accessories'];
        $category = $map[strtoupper($category)] ?? $category;
        $p = BrandPricing::objects()->filter(['category__iexact' => $category, 'brand__iexact' => $brand])->orderBy('id')->first();
        if ($p === null) {
            return ['price_general' => 1200, 'price_silver' => 1200, 'price_gold' => 1020, 'price_platinum' => 1140, 'price_partner' => 850, 'is_fallback' => true];
        }
        $base = (string) $p->base_price;
        return [
            'id' => $p->id, 'category' => $p->category, 'brand' => $p->brand,
            'price_general' => (int) $base, 'price_silver' => (int) $base,
            'price_gold' => (float) Decimal::round(bcmul($base, '0.85', 10), 2),
            'price_platinum' => (float) Decimal::round(bcmul($base, '0.95', 10), 2),
            'price_partner' => (int) (string) $p->partner_price,
        ];
    }

    /** GET membership-pricing (AllowAny) */
    public function membershipPricing(Request $r): array
    {
        return array_map(fn (MembershipLevel $m) => [
            'id' => $m->id, 'tier_key' => $m->level_name,
            'discount_percent' => $m->discount_pct === null ? null : Pricing::money($m->discount_pct),
            'cert_price' => Pricing::money($m->certificate_price),
        ], MembershipLevel::objects()->orderBy('certificate_price')->toList());
    }

    /** GET public/booking-availability (AllowAny): the fixed time slots of the old view. */
    public function availability(Request $r): array
    {
        return array_map(fn ($s) => ['slot' => $s, 'available' => true, 'capacity' => 3],
            ['11:30 - 13:00', '13:00 - 14:30', '14:30 - 16:00', '16:00 - 17:30', '17:30 - 19:00']);
    }

    // ------------------------------------------------------------------ promo codes

    public static function promoArray(PromoCode $p): array
    {
        return [
            'id' => $p->id, 'code' => $p->code, 'description' => $p->description, 'discount_type' => $p->discount_type,
            'discount_value' => Pricing::money($p->discount_value), 'min_spend' => Pricing::money($p->min_spend),
            'max_discount' => $p->max_discount === null ? null : Pricing::money($p->max_discount),
            'valid_from' => $p->valid_from, 'valid_to' => $p->valid_to, 'usage_limit' => $p->usage_limit,
            'used_count' => $p->used_count, 'is_active' => $p->is_active, 'created_at' => $p->created_at, 'updated_at' => $p->updated_at,
        ];
    }

    /** POST promo-codes/validate (AllowAny): check a code, and price a quote with it when quote fields are sent. */
    public function validatePromo(Request $r): Response
    {
        $d = $r->data();
        $code = strtoupper(trim(JobFlow::pyStr(($d['code'] ?? null) ?: (($d['promo_code'] ?? null) ?: ''))));
        if ($code === '') {
            return new JsonResponse(['valid' => false, 'message' => 'กรุณาระบุโค้ดส่วนลด'], 400);
        }
        $p = PromoCode::objects()->filter(['code__iexact' => $code, 'is_active' => true])->first();
        if ($p === null) {
            return new JsonResponse(['valid' => false, 'message' => 'ไม่พบโค้ดส่วนลดนี้ หรือโค้ดถูกยกเลิกแล้ว'], 404);
        }
        $now = now();
        if ($p->valid_from !== null && $now < $p->valid_from) {
            return new JsonResponse(['valid' => false, 'message' => 'โค้ดส่วนลดนี้ยังไม่ถึงช่วงเวลาใช้งาน'], 400);
        }
        if ($p->valid_to !== null && $now > $p->valid_to) {
            return new JsonResponse(['valid' => false, 'message' => 'โค้ดส่วนลดนี้หมดอายุแล้ว'], 400);
        }
        if ($p->usage_limit !== null && $p->used_count >= $p->usage_limit) {
            return new JsonResponse(['valid' => false, 'message' => 'โค้ดส่วนลดนี้ถูกใช้งานครบตามจำนวนสิทธิ์แล้ว'], 400);
        }
        if (!empty($d['service_package']) || !empty($d['serviceId'])) {
            try {
                $quote = Pricing::quote(['promo_code' => $p->code] + $d);
            } catch (\Throwable $e) {
                return new JsonResponse(['valid' => false, 'message' => $e->getMessage()], 400);
            }
            return new JsonResponse(['valid' => true, 'promo' => self::promoArray($p), 'quote' => $quote, 'message' => 'ใช้โค้ดส่วนลดสำเร็จ']);
        }
        return new JsonResponse(['valid' => true, 'promo' => self::promoArray($p), 'message' => 'โค้ดส่วนลดสามารถใช้งานได้']);
    }

    /** GET promo-codes (staff) / POST (administrator) */
    public function promos(Request $r): Response
    {
        if ($r->method === 'GET') {
            self::require(Perm::isStaff($r->user), $r);
            return new JsonResponse(array_map([self::class, 'promoArray'], PromoCode::objects()->orderBy('-created_at')->toList()));
        }
        self::require(Perm::isAdministrator($r->user), $r);
        $p = new PromoCode();
        $err = $this->fillPromo($p, $r->data(), true);
        return $err !== null ? self::bad($err) : new JsonResponse(self::promoArray($p), 201);
    }

    /** GET / PUT / DELETE promo-codes/<pk> (administrator). A used code is only deactivated. */
    public function promo(Request $r, int $pk): Response
    {
        self::require(Perm::isAdministrator($r->user), $r);
        $p = PromoCode::objects()->filter(['pk' => $pk])->first() ?? throw HttpException::notFound('No PromoCode matches the given query.');
        if ($r->method === 'DELETE') {
            if ($p->used_count > 0) {
                $p->is_active = false;
                $p->save(['is_active']);
                return new JsonResponse(['status' => 'deactivated', 'message' => 'ยกเลิกการใช้งานโค้ดส่วนลดแล้ว']);
            }
            $p->delete();
            return new JsonResponse(['status' => 'deleted', 'message' => 'ลบโค้ดส่วนลดเรียบร้อยแล้ว']);
        }
        if ($r->method === 'PUT') {
            $err = $this->fillPromo($p, $r->data(), false);
            if ($err !== null) {
                return self::bad($err);
            }
        }
        return new JsonResponse(self::promoArray($p));
    }

    /** PromoCodeSerializer validation (code upper-cased and unique, decimals, dates, choices). */
    private function fillPromo(PromoCode $p, array $d, bool $create): ?string
    {
        $num = static function (mixed $v, bool $nullable) {
            if ($v === null || $v === '') {
                return $nullable ? null : false;
            }
            try {
                return Pricing::money($v);
            } catch (\Throwable) {
                return false;
            }
        };
        $date = static function (mixed $v) {
            if ($v === null || $v === '') {
                return null;
            }
            try {
                return (new \DateTimeImmutable((string) $v, local_tz()))->setTimezone(new \DateTimeZone('UTC'));
            } catch (\Throwable) {
                return false;
            }
        };
        if ($create || array_key_exists('code', $d)) {
            $code = strtoupper(trim(JobFlow::pyStr($d['code'] ?? '')));
            if ($code === '' || mb_strlen($code) > 50) {
                return 'กรุณาระบุรหัสโค้ดส่วนลด (ไม่เกิน 50 ตัวอักษร)';
            }
            if (PromoCode::objects()->filter(['code__iexact' => $code])->exclude(['pk' => $p->pk ?? 0])->exists()) {
                return 'รหัสโค้ดส่วนลดนี้มีอยู่แล้ว';
            }
            $p->code = $code;
        }
        if (array_key_exists('description', $d)) {
            $p->description = mb_substr(JobFlow::pyStr($d['description'] ?? ''), 0, 255);
        }
        if (array_key_exists('discount_type', $d)) {
            if (!in_array($d['discount_type'], ['fixed', 'percentage'], true)) {
                return 'ประเภทส่วนลดไม่ถูกต้อง';
            }
            $p->discount_type = $d['discount_type'];
        }
        foreach (['discount_value' => false, 'min_spend' => false, 'max_discount' => true] as $f => $nullable) {
            if (array_key_exists($f, $d)) {
                $v = $num($d[$f], $nullable);
                if ($v === false) {
                    return 'จำนวนเงินของส่วนลดไม่ถูกต้อง';
                }
                $p->{$f} = $v;
            }
        }
        if ($create && ($p->discount_value === null)) {
            return 'กรุณาระบุมูลค่าส่วนลด';
        }
        foreach (['valid_from', 'valid_to'] as $f) {
            if (array_key_exists($f, $d)) {
                $v = $date($d[$f]);
                if ($v === false) {
                    return 'วันที่ของโค้ดส่วนลดไม่ถูกต้อง';
                }
                $p->{$f} = $v;
            }
        }
        if (array_key_exists('usage_limit', $d)) {
            $v = $d['usage_limit'];
            if ($v !== null && $v !== '' && filter_var($v, FILTER_VALIDATE_INT) === false) {
                return 'จำนวนสิทธิ์ต้องเป็นตัวเลข';
            }
            $p->usage_limit = $v === null || $v === '' ? null : (int) $v;
        }
        if (array_key_exists('is_active', $d)) {
            if (!is_bool($d['is_active'])) {
                return 'สถานะเปิดใช้งานไม่ถูกต้อง';
            }
            $p->is_active = $d['is_active'];
        }
        $p->save();
        return null;
    }

    // ------------------------------------------------------------------ WeChat (stub)

    /** POST notifications/wechat/trigger (staff): WeChat Work is not connected, as in the old system without keys. */
    public function wechat(Request $r): array
    {
        self::require(Perm::isStaff($r->user), $r);
        return ['status' => 'mock', 'message' => 'WECHAT_WORK_WEBHOOK_URL is missing. Configured mock response.'];
    }
}
