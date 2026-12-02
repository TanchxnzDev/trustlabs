<?php

declare(strict_types=1);

namespace Core\Pdf;

/**
 * Prepares images so TCPDF embeds them the way ReportLab did:
 *  - JPEG: raw DCT data with DeviceRGB, i.e. any embedded ICC profile is dropped.
 *  - PNG with alpha: exact 8-bit RGB + 8-bit soft mask (GD only keeps 7-bit alpha).
 */
final class ImagePrep
{
    /** JPEG bytes without APP2 ICC_PROFILE segments. */
    public static function jpegWithoutIcc(string $jpeg): string
    {
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            return $jpeg;
        }
        $out = "\xFF\xD8";
        $pos = 2;
        $len = strlen($jpeg);
        while ($pos + 4 <= $len && $jpeg[$pos] === "\xFF") {
            $marker = ord($jpeg[$pos + 1]);
            if ($marker === 0xDA) { // start of scan: copy the rest as is
                return $out . substr($jpeg, $pos);
            }
            if ($marker === 0xD8 || ($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
                $out .= substr($jpeg, $pos, 2);
                $pos += 2;
                continue;
            }
            $segLen = unpack('n', substr($jpeg, $pos + 2, 2))[1];
            $segment = substr($jpeg, $pos, 2 + $segLen);
            $isIcc = $marker === 0xE2 && substr($segment, 4, 12) === "ICC_PROFILE\0";
            if (!$isIcc) {
                $out .= $segment;
            }
            $pos += 2 + $segLen;
        }
        return $out . substr($jpeg, $pos);
    }

    /**
     * Decode an 8-bit RGBA / gray+alpha PNG. Returns null for anything else
     * (palette, 16-bit, interlaced, no alpha): those are left to TCPDF.
     *
     * @return array{width:int,height:int,rgb:string,alpha:string}|null
     */
    public static function decodeAlphaPng(string $png): ?array
    {
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        $pos = 8;
        $idat = '';
        $ihdr = null;
        while ($pos + 8 <= strlen($png)) {
            $len = unpack('N', substr($png, $pos, 4))[1];
            $type = substr($png, $pos + 4, 4);
            $data = substr($png, $pos + 8, $len);
            if ($type === 'IHDR') {
                $ihdr = unpack('Nwidth/Nheight/Cdepth/Ccolor/Ccompression/Cfilter/Cinterlace', $data);
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
            $pos += 12 + $len;
        }
        if ($ihdr === null || $ihdr['depth'] !== 8 || $ihdr['interlace'] !== 0 || !in_array($ihdr['color'], [4, 6], true)) {
            return null;
        }
        $channels = $ihdr['color'] === 6 ? 4 : 2;
        $w = $ihdr['width'];
        $h = $ihdr['height'];
        $raw = @gzuncompress($idat);
        if ($raw === false) {
            return null;
        }
        $stride = $w * $channels;
        $prev = str_repeat("\0", $stride);
        $rgb = '';
        $alpha = '';
        $offset = 0;
        for ($y = 0; $y < $h; $y++) {
            $filter = ord($raw[$offset]);
            $line = substr($raw, $offset + 1, $stride);
            $offset += 1 + $stride;
            $cur = self::unfilter($filter, $line, $prev, $channels);
            if ($channels === 4) {
                for ($i = 0; $i < $stride; $i += 4) {
                    $rgb .= substr($cur, $i, 3);
                    $alpha .= $cur[$i + 3];
                }
            } else {
                for ($i = 0; $i < $stride; $i += 2) {
                    $rgb .= str_repeat($cur[$i], 3);
                    $alpha .= $cur[$i + 1];
                }
            }
            $prev = $cur;
        }
        return ['width' => $w, 'height' => $h, 'rgb' => $rgb, 'alpha' => $alpha];
    }

    private static function unfilter(int $filter, string $line, string $prev, int $bpp): string
    {
        $n = strlen($line);
        $out = $line;
        for ($i = 0; $i < $n; $i++) {
            $x = ord($line[$i]);
            $a = $i >= $bpp ? ord($out[$i - $bpp]) : 0;
            $b = ord($prev[$i]);
            $c = $i >= $bpp ? ord($prev[$i - $bpp]) : 0;
            $v = match ($filter) {
                0 => $x,
                1 => $x + $a,
                2 => $x + $b,
                3 => $x + intdiv($a + $b, 2),
                4 => $x + self::paeth($a, $b, $c),
                default => throw new \RuntimeException('Bad PNG filter'),
            };
            $out[$i] = chr($v & 0xFF);
        }
        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);
        if ($pa <= $pb && $pa <= $pc) {
            return $a;
        }
        return $pb <= $pc ? $b : $c;
    }

    /** Minimal 8-bit PNG writer (color type 2 = RGB, 0 = gray), no alpha. */
    public static function encodePng(int $width, int $height, string $pixels, bool $gray): string
    {
        $bpp = $gray ? 1 : 3;
        $stride = $width * $bpp;
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $raw .= "\0" . substr($pixels, $y * $stride, $stride);
        }
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, $gray ? 0 : 2, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress($raw, 6))
            . $chunk('IEND', '');
    }
}
