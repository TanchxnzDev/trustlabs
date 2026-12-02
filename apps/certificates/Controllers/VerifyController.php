<?php

declare(strict_types=1);

namespace Apps\certificates\Controllers;

use Apps\certificates\Models\Certificate;
use Apps\certificates\Services\CertificateLookup;
use Apps\certificates\Services\CertificatePresenter;
use Apps\public_site\Controllers\PageController;
use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Http\Response;

/**
 * /verify page and GET /api/public/verify/<pk> (old public_verify).
 *
 * The old page also showed two made-up demo certificates (TL2500001 / TL2500002, with
 * Unsplash photos) when the real lookup failed; those are not carried over.
 */
final class VerifyController
{
    public function page(Request $request): Response
    {
        $id = trim((string) ($request->query['id'] ?? ''));
        $context = ['cert_id' => $id, 'searched' => $id !== '', 'result' => null];
        if ($id !== '') {
            $cert = self::find($id);
            if ($cert !== null) {
                $context['result'] = self::view(CertificatePresenter::toArray($cert), $id);
            }
        }
        return PageController::render($request, '@certificates/verify.html.twig', null, $context);
    }

    public function api(Request $request, string $pk): Response
    {
        $cert = self::find($pk);
        if ($cert === null) {
            return new JsonResponse(['status' => 'not_found', 'message' => 'ไม่พบหมายเลขใบรับรองในระบบ'], 404);
        }
        $data = CertificatePresenter::toArray($cert, $request);
        return new JsonResponse(['status' => $data['cert_status'], 'data' => $data]);
    }

    /** Certificate code, numeric id, "TL-" less code, or "<booking id>-<queue no>". Photo reviews have none. */
    public static function find(string $pk): ?Certificate
    {
        $pk = trim($pk);
        $cert = null;
        if (str_contains($pk, '-') && !str_starts_with(strtoupper($pk), 'TL-')) {
            [$bookingId, $queueNo] = explode('-', $pk, 2);
            if (ctype_digit($bookingId)) {
                $cert = Certificate::objects()->filter(['job__booking_id' => (int) $bookingId, 'job__queue_no' => $queueNo])->first();
            }
        }
        $cert ??= CertificateLookup::resolve($pk);
        if ($cert === null || $cert->job->service_package === 'photo_review') {
            return null;
        }
        return $cert;
    }

    /** What the old React page derived from the API data. */
    private static function view(array $d, string $searched): array
    {
        $raw = strtolower((string) ($d['result'] ?: $d['cert_status']));
        $fake = in_array($raw, ['fake', 'unauthentic', 'not_authenticated'], true);
        $inconclusive = in_array($raw, ['inconclusive', 'unable_to_authenticate', 'unable'], true);
        [$type, $label, $title, $desc] = match (true) {
            $fake => ['fake', 'NOT AUTHENTICATED', 'NOT AUTHENTICATED — ไม่ผ่านเกณฑ์การรับรองว่าเป็นของแท้', 'สินค้ารายการนี้ไม่ผ่านเกณฑ์การรับรองความแท้ตามมาตรฐานของแบรนด์และผลการวิเคราะห์ของ TRUST LAB THAILAND'],
            $inconclusive => ['inconclusive', 'UNABLE TO AUTHENTICATE', 'UNABLE TO AUTHENTICATE — ยังสรุปผลจากภาพที่ส่งมาไม่ได้', 'รายละเอียดหรือภาพถ่ายที่ได้รับยังไม่เพียงพอต่อการยืนยันผลความแท้ได้อย่างชัดเจนตามเกณฑ์มาตรฐาน'],
            default => ['authentic', 'AUTHENTIC', 'AUTHENTIC — ประเมินจากภาพว่าเป็นของแท้', 'สินค้ารายการนี้ได้รับการตรวจสอบความแท้โดยผู้เชี่ยวชาญ TRUST LAB THAILAND และมีผลเป็นของแท้ตามมาตรฐาน 100+ Checkpoints'],
        };
        $photos = $d['photos'] !== [] ? $d['photos'] : array_column($d['all_photos'], 'url');
        $main = $photos[0] ?? '/logo-trust-lab.png';
        $id = $d['certificate_id'] ?: $searched;
        return [
            'id' => $id,
            'brand' => $d['brand_name'] ?: 'N/A',
            'model' => $d['model'] ?: 'N/A',
            'category' => $d['category_name'] ?: 'LUXURY ITEM',
            'result' => $label,
            'title' => $title,
            'desc' => $desc,
            'type' => $type,
            'issue' => self::gbDate($d['issue_date']),
            'valid_until' => self::gbDate($d['expire_date']),
            'inspected_by' => $d['expert_name'],
            'main' => $main,
            'details' => $photos !== [] ? $photos : [$main],
            'download' => '/api/certificates/' . rawurlencode($id) . '/pdf',
        ];
    }

    /** toLocaleDateString('en-GB', {day: '2-digit', month: 'short', year: 'numeric'}).toUpperCase() */
    private static function gbDate(?string $ymd): string
    {
        if ($ymd === null || $ymd === '') {
            return '-';
        }
        $dt = new \DateTimeImmutable($ymd);
        $month = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEPT', 'OCT', 'NOV', 'DEC'][(int) $dt->format('n') - 1];
        return $dt->format('d') . ' ' . $month . ' ' . $dt->format('Y');
    }
}
