<?php

declare(strict_types=1);

namespace Core\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\QRCode as ChillerQr;
use chillerlan\QRCode\QROptions;

/**
 * QR codes identical, module for module, to the old Python "qrcode" package:
 * qrcode.QRCode(version=1, box_size=5, border=1) + make(fit=True) + make_image(black on white).
 *
 * Error correction M (the package default), smallest version that fits, byte mode. The mask is
 * chosen with python-qrcode's own penalty function (util.lost_point, evaluated with the format
 * bits blank as its test mode does), because other libraries may pick a different mask.
 */
final class QrCode
{
    /** @return list<list<bool>> dark modules [row][col], without quiet zone */
    public static function matrix(string $data, string $ecc = 'M', ?int $mask = null): array
    {
        if ($mask === null) {
            $best = 0;
            $min = 0;
            for ($i = 0; $i < 8; $i++) {
                $lost = self::lostPoint(self::build($data, $ecc, $i, true));
                if ($i === 0 || $min > $lost) {
                    $min = $lost;
                    $best = $i;
                }
            }
            $mask = $best;
        }
        return self::build($data, $ecc, $mask, false);
    }

    /** PNG bytes: $box pixels per module, $border modules of white around. */
    public static function png(string $data, int $box = 5, int $border = 1, string $ecc = 'M'): string
    {
        $matrix = self::matrix($data, $ecc);
        $n = count($matrix);
        $px = ($n + 2 * $border) * $box;
        // Truecolor RGB, like the PIL image ReportLab embedded (8-bit DeviceRGB, not 1-bit).
        $img = imagecreatetruecolor($px, $px);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $white);
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $x0 = ($x + $border) * $box;
                    $y0 = ($y + $border) * $box;
                    imagefilledrectangle($img, $x0, $y0, $x0 + $box - 1, $y0 + $box - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        return (string) ob_get_clean();
    }

    /** @return list<list<bool>> */
    private static function build(string $data, string $ecc, int $mask, bool $testMode): array
    {
        $qr = new ChillerQr(new QROptions([
            'version' => Version::AUTO,
            'eccLevel' => match ($ecc) {
                'L' => EccLevel::L,
                'Q' => EccLevel::Q,
                'H' => EccLevel::H,
                default => EccLevel::M,
            },
            'maskPattern' => $mask,
            'addQuietzone' => false,
        ]));
        foreach (self::segments($data) as [$mode, $chunk]) {
            match ($mode) {
                'num' => $qr->addNumericSegment($chunk),
                'alnum' => $qr->addAlphaNumSegment($chunk),
                default => $qr->addByteSegment($chunk),
            };
        }
        $m = $qr->getQRMatrix();
        $size = $m->getSize();
        $rows = [];
        for ($y = 0; $y < $size; $y++) {
            $row = [];
            for ($x = 0; $x < $size; $x++) {
                $blank = $testMode && $m->checkTypeIn($x, $y, [QRMatrix::M_FORMAT, QRMatrix::M_VERSION, QRMatrix::M_DARKMODULE]);
                $row[] = !$blank && $m->check($x, $y);
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Port of qrcode.util.optimal_data_chunks(data, minimum=20) used by QRCode.add_data():
     * runs of 20+ digits become numeric segments, runs of 20+ [0-9A-Z $%*+-./:] become
     * alphanumeric segments, everything else is byte mode. Short data that is entirely
     * numeric / alphanumeric uses that mode.
     *
     * @return list<array{0:string,1:string}> [mode, chunk]
     */
    private static function segments(string $data, int $minimum = 20): array
    {
        $alnum = '0-9A-Z $%*+\-.\/:';
        if (strlen($data) <= $minimum) {
            $num = '/^\d+$/';
            $alpha = '/^[' . $alnum . ']+$/';
        } else {
            $num = '/\d{' . $minimum . ',}/';
            $alpha = '/[' . $alnum . ']{' . $minimum . ',}/';
        }
        $out = [];
        foreach (self::split($data, $num) as [$isNum, $chunk]) {
            if ($isNum) {
                $out[] = ['num', $chunk];
                continue;
            }
            foreach (self::split($chunk, $alpha) as [$isAlpha, $sub]) {
                $out[] = [$isAlpha ? 'alnum' : 'byte', $sub];
            }
        }
        return $out;
    }

    /** qrcode.util._optimal_split: alternate non-matching / matching pieces, in order. */
    private static function split(string $data, string $pattern): array
    {
        $out = [];
        while ($data !== '') {
            if (!preg_match($pattern, $data, $m, PREG_OFFSET_CAPTURE)) {
                $out[] = [false, $data];
                break;
            }
            [$match, $start] = $m[0];
            if ($start > 0) {
                $out[] = [false, substr($data, 0, $start)];
            }
            $out[] = [true, $match];
            $data = substr($data, $start + strlen($match));
        }
        return $out;
    }

    /** Port of qrcode.util.lost_point (python-qrcode 8.x), including its skip shortcuts. */
    private static function lostPoint(array $m): int
    {
        $n = count($m);
        return self::level1($m, $n) + self::level2($m, $n) + self::level3($m, $n) + self::level4($m, $n);
    }

    private static function level1(array $m, int $n): int
    {
        $container = array_fill(0, $n + 1, 0);
        for ($row = 0; $row < $n; $row++) {
            $prev = $m[$row][0];
            $len = 0;
            for ($col = 0; $col < $n; $col++) {
                if ($m[$row][$col] === $prev) {
                    $len++;
                } else {
                    if ($len >= 5) {
                        $container[$len]++;
                    }
                    $len = 1;
                    $prev = $m[$row][$col];
                }
            }
            if ($len >= 5) {
                $container[$len]++;
            }
        }
        for ($col = 0; $col < $n; $col++) {
            $prev = $m[0][$col];
            $len = 0;
            for ($row = 0; $row < $n; $row++) {
                if ($m[$row][$col] === $prev) {
                    $len++;
                } else {
                    if ($len >= 5) {
                        $container[$len]++;
                    }
                    $len = 1;
                    $prev = $m[$row][$col];
                }
            }
            if ($len >= 5) {
                $container[$len]++;
            }
        }
        $lost = 0;
        for ($l = 5; $l <= $n; $l++) {
            $lost += $container[$l] * ($l - 2);
        }
        return $lost;
    }

    private static function level2(array $m, int $n): int
    {
        $lost = 0;
        for ($row = 0; $row < $n - 1; $row++) {
            $this_ = $m[$row];
            $next = $m[$row + 1];
            for ($col = 0; $col < $n - 1; $col++) {
                $topRight = $this_[$col + 1];
                if ($topRight !== $next[$col + 1]) {
                    $col++; // next(iter): skip the following block
                } elseif ($topRight !== $this_[$col]) {
                    continue;
                } elseif ($topRight !== $next[$col]) {
                    continue;
                } else {
                    $lost += 3;
                }
            }
        }
        return $lost;
    }

    private static function level3(array $m, int $n): int
    {
        $lost = 0;
        for ($row = 0; $row < $n; $row++) {
            $r = $m[$row];
            for ($col = 0; $col < $n - 10; $col++) {
                if (
                    !$r[$col + 1] && $r[$col + 4] && !$r[$col + 5] && $r[$col + 6] && !$r[$col + 9]
                    && (
                        ($r[$col] && $r[$col + 2] && $r[$col + 3] && !$r[$col + 7] && !$r[$col + 8] && !$r[$col + 10])
                        || (!$r[$col] && !$r[$col + 2] && !$r[$col + 3] && $r[$col + 7] && $r[$col + 8] && $r[$col + 10])
                    )
                ) {
                    $lost += 40;
                }
                if ($r[$col + 10]) {
                    $col++;
                }
            }
        }
        for ($col = 0; $col < $n; $col++) {
            for ($row = 0; $row < $n - 10; $row++) {
                $c = static fn (int $i): bool => $m[$row + $i][$col];
                if (
                    !$c(1) && $c(4) && !$c(5) && $c(6) && !$c(9)
                    && (
                        ($c(0) && $c(2) && $c(3) && !$c(7) && !$c(8) && !$c(10))
                        || (!$c(0) && !$c(2) && !$c(3) && $c(7) && $c(8) && $c(10))
                    )
                ) {
                    $lost += 40;
                }
                if ($c(10)) {
                    $row++;
                }
            }
        }
        return $lost;
    }

    private static function level4(array $m, int $n): int
    {
        $dark = 0;
        foreach ($m as $row) {
            foreach ($row as $v) {
                $dark += $v ? 1 : 0;
            }
        }
        $percent = $dark / ($n * $n);
        return ((int) (abs($percent * 100 - 50) / 5)) * 10;
    }
}
