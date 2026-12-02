<?php

declare(strict_types=1);

namespace Apps\catalog\Services;

use Apps\catalog\Models\BrandPricing;
use Apps\catalog\Models\CheckoutPolicy;
use Apps\catalog\Models\PackagePrice;
use Apps\catalog\Models\PromoCode;
use Apps\catalog\Models\ServicePackage;
use Apps\customers\Models\Customer;
use Core\Forms\ValidationError;
use Core\Security\BadSignature;
use Core\Security\Signer;
use Core\Support\Decimal;

/**
 * Port of api/commerce.py (quote, signed_quote, verify_quote, money). Same rules, same messages,
 * same snapshot keys, so stored price_snapshot rows stay compatible.
 */
final class Pricing
{
    public const MEMBER_PRICE_FACTORS = [
        'general' => '1', 'silver' => '1',
        'gold' => '0.95', '5pct' => '0.95',
        'platinum' => '0.85', '15pct' => '0.85',
    ];

    private const CERT_PRICE_DEFAULT = [
        'general' => '2000.00', 'silver' => '2000.00',
        'gold' => '1200.00', 'platinum' => '1500.00', 'partner' => '1000.00',
    ];

    private const ALIAS_MAP = [
        'louis vuitton' => ['lv', 'louis vuitton'],
        'lv' => ['louis vuitton', 'lv'],
        'saint laurent' => ['ysl', 'saint laurent'],
        'ysl' => ['saint laurent', 'ysl'],
        'bottega veneta' => ['bottega', 'bottega veneta'],
        'bottega' => ['bottega veneta', 'bottega'],
        'miu miu' => ['miumiu', 'miu miu'],
        'miumiu' => ['miu miu', 'miumiu'],
        'celine' => ['celne', 'celine'],
        'celne' => ['celine', 'celne'],
        'max mara' => ['maxmara', 'max mara'],
        'maxmara' => ['max mara', 'maxmara'],
        'tiffany & co.' => ['tiffany', 'tiffany & co.'],
        'tiffany' => ['tiffany & co.', 'tiffany'],
    ];

    /** commerce.money(): 2 decimals, ROUND_HALF_UP, finite and within ±99,999,999.99. */
    public static function money(mixed $value): string
    {
        if (is_bool($value) || is_array($value) || !Decimal::isValid($value)) {
            throw new ValidationError('จำนวนเงินไม่ถูกต้อง');
        }
        $n = Decimal::of($value);
        if (Decimal::cmp(ltrim($n, '-'), '99999999.99') > 0) {
            throw new ValidationError('จำนวนเงินไม่ถูกต้อง');
        }
        return Decimal::round($n, 2);
    }

    private static function hasValue(array $data, string $key): bool
    {
        return array_key_exists($key, $data) && $data[$key] !== null && trim((string) (is_scalar($data[$key]) ? $data[$key] : '')) !== '';
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }

    /** Python str.title() for one word ("bag" -> "Bag", "ACCESSORIES" -> "Accessories"). */
    private static function title(string $s): string
    {
        return mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    }

    public static function policy(): CheckoutPolicy
    {
        $policy = CheckoutPolicy::objects()->filter(['pk' => 1])->first();
        if ($policy === null) {
            $policy = CheckoutPolicy::create(['id' => 1, 'approved' => true, 'prices_include_vat' => true, 'shipping_fee' => '100.00', 'shipping_taxable' => false]);
        } elseif (!$policy->approved) {
            // The old quote() approved the policy on first use; kept as is.
            $policy->approved = true;
            $policy->save(['approved']);
        }
        return $policy;
    }

    /**
     * commerce.quote(data, customer, allow_missing_price).
     * @return array<string, mixed> the price snapshot
     */
    public static function quote(array $data, ?Customer $customer = null, bool $allowMissingPrice = false, ?\DateTimeImmutable $now = null): array
    {
        $now ??= now();
        $policy = self::policy();
        $code = self::str($data['service_package'] ?? '') !== '' ? $data['service_package'] : ($data['serviceId'] ?? null);
        $package = $code !== null && $code !== '' ? ServicePackage::objects()->filter(['code' => (string) $code, 'enabled' => true])->first() : null;
        if ($package === null) {
            throw new ValidationError('กรุณาเลือกแพ็กเกจใหม่: 15 วัน, 90 วัน หรือ Photo Review');
        }
        $code = (string) $code;
        $category = self::title(self::str($data['category'] ?? ''));
        if (!in_array($category, ['Bag', 'Watch', 'Clothes', 'Shoes', 'Accessories'], true)) {
            throw new ValidationError('ประเภทสินค้าไม่ถูกต้อง');
        }
        $brand = trim(self::str($data['brand'] ?? ''));
        if ($brand === '') {
            throw new ValidationError('กรุณาระบุแบรนด์');
        }
        $reqTier = null;
        foreach (['membership_level', 'membership_tier', 'membership_level_name'] as $k) {
            if (!empty($data[$k])) {
                $reqTier = $data[$k];
                break;
            }
        }
        if ($reqTier !== null) {
            $tier = mb_strtolower(trim(self::str($reqTier)));
        } elseif ($customer !== null && $customer->membership_level !== null) {
            $tier = mb_strtolower($customer->membership_level->level_name);
        } else {
            $tier = 'general';
        }

        $discountPercent = '0';
        $beforeDiscount = null;
        $certPrice = self::CERT_PRICE_DEFAULT[$tier] ?? '2000.00';
        $factor = null;
        $manual = $allowMissingPrice && self::hasValue($data, 'manual_service_amount');

        if ($package->code === 'photo_review') {
            $amount = '500.00';
        } else {
            $factor = self::MEMBER_PRICE_FACTORS[$tier] ?? null;
            $pricingTier = $factor !== null ? 'general' : $tier;
            $rate = self::packageRate($package, $category, $brand, $pricingTier);
            if ($rate === null) {
                foreach (self::ALIAS_MAP[mb_strtolower($brand)] ?? [$brand] as $b) {
                    if ($rate = self::packageRate($package, $category, $b, $pricingTier)) {
                        break;
                    }
                }
            }
            if ($tier === 'corporate' && $rate === null) {
                throw new ValidationError('ยังไม่ได้กำหนดราคา Corporate สำหรับบริการและสินค้านี้ กรุณาตั้งราคา Corporate แยกใน Services & Pricing');
            }
            $possible = [$brand, ...(self::ALIAS_MAP[mb_strtolower($brand)] ?? [])];
            if ($rate === null && $pricingTier !== 'general') {
                foreach ($possible as $b) {
                    if ($rate = PackagePrice::objects()->filter(['package' => $package, 'category__iexact' => $category, 'brand__iexact' => $b, 'member_tier' => 'general'])->first()) {
                        break;
                    }
                }
            }
            $foundBp = null;
            if ($rate === null) {
                $bp = null;
                foreach ($possible as $b) {
                    if ($bp = BrandPricing::objects()->filter(['category__iexact' => $category, 'brand__iexact' => $b])->first()) {
                        break;
                    }
                }
                if ($bp === null) {
                    foreach ($possible as $b) {
                        if ($bp = BrandPricing::objects()->filter(['brand__iexact' => $b])->first()) {
                            break;
                        }
                    }
                }
                if ($bp !== null) {
                    $foundBp = Decimal::of($tier === 'partner' ? $bp->partner_price : $bp->base_price);
                }
            }

            if ($manual) {
                if (trim(self::str($data['price_reason'] ?? '')) === '') {
                    throw new ValidationError('กรุณาระบุเหตุผล / อ้างอิงราคาพิเศษหรือโปรโมชั่น');
                }
                $amount = self::money($data['manual_service_amount']);
                $beforeDiscount = $amount;
                $discountPercent = '0';
            } elseif ($rate !== null) {
                $beforeDiscount = $rate->amount;
                if ($factor !== null) {
                    $discountPercent = bcmul(bcsub('1', $factor, 10), '100', 10);
                }
                $amount = $factor !== null ? self::money(bcmul($rate->amount, $factor, 10)) : $rate->amount;
            } else {
                $base = $foundBp ?? ($category === 'Watch' ? '1500.00' : '1000.00');
                if ($foundBp === null && $tier === 'partner') {
                    $base = self::money(bcmul($base, '0.75', 10));
                }
                $inspection = $factor !== null ? self::money(bcmul($base, $factor, 10)) : $base;
                if ($package->code === 'cert_90d') {
                    $beforeDiscount = bcadd($base, $certPrice, 10);
                    $amount = bcadd($inspection, $certPrice, 10);
                } else {
                    $beforeDiscount = $base;
                    $amount = $inspection;
                }
                if ($factor !== null) {
                    $discountPercent = bcmul(bcsub('1', $factor, 10), '100', 10);
                }
            }
        }
        $beforeDiscount ??= $amount;

        // Promo code
        $promo = null;
        $promoInput = '';
        foreach (['promo_code', 'promo_code_str', 'promo'] as $k) {
            if (!empty($data[$k])) {
                $promoInput = mb_strtoupper(trim(self::str($data[$k])));
                break;
            }
        }
        $promoDiscount = '0.00';
        if ($promoInput !== '') {
            $promo = PromoCode::objects()->filter(['code__iexact' => $promoInput, 'is_active' => true])->first();
            if ($promo === null) {
                throw new ValidationError('โค้ดส่วนลดไม่ถูกต้องหรือถูกยกเลิกแล้ว');
            }
            if ($promo->valid_from !== null && $now < $promo->valid_from) {
                throw new ValidationError('โค้ดส่วนลดนี้ยังไม่ถึงช่วงเวลาใช้งาน');
            }
            if ($promo->valid_to !== null && $now > $promo->valid_to) {
                throw new ValidationError('โค้ดส่วนลดนี้หมดอายุแล้ว');
            }
            if ($promo->usage_limit !== null && $promo->used_count >= $promo->usage_limit) {
                throw new ValidationError('โค้ดส่วนลดนี้ถูกใช้งานครบตามจำนวนสิทธิ์แล้ว');
            }
            if (!Decimal::isZero($promo->min_spend) && Decimal::cmp($amount, $promo->min_spend) < 0) {
                throw new ValidationError('โค้ดส่วนลดนี้ใช้ได้เมื่อมียอดขั้นต่ำ ' . Decimal::format($promo->min_spend) . ' บาท');
            }
            $promoDiscount = $promo->calculateDiscount(Decimal::of($amount));
            $amount = Decimal::cmp(bcsub($amount, $promoDiscount, 10), '0') > 0 ? bcsub($amount, $promoDiscount, 10) : '0.00';
        }

        $delivery = $data['delivery_method'] ?? 'self_pickup';
        if (!in_array($delivery, ['self_pickup', 'shipping'], true)) {
            throw new ValidationError('วิธีรับคืนไม่ถูกต้อง');
        }
        if ($package->code === 'photo_review') {
            $delivery = 'self_pickup';
        }
        $shipping = $delivery === 'shipping' ? $policy->shipping_fee : '0';
        if (Decimal::cmp($amount, '0') < 0 || Decimal::cmp($shipping, '0') < 0) {
            throw new ValidationError('ราคาและค่าจัดส่งต้องไม่ติดลบ');
        }
        $taxable = bcadd($amount, $policy->shipping_taxable ? $shipping : '0', 10);
        $vat = $policy->prices_include_vat
            ? self::money(bcdiv(bcmul($taxable, '7', 10), '107', 10))
            : self::money(bcmul($taxable, '0.07', 10));
        $total = self::money(bcadd(bcadd($amount, $shipping, 10), $policy->prices_include_vat ? '0' : $vat, 10));

        return [
            'service_package' => $code,
            'validity_days' => $code !== 'photo_review' ? $package->validity_days : 0,
            'category' => $category,
            'brand' => $brand,
            'member_tier' => $tier,
            'service_amount_before_discount' => self::money($beforeDiscount),
            'member_discount_percent' => self::money($discountPercent),
            'member_discount_amount' => self::money(bcsub($beforeDiscount, bcadd($amount, $promoDiscount, 10), 10)),
            'promo_code' => $promo !== null ? $promo->code : $promoInput,
            'promo_discount_amount' => self::money($promoDiscount),
            'service_amount' => self::money($amount),
            'shipping_fee' => self::money($shipping),
            'vat_amount' => $vat,
            'subtotal' => self::money(bcsub($total, $vat, 10)),
            'total' => $total,
            'currency' => 'THB',
            'prices_include_vat' => $policy->prices_include_vat,
            'delivery_method' => $delivery,
            'price_reason' => $manual ? trim(self::str($data['price_reason'] ?? '')) : '',
            'policy_version' => self::pyIso($policy->updated_at),
        ];
    }

    private static function packageRate(ServicePackage $package, string $category, string $brand, string $tier): ?PackagePrice
    {
        return PackagePrice::objects()->filter(['package' => $package, 'category__iexact' => $category, 'brand__iexact' => $brand, 'member_tier__iexact' => $tier])->first();
    }

    /** Python datetime.isoformat() for an aware UTC value. */
    public static function pyIso(\DateTimeImmutable $dt): string
    {
        $dt = $dt->setTimezone(new \DateTimeZone('UTC'));
        return $dt->format('u') === '000000' ? $dt->format('Y-m-d\TH:i:sP') : $dt->format('Y-m-d\TH:i:s.uP');
    }

    public static function signedQuote(array $snapshot, ?Customer $customer): string
    {
        return Signer::dumps(['quote' => $snapshot, 'customer_id' => $customer?->pk], 'checkout');
    }

    public static function verifyQuote(?string $token, array $snapshot, ?Customer $customer): void
    {
        try {
            $value = Signer::loads($token, 'checkout', 1800);
        } catch (BadSignature) {
            throw new ValidationError('ใบเสนอราคาหมดอายุ กรุณาคำนวณยอดใหม่');
        }
        if (self::canonical($value) !== self::canonical(['quote' => $snapshot, 'customer_id' => $customer?->pk])) {
            throw new ValidationError('ราคาหรือข้อมูลเปลี่ยน กรุณาคำนวณยอดและตรวจสอบใหม่ก่อนชำระ');
        }
    }

    /** Order-independent comparison like Python dict equality. */
    private static function canonical(mixed $v): string
    {
        $sort = static function (mixed $x) use (&$sort): mixed {
            if (is_array($x)) {
                if (!array_is_list($x)) {
                    ksort($x);
                }
                return array_map($sort, $x);
            }
            return $x;
        };
        return json_encode($sort($v), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
