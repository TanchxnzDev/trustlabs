<?php

declare(strict_types=1);

namespace Apps\bookings\Documents;

/**
 * Port of api/views.public_invoice_preview: the full A4 tax invoice (original + copy) and the
 * 80mm abbreviated receipt, built from the JSON the Walk-in page posts. Numbers follow the
 * old Python float maths and formatting. Differences from the old view: every value is
 * HTML-escaped, and the IBM Plex Sans Thai font is served locally instead of Google Fonts.
 */
final class InvoicePreview
{
    private const DIGITS = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    private const UNITS = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน', 'ล้าน'];

    /** Python f"{x:,.2f}" */
    public static function fmt(float $x): string
    {
        $s = sprintf('%.2f', $x);
        $neg = str_starts_with($s, '-');
        [$int, $dec] = explode('.', ltrim($s, '-'));
        return ($neg ? '-' : '') . strrev(implode(',', str_split(strrev($int), 3))) . '.' . $dec;
    }

    /** Python round(x, 2) on a float. */
    private static function round2(float $x): float
    {
        return (float) sprintf('%.2f', $x);
    }

    private static function group(int $n): string
    {
        if ($n === 0) {
            return '';
        }
        $s = (string) $n;
        $len = strlen($s);
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $d = (int) $s[$i];
            $idx = $len - $i - 1;
            if ($d === 0) {
                continue;
            }
            $out .= match (true) {
                $idx === 0 && $d === 1 && $len > 1 => 'เอ็ด',
                $idx === 1 && $d === 1 => 'สิบ',
                $idx === 1 && $d === 2 => 'ยี่สิบ',
                default => self::DIGITS[$d] . self::UNITS[$idx],
            };
        }
        return $out;
    }

    /** num_to_thai_baht() */
    public static function bahtText(float $amount): string
    {
        if ($amount == 0.0) {
            return '(ศูนย์บาทถ้วน)';
        }
        $abs = abs($amount);
        $baht = (int) floor($abs);
        $satang = (int) round(($abs - $baht) * 100, 0, PHP_ROUND_HALF_EVEN);
        $int = '';
        if ($baht === 0) {
            $int = 'ศูนย์';
        } else {
            $groups = [];
            for ($n = $baht; $n > 0; $n = intdiv($n, 1000000)) {
                $groups[] = $n % 1000000;
            }
            foreach ($groups as $i => $g) {
                $txt = self::group($g);
                if ($txt !== '') {
                    $int = $txt . str_repeat('ล้าน', $i) . $int;
                }
            }
        }
        return '(' . ($amount < 0 ? 'ลบ' : '') . $int . 'บาท' . ($satang === 0 ? 'ถ้วน' : self::group($satang) . 'สตางค์') . ')';
    }

    private static function num(mixed $v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** Python str() of a JSON scalar (1 -> "1", 1.0 -> "1.0"). */
    private static function py(mixed $v): string
    {
        return match (true) {
            $v === null => 'None',
            is_bool($v) => $v ? 'True' : 'False',
            is_float($v) => fmod($v, 1.0) === 0.0 ? sprintf('%.1f', $v) : (string) $v,
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            default => (string) $v,
        };
    }

    /** Template context for invoice_a4 / invoice_slip. */
    public static function context(array $d, ?\DateTimeImmutable $now = null): array
    {
        $now ??= localtime_of(now());
        $get = static fn (array $a, string $k, mixed $def) => array_key_exists($k, $a) ? $a[$k] : $def;
        $customer = is_array($d['customerData'] ?? null) ? $d['customerData'] : [];
        $product = is_array($d['productData'] ?? null) ? $d['productData'] : [];
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $total = self::num($get($d, 'totalCost', 0));
        $discount = self::num($get($d, 'discount', 0));
        $vat = self::round2($total * 7.0 / 107.0);

        $rawId = ($d['jobId'] ?? '') ?: (($d['queueNo'] ?? '') ?: '0001');
        $parts = explode('-', self::py($rawId));
        $clean = trim((string) end($parts));
        if ($clean !== '' && ctype_digit($clean)) {
            $clean = sprintf('%04d', (int) $clean);
        }
        $cname = self::py($get($customer, 'name', '-'));
        $pbrand = self::py($get($product, 'brand', '-'));
        $pmodel = self::py($get($product, 'model', '-'));

        $slipRows = [];
        $a4Rows = [];
        $idx = 0;
        foreach ($items as $it) {
            $idx++;
            if (!$it || !is_array($it)) {
                continue;
            }
            $qtyRaw = $get($it, 'quantity', 1);
            $price = self::num($get($it, 'price', $get($it, 'amount', 0)));
            $qty = self::num($qtyRaw);
            $disc = self::num($get($it, 'discount', 0));
            $slipRows[] = ['name' => self::py($get($it, 'name', 'บริการตรวจสอบสินค้า')), 'qty' => self::py($qtyRaw), 'price' => self::fmt($price),
                'amount' => self::fmt(self::num($get($it, 'amount', $price * $qty)))];
            $a4Rows[] = ['no' => $idx, 'name' => self::py($get($it, 'name', 'ตรวจสอบสินค้า')), 'qty' => self::py($qtyRaw), 'price' => self::fmt($price),
                'discount' => self::fmt($disc), 'amount' => self::fmt(self::num($get($it, 'amount', $price * $qty - $disc)))];
        }
        $cbranch = self::py($get($customer, 'branch', ''));
        $ctax = self::py($get($customer, 'taxId', '-'));

        return [
            'comp' => [
                'name' => 'บริษัท เซอร์ติฟิเคชั่น แอนด์ อินสเปคชั่น (ไทยแลนด์) จำกัด (สำนักงานใหญ่)',
                'line1' => '388 อาคารสยามสแควร์วัน ห้อง MS1107 ชั้น 1 ถนนพระราม 1',
                'line2' => 'แขวงปทุมวัน เขตปทุมวัน กรุงเทพมหานคร 10330',
                'tax' => '0105569150179', 'tel' => '0640678666',
            ],
            'date' => $now->format('d/m/Y'), 'time' => $now->format('H:i'),
            'inv_no' => self::py(($d['invNo'] ?? null) ?: (($d['invoiceNo'] ?? null) ?: 'INV-' . $now->format('ym') . '-' . $clean)),
            'rc_no' => self::py(($d['rcNo'] ?? null) ?: (($d['receiptNo'] ?? null) ?: 'RC-' . $now->format('ym') . '-' . $clean)),
            'seller' => self::py($get($d, 'sellerName', 'Trust Lab')),
            'ref_qt' => self::py($get($d, 'refQt', 'QT' . $now->format('Ymd'))),
            'credit_days' => self::py($get($d, 'creditDays', '-')), 'due_date' => self::py($get($d, 'dueDate', '-')),
            'cname' => $cname, 'cbranch' => $cbranch !== '' && $cbranch !== '-' ? $cbranch : '',
            'caddress' => self::py($get($customer, 'address', '-')), 'ctax' => $ctax !== '' && $ctax !== '-' ? $ctax : '-',
            'ccontact' => self::py($get($customer, 'contactPerson', $cname)), 'cphone' => self::py($get($customer, 'phone', '-')),
            'cemail' => self::py($get($customer, 'email', '-')),
            'pbrand' => $pbrand, 'pmodel' => $pmodel,
            'note' => self::py($get($d, 'expertNote', '')) ?: '-',
            'subtotal' => self::fmt($total + $discount), 'discount' => self::fmt($discount), 'after' => self::fmt($total),
            'vat' => self::fmt($vat), 'before_vat' => self::fmt(self::round2($total - $vat)), 'total' => self::fmt($total),
            'baht_text' => self::bahtText($total),
            'slip_rows' => $slipRows, 'a4_rows' => $a4Rows, 'has_items' => $items !== [],
        ];
    }
}
