<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\bookings\Documents\InvoicePreview;
use PHPUnit\Framework\TestCase;

/** Expected strings come from running the old views.num_to_thai_baht / public_invoice_preview. */
final class InvoicePreviewTest extends TestCase
{
    public function testBahtTextMatchesOldFunction(): void
    {
        $expected = [
            '0' => '(ศูนย์บาทถ้วน)', '1' => '(หนึ่งบาทถ้วน)', '11' => '(สิบเอ็ดบาทถ้วน)', '21' => '(ยี่สิบเอ็ดบาทถ้วน)',
            '101' => '(หนึ่งร้อยเอ็ดบาทถ้วน)', '1070' => '(หนึ่งพันเจ็ดสิบบาทถ้วน)',
            '2749.5' => '(สองพันเจ็ดร้อยสี่สิบเก้าบาทห้าสิบสตางค์)', '3100' => '(สามพันหนึ่งร้อยบาทถ้วน)',
            '12345.67' => '(หนึ่งหมื่นสองพันสามร้อยสี่สิบห้าบาทหกสิบเจ็ดสตางค์)', '1000000' => '(หนึ่งล้านบาทถ้วน)',
            '21000011' => '(ยี่สิบเอ็ดล้านสิบเอ็ดบาทถ้วน)', '0.01' => '(ศูนย์บาทหนึ่งสตางค์)', '0.25' => '(ศูนย์บาทยี่สิบห้าสตางค์)',
            '999999.99' => '(เก้าแสนเก้าหมื่นเก้าพันเก้าร้อยเก้าสิบเก้าบาทเก้าสิบเก้าสตางค์)', '-500' => '(ลบห้าร้อยบาทถ้วน)',
            '1234567891.11' => '(หนึ่งพันสองร้อยสามสิบสี่ล้านห้าแสนหกหมื่นเจ็ดพันแปดร้อยเก้าสิบเอ็ดบาทสิบเอ็ดสตางค์)',
        ];
        foreach ($expected as $amount => $text) {
            $this->assertSame($text, InvoicePreview::bahtText((float) $amount), (string) $amount);
        }
    }

    public function testTotalsAndDocumentNumbers(): void
    {
        $ctx = InvoicePreview::context(['totalCost' => 2749.5, 'discount' => 250.5, 'jobId' => 'TL2612-B-0042', 'items' => []],
            new \DateTimeImmutable('2026-12-01 14:30', local_tz()));
        $this->assertSame('3,000.00', $ctx['subtotal']);
        $this->assertSame('179.87', $ctx['vat']);
        $this->assertSame('2,569.63', $ctx['before_vat']);
        $this->assertSame('INV-2612-0042', $ctx['inv_no']);
        $this->assertSame('RC-2612-0042', $ctx['rc_no']);
        $this->assertSame('QT20261201', $ctx['ref_qt']);
        $this->assertSame('-', $ctx['note']);
    }
}
