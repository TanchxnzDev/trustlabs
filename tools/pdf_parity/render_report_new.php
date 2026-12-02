<?php
// Render the daily report PDF with the NEW code from the cases of render_report.py.
//   php tools/pdf_parity/render_report_new.php <cases.json> <out_dir>
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
[, $casesFile, $out] = $argv;
@mkdir($out, 0775, true);
$now = new DateTimeImmutable('2026-12-02 10:00:00');
foreach (json_decode((string) file_get_contents($casesFile), true) as $case) {
    file_put_contents("{$out}/{$case['name']}.pdf", \Apps\jobs\Pdf\DailyReportPdf::render($case['stats'], $case['date'], $now));
    echo "ok {$case['name']}\n";
}
