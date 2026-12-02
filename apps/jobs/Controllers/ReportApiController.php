<?php

declare(strict_types=1);

namespace Apps\jobs\Controllers;

use Apps\accounts\Support\Perm;
use Apps\jobs\Pdf\DailyReportPdf;
use Apps\jobs\Services\DailyReport;
use Core\Http\FileResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** GET reports/daily and reports/daily/pdf (staff): ?date_from=&date_to= or ?month=YYYY-MM. */
final class ReportApiController
{
    public function daily(Request $r): array
    {
        if (!Perm::isStaff($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        [$start, $end] = DailyReport::period($r);
        return ['date' => DailyReport::label($start, $end), 'date_from' => $start, 'date_to' => $end, 'stats' => DailyReport::stats($start, $end)];
    }

    public function pdf(Request $r): Response
    {
        if (!Perm::isStaff($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        [$start, $end] = DailyReport::period($r);
        $bytes = DailyReportPdf::render(DailyReport::stats($start, $end), DailyReport::label($start, $end));
        return FileResponse::fromString($bytes, 'application/pdf', "report-{$start}-{$end}.pdf", inline: false);
    }
}
