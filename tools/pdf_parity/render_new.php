<?php

declare(strict_types=1);

/*
 * Render certificate PDFs with the NEW PHP code from the same JSON cases.
 *   php tools/pdf_parity/render_new.php <cases.json> <out_dir>
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Apps\certificates\Pdf\CertificateData;
use Apps\certificates\Pdf\CertificatePdf;
use Apps\certificates\Pdf\PhotoData;

Core\App::boot();

[$_, $casesFile, $outDir] = $argv + [null, null, null];
if ($casesFile === null || $outDir === null) {
    fwrite(STDERR, "Usage: render_new.php <cases.json> <out_dir>\n");
    exit(1);
}
$data = json_decode((string) file_get_contents($casesFile), true, 512, JSON_THROW_ON_ERROR);
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}
$utc = new DateTimeZone('UTC');
$pdf = new CertificatePdf(
    $data['public_site_url'],
    base_path('resources/images/logo-trust-lab.png'),
    base_path('resources/fonts/Garuda-Bold.ttf'),
);
$now = (new DateTimeImmutable($data['now']))->setTimezone($utc);

foreach ($data['cases'] as $case) {
    $job = $case['job'];
    $cert = new CertificateData(
        $case['id'],
        $case['cert_code'],
        $case['cert_status'],
        (new DateTimeImmutable($case['created_at']))->setTimezone($utc),
        $case['expires_at'] ? (new DateTimeImmutable($case['expires_at']))->setTimezone($utc) : null,
        $case['validity_days'],
        $case['selected_photos'] ?? [],
        $job['result'],
        (string) $job['category'],
        (string) $job['brand'],
        (string) $job['model'],
        $job['serial_number'],
        $job['service_package'],
        array_map(fn (array $p) => new PhotoData($p['id'], $p['photo_type'], $p['path']), $case['photos']),
    );
    file_put_contents("{$outDir}/{$case['name']}.pdf", $pdf->render($cert, $now));
    echo "rendered {$case['name']}\n";
}
