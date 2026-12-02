<?php

declare(strict_types=1);

namespace Apps\certificates\Controllers;

use Apps\certificates\Pdf\CertificateData;
use Apps\certificates\Pdf\CertificatePdf;
use Apps\certificates\Services\CertificateLookup;
use Core\Http\FileResponse;
use Core\Http\JsonResponse;
use Core\Http\Kernel;
use Core\Http\Request;
use Core\Http\Response;

/**
 * GET /api/certificates/<pk>/pdf: public certificate PDF, shown inline.
 * Same URL, rules and messages as the old Next.js proxy + Django certificate_pdf_view.
 */
final class CertificatePdfController
{
    public function show(Request $request, string $pk): Response
    {
        $cert = CertificateLookup::resolve($pk);
        if ($cert === null || $cert->job->service_package === 'photo_review') {
            return new JsonResponse(['error' => "ไม่พบหมายเลขใบรับรอง {$pk} ในระบบ หรือยังไม่ได้ออกใบรับรอง"], 404);
        }
        try {
            $bytes = CertificatePdf::fromSettings()->render(CertificateData::fromModel($cert));
        } catch (\Throwable $e) {
            Kernel::log($e, $request);
            return new JsonResponse(['error' => 'ไม่สามารถสร้างไฟล์ PDF ได้ในขณะนี้'], 500);
        }
        $response = FileResponse::fromString($bytes, 'application/pdf', "certificate_{$pk}.pdf");
        $response->setHeader('Cache-Control', 'public, max-age=3600');
        return $response;
    }
}
