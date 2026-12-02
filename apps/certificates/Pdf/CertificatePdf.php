<?php

declare(strict_types=1);

namespace Apps\certificates\Pdf;

use Core\Pdf\Canvas;
use Core\Support\QrCode;
use DateTimeImmutable;

/**
 * Certificate of Authenticity, a line-by-line port of the old api/pdf_generator.py
 * generate_certificate_pdf() (ReportLab). Coordinates, sizes and colours are unchanged.
 *
 * One deliberate change (decision D3): the Thai line on the REVOKED overlay is drawn with the
 * Garuda font. The old code used Helvetica, which has no Thai glyphs, so it printed boxes.
 *
 * Input is a plain CertificateData object so the same code can be fed from the database or tests.
 */
final class CertificatePdf
{
    private const FONT_REGULAR = 'Helvetica';
    private const FONT_BOLD = 'Helvetica-Bold';

    public const IMPORTANT_NOTICE = [
        'This result is based on visual examination and, where applicable, laboratory inspection, using the data and reference standards reasonably available as of the date of inspection.',
        'The inspection and its results do not guarantee the identification or detection of all modifications, repairs, replaced parts, restorations, or other alterations to the item.',
        'This certificate reflects TRUST LAB THAILAND’s independent professional assessment based solely on the condition of the item presented for inspection, the inspection methods applied, and the reference information reasonably available at the time of inspection.',
        'This certificate does not constitute a legal determination that the item is counterfeit, infringes any trademark or other intellectual property right, or is associated with any unlawful activity. Unless expressly stated otherwise, the assessment is independent and does not constitute authentication, authorization, approval, or endorsement by the relevant brand or trademark owner.',
        'This certificate is issued solely in connection with TRUST LAB THAILAND’s authentication services. It is not prepared or issued as an expert witness report, forensic report, or legal opinion, nor is it specifically prepared for litigation, court proceedings, criminal investigations, or other legal proceedings.',
        'The issuance of this certificate does not constitute an agreement or undertaking by TRUST LAB THAILAND, its directors, employees, examiners, or consultants to appear as a witness, provide expert testimony, prepare an expert report, or otherwise participate in any dispute, investigation, or legal proceeding. Any such service, if accepted, shall be subject to a separate written agreement with TRUST LAB THAILAND.',
    ];

    private const CATEGORY_NAMES = [
        'Bag' => 'Luxury Handbag',
        'Watch' => 'Luxury Timepiece',
        'Clothes' => 'Luxury Garment',
        'Shoes' => 'Luxury Footwear',
        'Accessories' => 'Luxury Accessories',
    ];

    public function __construct(
        private readonly string $publicSiteUrl,
        private readonly string $logoPath,
        private readonly string $thaiBoldFont,
    ) {
    }

    public static function fromSettings(): self
    {
        return new self(
            (string) settings('PUBLIC_SITE_URL', 'https://www.trustlabthailand.com'),
            base_path('resources/images/logo-trust-lab.png'),
            base_path('resources/fonts/Garuda-Bold.ttf'),
        );
    }

    public function render(CertificateData $cert, ?DateTimeImmutable $now = null): string
    {
        $now ??= now();
        $c = new Canvas(Canvas::A4, 'Certificate ' . ($cert->certCode ?? $cert->id));
        $c->setUnicodeFallback(dirname($this->thaiBoldFont) . '/Garuda.ttf', $this->thaiBoldFont);
        $width = $c->width;
        $height = $c->height;

        // 1. Outer border
        $c->saveState();
        $c->setStrokeColorRGB(0.85, 0.85, 0.85);
        $c->setLineWidth(0.5);
        $c->rect(20, 20, $width - 40, $height - 40, false, true);
        $c->restoreState();

        // 1.5 Background watermark pattern (certificate id grid)
        $c->saveState();
        $c->setFillColorRGB(0.975, 0.975, 0.975);
        $c->setFont(self::FONT_BOLD, 7);
        $c->rotate(25);
        $watermark = $cert->certCode ?: 'TRUST LAB';
        for ($y = -300; $y < 1000; $y += 32) {
            for ($x = -300; $x < 1000; $x += 110) {
                $c->drawString($x, $y, $watermark);
            }
        }
        $c->restoreState();

        // Giant status watermark for revoked / expired
        if ($cert->status === 'revoked') {
            $c->saveState();
            $c->setFillColorRGB(0.99, 0.93, 0.93);
            $c->setFont(self::FONT_BOLD, 42);
            $c->translate($width / 2.0, $height / 2.0);
            $c->rotate(35);
            $c->drawCentredString(0, 0, 'REVOKED / CANCELLED');
            $c->restoreState();
        } elseif ($cert->status === 'expired' || ($cert->expiresAt !== null && $now >= $cert->expiresAt)) {
            $c->saveState();
            $c->setFillColorRGB(0.99, 0.96, 0.91);
            $c->setFont(self::FONT_BOLD, 42);
            $c->translate($width / 2.0, $height / 2.0);
            $c->rotate(35);
            $c->drawCentredString(0, 0, 'EXPIRED');
            $c->restoreState();
        }

        // 2. Header logo and slogan
        $c->saveState();
        $c->setFont(self::FONT_BOLD, 18);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        if (is_file($this->logoPath)) {
            $c->drawImage($this->logoPath, $width / 2 - 32, $height - 74, 64, 54, true);
        }
        $c->setFont(self::FONT_REGULAR, 6);
        $c->setFillColorRGB(0.5, 0.5, 0.5);
        $c->drawCentredString($width / 2.0, $height - 82, 'VERIFY   ·   INSPECT   ·   ASSURE');
        $c->setStrokeColorRGB(0.9, 0.9, 0.9);
        $c->setLineWidth(0.5);
        $c->line(40, $height - 92, $width - 40, $height - 92);
        $c->restoreState();

        // 3. Main title
        $c->saveState();
        $c->setFont(self::FONT_BOLD, 22);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawCentredString($width / 2.0, $height - 122, 'CERTIFICATE');
        $c->setFont(self::FONT_BOLD, 14);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawCentredString($width / 2.0, $height - 138, 'OF AUTHENTICITY');
        $c->setFont(self::FONT_BOLD, 5.5);
        $c->setFillColorRGB(0.5, 0.5, 0.5);
        $c->drawCentredString($width / 2.0, $height - 148, 'PROFESSIONAL LUXURY AUTHENTICATION LABORATORY');
        $c->restoreState();

        // Selected photos (fallback: first 3 staff photos, else first 3 photos)
        [$main, $sub1, $sub2] = array_pad($this->selectedPhotos($cert), 3, null);

        // 4. Left column: result and product images
        $isAuthentic = $cert->result === 'authentic';
        $resultLabel = $isAuthentic ? 'AUTHENTIC' : ($cert->result === 'fake' ? 'NOT AUTHENTICATED' : 'UNABLE TO AUTHENTICATE');

        $c->saveState();
        if ($isAuthentic) {
            $c->setFillColorRGB(0.06, 0.46, 0.25);
            $c->circle(50, $height - 175, 8, true, false);
            $c->setStrokeColorRGB(1.0, 1.0, 1.0);
            $c->setLineWidth(1.5);
            $c->polyline([[47, $height - 176], [49.5, $height - 179.5], [54, $height - 172.5]]);
            $c->setFont(self::FONT_BOLD, 12.5);
            $c->drawString(64, $height - 179, 'AUTHENTIC');
        } else {
            $c->setFillColorRGB(0.85, 0.15, 0.15);
            $c->circle(50, $height - 175, 8, true, false);
            $c->setStrokeColorRGB(1.0, 1.0, 1.0);
            $c->setLineWidth(1.5);
            $c->line(46, $height - 179, 54, $height - 171);
            $c->line(46, $height - 171, 54, $height - 179);
            $c->setFont(self::FONT_BOLD, 10);
            $c->drawString(64, $height - 179, $resultLabel);
        }
        $c->restoreState();

        $this->drawSafeImage($c, $main, 40, $height - 370, 240, 180);

        if (!$isAuthentic) {
            $c->saveState();
            $c->setFillColorRGB(0.85, 0.15, 0.15);
            $c->setFillAlpha(0.2);
            $c->setFont(self::FONT_BOLD, 16);
            $c->translate(160, $height - 280);
            $c->rotate(-25);
            $c->drawCentredString(0, 0, $resultLabel);
            $c->restoreState();
        }

        $this->drawSafeImage($c, $sub1, 40, $height - 465, 115, 85);
        $this->drawSafeImage($c, $sub2, 165, $height - 465, 115, 85);

        // 5. Right column: specifications
        $category = self::CATEGORY_NAMES[$cert->category] ?? ($cert->category !== '' ? $cert->category : 'Luxury Handbag');
        $issueDate = strtoupper(localtime_of($cert->createdAt)->format('d M Y'));
        $serial = ($cert->serialNumber !== null && $cert->serialNumber !== '') ? $cert->serialNumber : '-';
        $code = $cert->certCode ?: 'TL-' . $cert->id;

        $startY = $height - 175;
        $lineH = 24;
        $fields = [
            ['CERTIFICATE ID', $code],
            ['BRAND', mb_strtoupper($cert->brand)],
            ['MODEL', mb_strtoupper($cert->model)],
            ['SERIAL NUMBER', mb_strtoupper($serial)],
            ['CATEGORY', mb_strtoupper($category)],
            ['INSPECTION DATE', $issueDate],
        ];
        $c->saveState();
        foreach ($fields as $i => [$label, $value]) {
            $y = $startY - ($i * $lineH);
            $c->setFont(self::FONT_BOLD, 6);
            $c->setFillColorRGB(0.55, 0.55, 0.55);
            $c->drawString(305, $y, $label);
            $c->setFont(self::FONT_BOLD, 8.5);
            $c->setFillColorRGB(0.08, 0.08, 0.08);
            $c->drawString(305, $y - 9, $value);
            $c->setStrokeColorRGB(0.92, 0.92, 0.92);
            $c->setLineWidth(0.5);
            $c->line(305, $y - 12, $width - 40, $y - 12);
        }
        $c->restoreState();

        // "VERIFY ONLINE" block
        $verifyY = $height - 465;
        $verifyH = 135;
        $verifyW = $width - 40 - 305;
        $c->saveState();
        $c->setFillColorRGB(0.97, 0.97, 0.97);
        $c->rect(305, $verifyY, $verifyW, $verifyH, true, false);

        $qrPng = '@' . QrCode::png($this->publicSiteUrl . '/verify?id=' . ($cert->certCode ?: $cert->id));
        $c->drawImage($qrPng, 315, $verifyY + 12, 82, 82);

        $c->setFont(self::FONT_BOLD, 8.5);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(410, $verifyY + 88, 'VERIFY ONLINE');
        $c->setFont(self::FONT_REGULAR, 5.5);
        $c->setFillColorRGB(0.45, 0.45, 0.45);
        $c->drawString(410, $verifyY + 78, 'SCAN QR CODE TO VERIFY');
        $c->drawString(410, $verifyY + 55, 'OR VISIT');
        $c->setFont(self::FONT_BOLD, 7);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(410, $verifyY + 46, 'www.trustlabthailand.com/verify');

        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->rect(410, $verifyY + 18, 125, 18, true, false);
        $c->setFont(self::FONT_BOLD, 7.5);
        $c->setFillColorRGB(1.0, 1.0, 1.0);
        $c->drawCentredString(410 + 62.5, $verifyY + 24, $code);
        $c->restoreState();

        // 6. Validity cards
        $cardsY = $height - 565;
        $c->saveState();
        $pkg = $cert->servicePackage ?? '';
        $valDays = $cert->validityDays ?: 90;
        if ($valDays === 90 || (!$cert->validityDays && !str_contains($pkg, '15'))) {
            $valTitle = 'VALID FOR 3 MONTHS';
            $valSub = 'This certificate is valid for 3 months from the inspection date.';
        } else {
            $valTitle = "VALID FOR {$valDays} DAYS";
            $valSub = "This certificate is valid for {$valDays} days from the inspection date.";
        }
        $expire = $cert->expiresAt !== null
            ? localtime_of($cert->expiresAt)
            : localtime_of($cert->createdAt)->setTime(0, 0)->modify("+{$valDays} days");
        $expiryDate = strtoupper($expire->format('d M Y'));

        $c->setFillColorRGB(0.98, 0.98, 0.98);
        $c->rect(40, $cardsY, 240, 68, true, false);
        $c->setStrokeColorRGB(0.9, 0.9, 0.9);
        $c->setLineWidth(0.5);
        $c->rect(40, $cardsY, 240, 68, false, true);
        $c->setFont(self::FONT_BOLD, 8.5);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(55, $cardsY + 44, $valTitle);
        $c->setFont(self::FONT_REGULAR, 6.5);
        $c->setFillColorRGB(0.45, 0.45, 0.45);
        $c->drawString(55, $cardsY + 26, $valSub);

        $c->setFillColorRGB(0.98, 0.98, 0.98);
        $c->rect(315, $cardsY, 240, 68, true, false);
        $c->setStrokeColorRGB(0.9, 0.9, 0.9);
        $c->setLineWidth(0.5);
        $c->rect(315, $cardsY, 240, 68, false, true);
        $c->setFont(self::FONT_BOLD, 6.5);
        $c->setFillColorRGB(0.5, 0.5, 0.5);
        $c->drawString(330, $cardsY + 48, 'VALID UNTIL');
        $c->setFont(self::FONT_BOLD, 13.5);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(330, $cardsY + 30, $expiryDate);
        $c->setFont(self::FONT_REGULAR, 5.5);
        $c->setFillColorRGB(0.5, 0.5, 0.5);
        $c->drawString(330, $cardsY + 17, '(ONLINE VERIFICATION)');
        $c->restoreState();

        // 7. Important notice
        $noticeY = 62;
        $noticeH = $cardsY - 12 - $noticeY;
        $c->saveState();
        $c->setFillColorRGB(0.985, 0.985, 0.985);
        $c->rect(40, $noticeY, $width - 80, $noticeH, true, false);
        $c->setStrokeColorRGB(0.90, 0.90, 0.90);
        $c->setLineWidth(0.5);
        $c->rect(40, $noticeY, $width - 80, $noticeH, false, true);
        $c->setFont(self::FONT_BOLD, 6.5);
        $c->setFillColorRGB(0.15, 0.15, 0.15);
        $c->drawString(48, $noticeY + $noticeH - 12, 'IMPORTANT NOTICE');
        $curY = $noticeY + $noticeH - 22;
        foreach (self::IMPORTANT_NOTICE as $item) {
            $h = $c->drawParagraph('• ' . $item, 48, $curY, $width - 96, self::FONT_REGULAR, 5.1, 6.6, '#383838');
            $curY -= ($h + 3.2);
        }
        $c->restoreState();

        // Footer links
        $c->setFont(self::FONT_REGULAR, 6);
        $c->setFillColorRGB(0.2, 0.2, 0.2);
        $c->drawString(40, 36, 'www.trustlabthailand.com');
        $c->linkURL('https://www.trustlabthailand.com', [40, 30, 170, 46]);
        $c->drawString(200, 36, 'IG : trustlab.thailand');
        $c->linkURL('https://instagram.com/trustlab.thailand', [200, 30, 310, 46]);
        $c->drawString(340, 36, 'Line: @trustlab');
        $c->linkURL('https://line.me/R/ti/p/@trustlab', [340, 30, 430, 46]);

        $c->setFont(self::FONT_REGULAR, 5.5);
        $c->drawRightString($width - 80, 42, 'SCAN TO VERIFY');
        $c->drawImage($qrPng, $width - 70, 32, 30, 30);

        // 9. Revoked overlay
        if ($cert->status === 'revoked') {
            $c->saveState();
            $c->setFillColorRGB(0.85, 0.15, 0.15);
            $c->setFillAlpha(0.18);
            $c->setFont('Helvetica-Bold', 54);
            $c->translate($width / 2.0, $height / 2.0);
            $c->rotate(35);
            $c->drawCentredString(0, 30, 'REVOKED / CANCELLED');
            // Thai falls back to Garuda Bold (the old Helvetica-only code printed boxes here).
            $c->drawCentredString(0, -30, 'ใบรับรองนี้ถูกยกเลิกแล้ว');
            $c->restoreState();
        }

        return $c->getPdf();
    }

    /** @return list<?PhotoData> */
    private function selectedPhotos(CertificateData $cert): array
    {
        $photos = $cert->photos;
        $ids = $cert->selectedPhotoIds;
        if ($ids === []) {
            $fallback = array_slice(array_values(array_filter($photos, fn (PhotoData $p) => $p->type === 'staff')), 0, 3);
            if ($fallback === []) {
                $fallback = array_slice($photos, 0, 3);
            }
            $ids = array_map(fn (PhotoData $p) => $p->id, $fallback);
        }
        $byId = [];
        foreach ($photos as $p) {
            $byId[$p->id] = $p;
        }
        $out = [];
        foreach ($ids as $id) {
            // Python compared with "in" on int keys: only integer ids can match.
            if (is_int($id) && isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }
        return $out;
    }

    /** Photo, or the light grey "NO IMAGE" placeholder when it is missing or unreadable. */
    private function drawSafeImage(Canvas $c, ?PhotoData $photo, float $x, float $y, float $w, float $h): void
    {
        if ($photo !== null && $photo->path !== null && is_file($photo->path) && $c->drawImage($photo->path, $x, $y, $w, $h, true)) {
            $c->saveState();
            $c->setStrokeColorRGB(0.88, 0.88, 0.88);
            $c->setLineWidth(0.5);
            $c->rect($x, $y, $w, $h, false, true);
            $c->restoreState();
            return;
        }
        $c->saveState();
        $c->setFillColorRGB(0.97, 0.97, 0.97);
        $c->rect($x, $y, $w, $h, true, false);
        $c->setFillColorRGB(0.65, 0.65, 0.65);
        $c->setFont(self::FONT_REGULAR, 7);
        $c->drawCentredString($x + $w / 2.0, $y + $h / 2.0 - 2, 'NO IMAGE');
        $c->restoreState();
    }
}
