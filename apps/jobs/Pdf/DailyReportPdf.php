<?php

declare(strict_types=1);

namespace Apps\jobs\Pdf;

use Core\Pdf\Canvas;

/** Daily revenue report (old api/pdf_generator.py generate_daily_report_pdf), line by line on A4. */
final class DailyReportPdf
{
    /** Python f"{x:,.2f}" */
    private static function fmt(float $x): string
    {
        $s = number_format(abs($x), 2, '.', ',');
        return ($x < 0 || ($x === 0.0 && fdiv(1, $x) < 0) ? '-' : '') . $s;
    }

    public static function render(array $stats, string $dateStr, ?\DateTimeInterface $now = null): string
    {
        $now ??= new \DateTimeImmutable('now', local_tz());
        $c = new Canvas(Canvas::A4, 'untitled');
        [$width, $height] = [$c->width, $c->height];

        $c->saveState();
        $c->setStrokeColorRGB(0.85, 0.85, 0.85);
        $c->setLineWidth(0.5);
        $c->rect(25, 25, $width - 50, $height - 50, false, true);
        $c->restoreState();

        $c->saveState();
        $c->setFont('Helvetica-Bold', 18);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawCentredString($width / 2.0, $height - 70, 'TRUST LAB THAILAND');
        $c->setFont('Helvetica', 8);
        $c->setFillColorRGB(0.4, 0.4, 0.4);
        $c->drawCentredString($width / 2.0, $height - 85, 'DAILY REVENUE & PERFORMANCE REPORT');
        $c->restoreState();

        $c->saveState();
        $c->setFont('Helvetica-Bold', 10);
        $c->setFillColorRGB(0.1, 0.1, 0.1);
        $c->drawString(45, $height - 120, "DATE: {$dateStr}");
        $c->setStrokeColorRGB(0.8, 0.8, 0.8);
        $c->setLineWidth(1);
        $c->line(45, $height - 130, $width - 45, $height - 130);
        $c->restoreState();

        $c->saveState();
        $c->setFont('Helvetica-Bold', 12);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(45, $height - 160, '1. WORKLOAD & INSPECTION METRICS');
        $c->restoreState();

        $metrics = [
            ['Total Jobs Received', $stats['total_jobs'] ?? 0],
            ['Completed Inspections', $stats['completed_jobs'] ?? 0],
            ['Authentic Results', $stats['authentic_jobs'] ?? 0],
            ['Counterfeit Results', $stats['fake_jobs'] ?? 0],
            ['Inconclusive Results', $stats['inconclusive_jobs'] ?? 0],
        ];
        $y = $height - 190;
        $c->saveState();
        $c->setFont('Helvetica', 10);
        foreach ($metrics as [$desc, $val]) {
            $c->setFillColorRGB(0.2, 0.2, 0.2);
            $c->drawString(50, $y, $desc);
            $c->drawRightString($width - 55, $y, "{$val} Items");
            $c->setStrokeColorRGB(0.9, 0.9, 0.9);
            $c->setLineWidth(0.5);
            $c->line(50, $y - 8, $width - 50, $y - 8);
            $y -= 25;
        }
        $c->restoreState();

        $y -= 15;
        $c->saveState();
        $c->setFont('Helvetica-Bold', 12);
        $c->setFillColorRGB(0.08, 0.08, 0.08);
        $c->drawString(45, $y, '2. REVENUE BREAKDOWN BY PAYMENT METHOD');
        $c->restoreState();

        $y -= 30;
        $payments = [
            ['Cash', (float) ($stats['revenue_cash'] ?? 0)],
            ['Bank Transfer', (float) ($stats['revenue_transfer'] ?? 0)],
            ['Credit Card', (float) ($stats['revenue_card'] ?? 0)],
            ['PromptPay QR', (float) ($stats['revenue_promptpay'] ?? 0)],
            ['Member Credit', (float) ($stats['revenue_member'] ?? 0)],
            ['Refunds Paid Out', -(float) ($stats['refunds'] ?? 0)],
        ];
        $c->saveState();
        $c->setFont('Helvetica', 10);
        foreach ($payments as [$method, $amt]) {
            $c->setFillColorRGB(0.2, 0.2, 0.2);
            $c->drawString(50, $y, $method);
            $c->drawRightString($width - 55, $y, 'THB ' . self::fmt($amt));
            $c->setStrokeColorRGB(0.9, 0.9, 0.9);
            $c->setLineWidth(0.5);
            $c->line(50, $y - 8, $width - 50, $y - 8);
            $y -= 25;
        }
        $c->setFont('Helvetica-Bold', 11);
        $c->setFillColorRGB(0.0, 0.0, 0.0);
        $c->drawString(50, $y, 'Net Service Payments');
        $c->drawRightString($width - 55, $y, 'THB ' . self::fmt((float) ($stats['total_revenue'] ?? 0)));
        $c->setStrokeColorRGB(0.1, 0.1, 0.1);
        $c->setLineWidth(1);
        $c->line(45, $y - 8, $width - 45, $y - 8);
        $y -= 40;
        $c->restoreState();

        $c->saveState();
        $c->setFont('Helvetica', 8);
        $c->setFillColorRGB(0.5, 0.5, 0.5);
        $c->drawString(45, $y, 'This daily report summary was auto-compiled from SQL database transactions.');
        $c->drawRightString($width - 45, $y, 'Generated At: ' . $now->format('d/m/Y H:i'));
        $y -= 80;
        $c->setStrokeColorRGB(0.7, 0.7, 0.7);
        $c->setLineWidth(0.5);
        $c->line(45, $y, 195, $y);
        $c->line($width - 195, $y, $width - 45, $y);
        $c->setFont('Helvetica', 9);
        $c->setFillColorRGB(0.3, 0.3, 0.3);
        $c->drawCentredString(120, $y - 15, 'Reported By (Staff)');
        $c->drawCentredString($width - 120, $y - 15, 'Verified By (Manager)');
        $c->restoreState();
        return $c->getPdf();
    }
}
