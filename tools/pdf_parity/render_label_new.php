<?php
// Render return labels with the NEW code from the same cases.json as render_label_reference.py.
//   php tools/pdf_parity/render_label_new.php <cases.json> <out_dir>
require __DIR__ . '/../../vendor/autoload.php';
\Core\App::boot();
[, $casesFile, $out] = $argv;
@mkdir($out, 0775, true);
foreach (json_decode((string) file_get_contents($casesFile), true) as $case) {
    $b = $case['booking'];
    $s = static fn ($v) => $v === null ? 'None' : (string) $v;
    $lines = [
        "ส่งคืน / RETURN — JOB {$case['job_id']}",
        $s($b['return_address_name']), $s($b['return_phone']), $s($b['return_address_detail']),
        $s($b['return_subdistrict']) . ' ' . $s($b['return_district']),
        $s($b['return_province']) . ' ' . $s($b['return_postal_code']),
        'Tracking: ' . (($case['tracking_number'] ?? '') ?: '-'),
    ];
    file_put_contents("{$out}/{$case['name']}.pdf", \Apps\jobs\Pdf\ReturnLabelPdf::renderLines($lines));
    echo "ok {$case['name']}\n";
}
