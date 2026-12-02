<?php

declare(strict_types=1);

namespace Tests\Apps;

use Apps\accounts\Models\Branch;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\catalog\Models\ServiceType;
use Apps\certificates\Controllers\CertificatePdfController;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Pdf\CertificateData;
use Apps\certificates\Pdf\CertificatePdf;
use Apps\certificates\Pdf\PhotoData;
use Apps\certificates\Services\CertificateLookup;
use Apps\customers\Models\Customer;
use Apps\jobs\Models\Job;
use Core\Http\FileResponse;
use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Pdf\Canvas;
use Core\Pdf\ImagePrep;
use Core\Support\QrCode;
use Tests\TestCase;

/**
 * Pixel parity with the old ReportLab output is checked by tools/pdf_parity (needs Python);
 * these tests pin the pieces that make that parity possible.
 */
final class CertificatePdfTest extends TestCase
{
    public function testQrMatchesPythonQrcodeModuleForModule(): void
    {
        $ref = json_decode((string) file_get_contents(dirname(__DIR__) . '/Fixtures/qr_reference.json'), true);
        foreach ($ref['matrices'] as $url => $rows) {
            $php = array_map(fn (array $r) => implode('', array_map(fn (bool $b) => $b ? '1' : '0', $r)), QrCode::matrix($url));
            $this->assertSame($rows, $php, $url);
        }
    }

    public function testParagraphWrapsLikeReportLab(): void
    {
        $c = new Canvas();
        $lines = $c->wrapWords('• ' . CertificatePdf::IMPORTANT_NOTICE[4], Canvas::A4[0] - 96, 'Helvetica', 5.1);
        // ReportLab allows 0.05 space-width of overflow per word, so "for" stays on line 1.
        $this->assertCount(2, $lines);
        $this->assertStringEndsWith('specifically prepared for', $lines[0]);
        $this->assertSame('litigation, court proceedings, criminal investigations, or other legal proceedings.', $lines[1]);
    }

    public function testJpegIccProfileIsDropped(): void
    {
        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        $icc = "\xFF\xE2" . pack('n', 2 + 12 + 4) . "ICC_PROFILE\0" . "\x01\x01ab";
        $withIcc = substr($jpeg, 0, 2) . $icc . substr($jpeg, 2);
        $stripped = ImagePrep::jpegWithoutIcc($withIcc);
        $this->assertSame($jpeg, $stripped);
        $this->assertNotFalse(getimagesizefromstring($stripped));
    }

    public function testRendersAllVariantsAsPdf(): void
    {
        $dir = sys_get_temp_dir() . '/tl-cert-' . bin2hex(random_bytes(3));
        mkdir($dir);
        $photo = $dir . '/a.jpg';
        imagejpeg(imagecreatetruecolor(40, 30), $photo);
        $pdf = CertificatePdf::fromSettings();
        foreach (['authentic' => 'authentic', 'revoked' => 'authentic', 'expired' => 'fake', 'unauthentic' => 'inconclusive'] as $status => $result) {
            $data = new CertificateData(
                7, 'TL-TEST0001', $status, new \DateTimeImmutable('2026-11-13 02:00:00', new \DateTimeZone('UTC')),
                null, 15, [2, 1], $result, 'Bag', 'Hermès', 'Birkin 25 สีดำ', "\u{0E4B}SN1", 'cert_15d',
                [new PhotoData(1, 'staff', $photo), new PhotoData(2, 'customer', $dir . '/missing.jpg')],
            );
            $bytes = $pdf->render($data, new \DateTimeImmutable('2026-12-01', new \DateTimeZone('UTC')));
            $this->assertStringStartsWith('%PDF-', $bytes, $status);
            $this->assertStringNotContainsString('Powered by TCPDF', $bytes);
            $this->assertGreaterThan(20_000, strlen($bytes));
        }
    }

    public function testLookupAndEndpoint(): void
    {
        $branch = Branch::create(['name' => 'Main']);
        $customer = Customer::create(['full_name' => 'ลูกค้า', 'phone_number' => '0890000001']);
        $type = ServiceType::create(['service_name' => 'Auth-T', 'description' => '', 'price_note' => '']);
        $booking = Booking::create(['customer' => $customer, 'branch' => $branch, 'booking_date' => '2026-11-13', 'booking_time' => '10:00', 'service_type' => $type]);
        BookingPhoto::create(['booking' => $booking, 'photo' => 'booking_photos/none.jpg']);
        $mk = fn (string $pkg, ?string $code) => Certificate::create([
            'job' => Job::create([
                'booking' => $pkg === 'cert_90d' ? $booking : null, 'customer' => $customer, 'category' => 'Bag', 'brand' => 'Chanel',
                'model' => 'Classic', 'color' => 'Black', 'queue_no' => 'A1', 'payment_method' => 'cash', 'price' => '1500',
                'service_package' => $pkg, 'result' => 'authentic',
            ]),
            'cert_code' => $code,
        ]);
        $cert = $mk('cert_90d', 'TL-ABCD1234');
        $photo = $mk('photo_review', 'TL-PHOTO0001');

        $this->assertSame($cert->pk, CertificateLookup::resolve(' tl-abcd1234 ')?->pk);
        $this->assertSame($cert->pk, CertificateLookup::resolve('ABCD1234')?->pk);
        $this->assertSame($cert->pk, CertificateLookup::resolve((string) $cert->pk)?->pk);
        $this->assertNull(CertificateLookup::resolve('nope'));

        $ctl = new CertificatePdfController();
        $ok = $ctl->show(Request::create('GET', '/api/certificates/TL-ABCD1234/pdf'), 'TL-ABCD1234');
        $this->assertInstanceOf(FileResponse::class, $ok);
        $this->assertSame('application/pdf', $ok->getHeader('Content-Type'));
        $this->assertStringStartsWith('inline; filename="certificate_TL-ABCD1234.pdf"', (string) $ok->getHeader('Content-Disposition'));

        $missing = $ctl->show(Request::create('GET', '/'), 'nope');
        $this->assertInstanceOf(JsonResponse::class, $missing);
        $this->assertSame(404, $missing->status);
        $this->assertSame(['error' => 'ไม่พบหมายเลขใบรับรอง nope ในระบบ หรือยังไม่ได้ออกใบรับรอง'], $missing->data);

        $this->assertSame(404, $ctl->show(Request::create('GET', '/'), 'TL-PHOTO0001')->status, 'photo review has no certificate PDF');
        unset($photo);
    }
}
