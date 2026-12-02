<?php

declare(strict_types=1);

namespace Apps\jobs\Pdf;

use Apps\jobs\Models\Job;
use Core\Forms\ValidationError;
use Core\Pdf\Canvas;

/**
 * Return shipping label (old api/documents.py return_label): 100 x 150 mm, logo, then the address
 * lines in Garuda 12/19pt. The layout is ReportLab's SimpleDocTemplate done by hand: 8 mm margins,
 * the frame's 6 pt padding, a centred proportional logo and Paragraph(wordWrap='CJK') line breaks
 * (reportlab.lib.textsplit.dumbSplit, ported below).
 */
final class ReturnLabelPdf
{
    private const MM = 72 / 25.4;
    private const FONT = 'TrustLabThai';
    private const SIZE = 12.0;
    private const LEADING = 19.0;
    /** reportlab.lib.textsplit.ALL_CANNOT_START */
    private const CANNOT_START = "!',.:;?!\")]\u{3001}\u{3002}\u{300d}\u{300f}\u{3011}\u{3015}\u{ff3d}\u{3011}\u{ff09}"
        . "\u{3005}\u{2015}\u{3041}\u{3043}\u{3045}\u{3047}\u{3049}\u{3063}\u{3083}\u{3085}\u{3087}\u{308e}\u{30a1}\u{30a3}"
        . "\u{30a5}\u{30a7}\u{30a9}\u{30c3}\u{30e3}\u{30e5}\u{30e7}\u{30ee}\u{30fc}\u{30f5}\u{30f6}"
        . "\u{309b}\u{309c}\u{30fb}\u{30fd}\u{30fe}\u{309d}\u{309e}\u{2015}\u{2010}\u{b0}\u{2032}\u{2033}\u{2103}\u{ffe0}\u{ff05}\u{2030}";

    /** @return list<string> the text lines printed on the label */
    public static function lines(Job $job): array
    {
        $b = $job->booking;
        if ($b === null || $b->delivery_method !== 'shipping' || !$b->return_address_detail) {
            throw new ValidationError('รายการนี้ไม่มีที่อยู่จัดส่งคืน');
        }
        if (!in_array($job->status, ['completed', 'cancelled'], true) || $job->service_package === 'photo_review') {
            throw new ValidationError('รายการยังไม่พร้อมจัดส่ง');
        }
        $s = static fn (mixed $v): string => $v === null ? 'None' : (string) $v; // Python f-string of None
        return [
            "ส่งคืน / RETURN — JOB {$job->pk}",
            $s($b->return_address_name),
            $s($b->return_phone),
            $s($b->return_address_detail),
            $s($b->return_subdistrict) . ' ' . $s($b->return_district),
            $s($b->return_province) . ' ' . $s($b->return_postal_code),
            'Tracking: ' . ($job->tracking_number ?: '-'),
        ];
    }

    public static function render(Job $job): string
    {
        return self::renderLines(self::lines($job));
    }

    /** @param list<string> $lines */
    public static function renderLines(array $lines): string
    {
        $c = new Canvas([100 * self::MM, 150 * self::MM], 'untitled');
        $c->registerTTF(self::FONT, base_path('resources/fonts/Garuda.ttf'));
        $c->setFont(self::FONT, self::SIZE);
        $left = 8 * self::MM + 6;
        $availWidth = $c->width - 2 * (8 * self::MM + 6);
        $y = $c->height - 8 * self::MM - 6; // top of the frame content

        // Image(logo, width=45mm, height=15mm, kind='proportional'), centred.
        $logo = base_path('public/logo-trust-lab.png');
        $info = @getimagesize($logo);
        if ($info !== false) {
            $scale = min(45 * self::MM / $info[0], 15 * self::MM / $info[1]);
            [$w, $h] = [$info[0] * $scale, $info[1] * $scale];
            $c->drawImage($logo, $left + ($availWidth - $w) / 2, $y - $h, $w, $h);
            $y -= $h;
        }
        $y -= 6 * self::MM;

        foreach ($lines as $text) {
            // Paragraph(): cleanBlockQuotedText() joins whitespace runs and strips the ends; an empty
            // paragraph takes no space (only its Spacer does).
            $clean = trim((string) preg_replace('/[^\S\x{a0}]+/u', ' ', $text));
            $rows = $clean === '' ? [] : self::dumbSplit($c, $clean, $availWidth);
            $baseline = $y - self::SIZE; // single-fragment CJK paragraphs use ascent = fontSize
            foreach ($rows as $row) {
                $c->drawString($left, $baseline, $row);
                $baseline -= self::LEADING;
            }
            $y -= count($rows) * self::LEADING;
            $y -= 2 * self::MM;
        }
        return $c->getPdf();
    }

    /**
     * reportlab.lib.textsplit.dumbSplit: fill each line character by character; for non-Asian
     * text step back to the last space in the second half of the line.
     *
     * @return list<string>
     */
    public static function dumbSplit(Canvas $c, string $word, float $maxWidth): array
    {
        $chars = mb_str_split($word);
        $widths = array_map(fn (string $ch) => $c->stringWidth($ch, self::FONT, self::SIZE), $chars);
        $lines = [];
        $i = 0;
        $widthUsed = 0.0;
        $lineStart = 0;
        $n = count($chars);
        while ($i < $n) {
            $w = $widths[$i];
            $ch = $chars[$i];
            $widthUsed += $w;
            $i++;
            if ($widthUsed > $maxWidth + 1e-6 && $widthUsed > 0) {
                if (mb_ord($ch) < 0x3000) {
                    $limit = ($lineStart + $i) >> 1;
                    for ($j = $i - 1; $j > $limit; $j--) {
                        $cj = $chars[$j];
                        if (preg_match('/^\p{Zs}$/u', $cj) || mb_ord($cj) >= 0x3000) {
                            $k = $j + 1;
                            if ($k < $i) {
                                $j = $k + 1;
                                $w = $widths[$k];
                                $ch = $chars[$k];
                                $i = $j;
                                break;
                            }
                        }
                    }
                }
                if (!str_contains(self::CANNOT_START, $ch) && $i > $lineStart + 1) {
                    $i--;
                }
                $lines[] = self::pyStrip(implode('', array_slice($chars, $lineStart, $i - $lineStart)));
                $lineStart = $i;
                $widthUsed = 0.0;
            }
        }
        if ($widthUsed > 0) {
            $lines[] = implode('', array_slice($chars, $lineStart));
        }
        return $lines;
    }

    /** Python str.strip() (Unicode whitespace). */
    private static function pyStrip(string $s): string
    {
        return (string) preg_replace('/^[\s\x{85}\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}]+|[\s\x{85}\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}]+$/u', '', $s);
    }
}
