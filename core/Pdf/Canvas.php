<?php

declare(strict_types=1);

namespace Core\Pdf;

// Use TCPDF's built-in defaults (tcpdf_autoconfig) but throw exceptions instead of die().
if (!defined('K_TCPDF_EXTERNAL_CONFIG')) {
    define('K_TCPDF_EXTERNAL_CONFIG', true);
}
if (!defined('K_TCPDF_THROW_EXCEPTION_ERROR')) {
    define('K_TCPDF_THROW_EXCEPTION_ERROR', true);
}

/**
 * A ReportLab-style canvas on top of TCPDF, so the old Python PDF code can be ported line by line.
 *
 * Coordinates are PDF points with the origin at the BOTTOM-LEFT, exactly like reportlab.pdfgen.canvas.
 * Drawing is written as raw PDF operators; TCPDF provides fonts, images, links and the file structure.
 *
 *   $c = new Canvas();             // A4, same size as reportlab.lib.pagesizes.A4
 *   $c->setFont('Helvetica-Bold', 22);
 *   $c->drawCentredString($c->width / 2, $c->height - 122, 'CERTIFICATE');
 *   $bytes = $c->getPdf();
 */
final class Canvas
{
    /** reportlab.lib.pagesizes.A4 */
    public const A4 = [595.2755905511812, 841.8897637795277];

    public readonly float $width;
    public readonly float $height;
    public readonly RawTcpdf $pdf;

    private string $fontName = 'Helvetica';
    private float $fontSize = 12.0;
    /** @var array{0:float,1:float,2:float} */
    private array $fill = [0.0, 0.0, 0.0];
    private array $stack = [];
    /** @var array<string, string> ReportLab-style name => TCPDF family (TrueType fonts) */
    private array $ttf = [];

    public function __construct(array $pageSize = self::A4, string $title = '')
    {
        [$this->width, $this->height] = $pageSize;
        $pdf = new RawTcpdf('P', 'pt', $pageSize, true, 'UTF-8', false, false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellMargins(0, 0, 0, 0);
        $pdf->setFontSubsetting(true);
        $pdf->SetCreator('TRUST LAB THAILAND');
        $pdf->SetAuthor('TRUST LAB THAILAND');
        if ($title !== '') {
            $pdf->SetTitle($title);
        }
        $pdf->AddPage();
        $this->pdf = $pdf;
        $this->setFont('Helvetica', 12);
    }

    /** Register a TrueType font (e.g. Garuda). Converted files are cached in storage/cache/fonts. */
    public function registerTTF(string $name, string $ttfPath): void
    {
        $dir = base_path('storage/cache/fonts') . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $family = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo($ttfPath, PATHINFO_FILENAME)));
        if (!is_file($dir . $family . '.php')) {
            $made = \TCPDF_FONTS::addTTFfont($ttfPath, 'TrueTypeUnicode', '', 32, $dir);
            if ($made === false) {
                throw new \RuntimeException("Cannot convert font {$ttfPath}");
            }
            $family = $made;
        }
        $this->pdf->AddFont($family, '', $dir . $family . '.php');
        $this->ttf[$name] = $family;
    }

    // ---------------------------------------------------------------- state

    public function saveState(): void
    {
        $this->stack[] = [$this->fontName, $this->fontSize, $this->fill];
        $this->pdf->raw('q');
    }

    public function restoreState(): void
    {
        [$this->fontName, $this->fontSize, $this->fill] = array_pop($this->stack)
            ?? throw new \LogicException('restoreState() without saveState()');
        $this->pdf->raw('Q');
        $this->applyFont();
    }

    public function setFillColorRGB(float $r, float $g, float $b): void
    {
        $this->fill = [$r, $g, $b];
        $this->pdf->raw(sprintf('%s %s %s rg', self::n($r), self::n($g), self::n($b)));
    }

    /** '#383838' */
    public function setFillColorHex(string $hex): void
    {
        $hex = ltrim($hex, '#');
        $this->setFillColorRGB(hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }

    public function setStrokeColorRGB(float $r, float $g, float $b): void
    {
        $this->pdf->raw(sprintf('%s %s %s RG', self::n($r), self::n($g), self::n($b)));
    }

    public function setLineWidth(float $width): void
    {
        $this->pdf->raw(self::n($width) . ' w');
    }

    /** Alpha for fills only (reportlab setFillAlpha). */
    public function setFillAlpha(float $alpha): void
    {
        $this->pdf->setAlpha(1, 'Normal', $alpha);
    }

    /** 'Helvetica', 'Helvetica-Bold', ... or a name registered with registerTTF(). */
    public function setFont(string $name, float $size): void
    {
        $this->fontName = $name;
        $this->fontSize = $size;
        $this->applyFont();
    }

    private function applyFont(): void
    {
        [$family, $style] = $this->tcpdfFont($this->fontName);
        $this->pdf->SetFont($family, $style, $this->fontSize, '', 'default', false);
    }

    /** @return array{0:string,1:string} */
    private function tcpdfFont(string $name): array
    {
        if (isset($this->ttf[$name])) {
            return [$this->ttf[$name], ''];
        }
        return match ($name) {
            'Helvetica' => ['helvetica', ''],
            'Helvetica-Bold' => ['helvetica', 'B'],
            'Helvetica-Oblique' => ['helvetica', 'I'],
            'Helvetica-BoldOblique' => ['helvetica', 'BI'],
            'Times-Roman' => ['times', ''],
            'Times-Bold' => ['times', 'B'],
            'Courier' => ['courier', ''],
            default => throw new \InvalidArgumentException("Unknown font {$name}"),
        };
    }

    // ---------------------------------------------------------------- transforms

    public function translate(float $dx, float $dy): void
    {
        $this->pdf->raw(sprintf('1 0 0 1 %s %s cm', self::n($dx), self::n($dy)));
    }

    /** Counter-clockwise, in degrees, around the current origin (reportlab rotate). */
    public function rotate(float $degrees): void
    {
        $a = deg2rad($degrees);
        $c = cos($a);
        $s = sin($a);
        $this->pdf->raw(sprintf('%s %s %s %s 0 0 cm', self::n($c), self::n($s), self::n(-$s), self::n($c)));
    }

    // ---------------------------------------------------------------- text

    /** Width in points, including any characters drawn with the Thai fallback font. */
    public function stringWidth(string $text, ?string $font = null, ?float $size = null): float
    {
        $font ??= $this->fontName;
        $size ??= $this->fontSize;
        if (isset($this->ttf[$font])) {
            return $this->stringWidthPlain($text, $font, $size);
        }
        $width = 0.0;
        foreach ($this->runs($text) as [$encodable, $run]) {
            $width += $this->stringWidthPlain($run, $encodable ? $font : $this->fallbackFor($font), $size);
        }
        return $width;
    }

    private function stringWidthPlain(string $text, string $font, float $size): float
    {
        [$family, $style] = $this->tcpdfFont($font);
        return (float) $this->pdf->GetStringWidth($text, $family, $style, $size);
    }

    public function drawString(float $x, float $y, string $text): void
    {
        $this->drawStringSpaced($x, $y, $text, 0.0);
    }

    public function drawCentredString(float $x, float $y, string $text): void
    {
        $this->drawString($x - $this->stringWidth($text) / 2.0, $y, $text);
    }

    public function drawRightString(float $x, float $y, string $text): void
    {
        $this->drawString($x - $this->stringWidth($text), $y, $text);
    }

    /**
     * Characters the standard 14 fonts cannot encode (e.g. Thai) are drawn with a Thai fallback font.
     * The old ReportLab code printed black boxes for them; showing the real text is intended.
     */
    public function setUnicodeFallback(?string $regularTtf, ?string $boldTtf): void
    {
        $this->fallback = [$regularTtf, $boldTtf];
    }

    /** @var array{0:?string,1:?string} */
    private array $fallback = [null, null];

    /** @param float $wordSpace PDF Tw (extra space after each space character) */
    private function drawStringSpaced(float $x, float $y, string $text, float $wordSpace): void
    {
        if (isset($this->ttf[$this->fontName])) {
            $this->drawUnicodeString($x, $y, $text);
            return;
        }
        $runs = $this->runs($text);
        foreach ($runs as [$encodable, $run]) {
            if ($encodable) {
                $font = &$this->pdf->currentFont();
                $bytes = \TCPDF_FONTS::UTF8ToLatin1($run, true, $font);
                // Tw is part of the text state and outlives ET, so reset it like ReportLab does.
                [$tw, $reset] = $wordSpace !== 0.0 ? [self::n($wordSpace) . ' Tw ', ' 0 Tw'] : ['', ''];
                $this->pdf->raw(sprintf(
                    'BT /F%d %s Tf %s%s %s Td (%s) Tj%s ET',
                    $font['i'],
                    self::n($this->fontSize),
                    $tw,
                    self::n($x),
                    self::n($y),
                    self::escape($bytes),
                    $reset,
                ));
                $x += $this->stringWidthPlain($run, $this->fontName, $this->fontSize) + $wordSpace * substr_count($run, ' ');
                unset($font);
            } else {
                $name = $this->fallbackFor($this->fontName);
                [$saveName, $saveSize] = [$this->fontName, $this->fontSize];
                $this->setFont($name, $saveSize);
                $this->drawUnicodeString($x, $y, $run);
                $x += $this->stringWidthPlain($run, $name, $saveSize);
                $this->setFont($saveName, $saveSize);
            }
        }
    }

    /** @return list<array{0:bool,1:string}> [encodable in WinAnsi?, text] */
    private function runs(string $text): array
    {
        $runs = [];
        foreach (mb_str_split($text) as $ch) {
            $cp = mb_ord($ch);
            $ok = $cp < 256 || isset(\TCPDF_FONT_DATA::$uni_utf8tolatin[$cp]);
            if (!$ok && $this->fallback[0] === null) {
                $ok = true; // no fallback configured: let TCPDF substitute
            }
            if ($runs !== [] && $runs[array_key_last($runs)][0] === $ok) {
                $runs[array_key_last($runs)][1] .= $ch;
            } else {
                $runs[] = [$ok, $ch];
            }
        }
        return $runs;
    }

    private function fallbackFor(string $fontName): string
    {
        $bold = str_contains($fontName, 'Bold');
        $name = $bold ? '__fallback-bold' : '__fallback';
        if (!isset($this->ttf[$name])) {
            $this->registerTTF($name, (string) ($bold ? ($this->fallback[1] ?? $this->fallback[0]) : $this->fallback[0]));
        }
        return $name;
    }

    /**
     * TrueType text (Thai): TCPDF encodes it (Unicode mapping, Thai mark positions, subsetting),
     * and it is written raw at the baseline like every other string, so transforms apply normally.
     */
    private function drawUnicodeString(float $x, float $y, string $text): void
    {
        $operand = $this->pdf->encodeText($text);
        $font = &$this->pdf->currentFont();
        $this->pdf->raw(sprintf(
            'BT /F%d %s Tf %s %s Td (%s) Tj ET',
            $font['i'],
            self::n($this->fontSize),
            self::n($x),
            self::n($y),
            $operand,
        ));
    }

    /**
     * reportlab.platypus.Paragraph (plain text): greedy word wrap, first baseline at $top - fontSize,
     * then one line every $leading. Returns the paragraph height (lines * leading).
     */
    public function drawParagraph(string $text, float $x, float $top, float $maxWidth, string $font, float $size, float $leading, string $color): float
    {
        $lines = $this->wrapWords($text, $maxWidth, $font, $size);
        $this->saveState();
        $this->setFillColorHex($color);
        $this->setFont($font, $size);
        $y = $top - $size;
        foreach ($lines as $line) {
            // _leftDrawParaLine: a line that ran past maxWidth gets negative word spacing to fit.
            $extra = $maxWidth - $this->stringWidth($line, $font, $size);
            $spaces = substr_count($line, ' ');
            $wordSpace = ($extra < -1e-8 && $spaces > 0) ? $extra / $spaces : 0.0;
            $this->drawStringSpaced($x, $y, $line, $wordSpace);
            $y -= $leading;
        }
        $this->restoreState();
        return count($lines) * $leading;
    }

    /**
     * Port of Paragraph.breakLines() for one plain-text fragment. Like ReportLab, a line may run
     * past maxWidth by spaceShrinkage (0.05) of a space for every word already on it.
     *
     * @return list<string>
     */
    public function wrapWords(string $text, float $maxWidth, string $font, float $size, float $spaceShrinkage = 0.05): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $space = $this->stringWidth(' ', $font, $size);
        $shrink = $spaceShrinkage * $space;
        $lines = [];
        $line = [];
        $currentWidth = -$space;
        foreach ($words as $word) {
            $w = $this->stringWidth($word, $font, $size);
            $newWidth = $currentWidth + $space + $w;
            $limit = $maxWidth + $shrink * count($line);
            if ($newWidth <= $limit || $line === []) {
                $line[] = $word;
                $currentWidth = $newWidth;
            } else {
                $lines[] = implode(' ', $line);
                $line = [$word];
                $currentWidth = $w;
            }
        }
        if ($line !== []) {
            $lines[] = implode(' ', $line);
        }
        return $lines;
    }

    // ---------------------------------------------------------------- shapes

    public function rect(float $x, float $y, float $w, float $h, bool $fill = false, bool $stroke = true): void
    {
        if (!$fill && !$stroke) {
            return;
        }
        $this->pdf->raw(sprintf('%s %s %s %s re %s', self::n($x), self::n($y), self::n($w), self::n($h), $fill && $stroke ? 'B' : ($fill ? 'f' : 'S')));
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->pdf->raw(sprintf('%s %s m %s %s l S', self::n($x1), self::n($y1), self::n($x2), self::n($y2)));
    }

    /** Circle from four Bézier arcs, the same construction reportlab uses. */
    public function circle(float $x, float $y, float $r, bool $fill = false, bool $stroke = true): void
    {
        $k = 0.5522847498 * $r;
        $ops = [
            sprintf('%s %s m', self::n($x + $r), self::n($y)),
            sprintf('%s %s %s %s %s %s c', self::n($x + $r), self::n($y + $k), self::n($x + $k), self::n($y + $r), self::n($x), self::n($y + $r)),
            sprintf('%s %s %s %s %s %s c', self::n($x - $k), self::n($y + $r), self::n($x - $r), self::n($y + $k), self::n($x - $r), self::n($y)),
            sprintf('%s %s %s %s %s %s c', self::n($x - $r), self::n($y - $k), self::n($x - $k), self::n($y - $r), self::n($x), self::n($y - $r)),
            sprintf('%s %s %s %s %s %s c', self::n($x + $k), self::n($y - $r), self::n($x + $r), self::n($y - $k), self::n($x + $r), self::n($y)),
        ];
        $this->pdf->raw(implode(' ', $ops) . ' ' . ($fill && $stroke ? 'b' : ($fill ? 'f' : 's')));
    }

    /** @param list<array{0:float,1:float}> $points open path (beginPath / moveTo / lineTo / drawPath) */
    public function polyline(array $points, bool $fill = false, bool $stroke = true): void
    {
        $ops = [];
        foreach ($points as $i => [$px, $py]) {
            $ops[] = sprintf('%s %s %s', self::n($px), self::n($py), $i === 0 ? 'm' : 'l');
        }
        $this->pdf->raw(implode(' ', $ops) . ' ' . ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')));
    }

    // ---------------------------------------------------------------- images & links

    /**
     * drawImage(source, x, y, w, h, preserveAspectRatio) with anchor 'c'.
     * $source: a file path, or raw bytes prefixed with '@'. Returns false when the image can't be used.
     */
    public function drawImage(string $source, float $x, float $y, float $w, float $h, bool $preserveAspectRatio = false): bool
    {
        $info = str_starts_with($source, '@')
            ? @getimagesizefromstring(substr($source, 1))
            : (is_file($source) ? @getimagesize($source) : false);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return false;
        }
        [$dx, $dy, $dw, $dh] = [$x, $y, $w, $h];
        if ($preserveAspectRatio) {
            $scale = min($w / $info[0], $h / $info[1]);
            $dw = $info[0] * $scale;
            $dh = $info[1] * $scale;
            $dx = $x + ($w - $dw) / 2.0;
            $dy = $y + ($h - $dh) / 2.0;
        }
        $top = $this->height - $dy - $dh;
        $this->pdf->raw('q');
        try {
            $mask = false;
            if ($info[2] === IMAGETYPE_JPEG) {
                // ReportLab embedded JPEGs as DeviceRGB, ignoring ICC profiles.
                $bytes = str_starts_with($source, '@') ? substr($source, 1) : (string) file_get_contents($source);
                $source = '@' . ImagePrep::jpegWithoutIcc($bytes);
            } elseif ($info[2] === IMAGETYPE_PNG && !str_starts_with($source, '@') && ($split = $this->splitAlphaPng($source)) !== null) {
                $mask = $this->pdf->Image($split['alpha'], $dx, $top, $dw, $dh, 'PNG', '', '', false, 300, '', true);
                $source = $split['rgb'];
            }
            $this->pdf->Image($source, $dx, $top, $dw, $dh, '', '', '', false, 300, '', false, $mask, 0, false, false, false);
        } catch (\Throwable) {
            $this->pdf->raw('Q');
            return false;
        }
        $this->pdf->raw('Q');
        return true;
    }

    /**
     * An RGBA PNG as two cached files: 8-bit RGB and 8-bit gray alpha (used as soft mask).
     * @return array{rgb:string,alpha:string}|null
     */
    private function splitAlphaPng(string $path): ?array
    {
        static $memo = [];
        $key = md5($path . '|' . filemtime($path) . '|' . filesize($path));
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }
        $dir = base_path('storage/cache/pdf-images');
        $rgb = "{$dir}/{$key}-rgb.png";
        $alpha = "{$dir}/{$key}-alpha.png";
        if (!is_file($rgb) || !is_file($alpha)) {
            $decoded = ImagePrep::decodeAlphaPng((string) file_get_contents($path));
            if ($decoded === null) {
                return $memo[$key] = null;
            }
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($rgb, ImagePrep::encodePng($decoded['width'], $decoded['height'], $decoded['rgb'], false));
            file_put_contents($alpha, ImagePrep::encodePng($decoded['width'], $decoded['height'], $decoded['alpha'], true));
        }
        return $memo[$key] = ['rgb' => $rgb, 'alpha' => $alpha];
    }

    /** Clickable rectangle (x1, y1, x2, y2) in bottom-left coordinates (reportlab linkURL). */
    public function linkURL(string $url, array $rect): void
    {
        [$x1, $y1, $x2, $y2] = $rect;
        $this->pdf->Link($x1, $this->height - $y2, $x2 - $x1, $y2 - $y1, $url);
    }

    public function getPdf(): string
    {
        return $this->pdf->Output('', 'S');
    }

    // ---------------------------------------------------------------- helpers

    private static function n(float $v): string
    {
        $s = rtrim(rtrim(sprintf('%.5F', $v), '0'), '.');
        return ($s === '-0' || $s === '') ? '0' : $s;
    }

    private static function escape(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r']);
    }
}
