<?php

declare(strict_types=1);

/*
 * Exports certificate test cases (real imported data + a few variations) to JSON, so the old
 * Python generator and the new PHP generator render exactly the same input.
 *
 *   php tools/pdf_parity/export_cases.php <out.json>
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Apps\bookings\Models\BookingPhoto;
use Apps\certificates\Models\Certificate;

Core\App::boot();

$out = $argv[1] ?? throw new InvalidArgumentException('Usage: export_cases.php <out.json>');
$media = (string) settings('MEDIA_ROOT');

$case = static function (int $id, array $override = [], array $jobOverride = []) use ($media): array {
    $c = Certificate::objects()->get(['pk' => $id]);
    $j = $c->job;
    $photos = [];
    if ($j->booking_id !== null) {
        foreach (BookingPhoto::objects()->filter(['booking_id' => $j->booking_id])->orderBy('id') as $p) {
            $path = $media . '/' . $p->photo;
            $photos[] = ['id' => $p->id, 'photo_type' => $p->photo_type, 'path' => is_file($path) ? realpath($path) : null];
        }
    }
    return array_replace_recursive([
        'id' => $c->id,
        'cert_code' => $c->cert_code,
        'cert_status' => $c->cert_status,
        'created_at' => $c->created_at->format(DATE_ATOM),
        'expires_at' => $c->expires_at?->format(DATE_ATOM),
        'validity_days' => $c->validity_days,
        'selected_photos' => $c->selected_photos,
        'job' => [
            'result' => $j->result,
            'category' => $j->category,
            'brand' => $j->brand,
            'model' => $j->model,
            'serial_number' => $j->serial_number,
            'service_package' => $j->service_package,
            'has_booking' => $j->booking_id !== null,
        ],
        'photos' => $photos,
    ], $override, $jobOverride === [] ? [] : ['job' => $jobOverride]);
};

$cases = [
    'authentic_90d' => $case(22),
    'authentic_15d_valid' => $case(58),
    'authentic_15d_past_expiry' => $case(12),
    'fake' => $case(13),
    'no_photo_files' => $case(48),
    'status_expired' => $case(68),
    'revoked' => $case(22, ['cert_status' => 'revoked']),
    'inconclusive' => $case(58, [], ['result' => 'inconclusive']),
    'no_selection_fallback' => $case(24, ['selected_photos' => [], 'cert_code' => null]),
    'no_booking_long_text' => $case(26, ['validity_days' => null], [
        'has_booking' => false,
        'brand' => 'Van Cleef & Arpels',
        'model' => 'Vintage Alhambra Long Necklace 20 Motifs Yellow Gold',
        'serial_number' => null,
        'category' => 'Accessories',
        'service_package' => 'cert_15d',
    ]),
];
foreach ($cases as $name => &$c) {
    $c['name'] = $name;
    if (!$c['job']['has_booking']) {
        $c['photos'] = [];
    }
}
unset($c);

file_put_contents($out, json_encode([
    'now' => '2026-12-01T05:00:00+00:00',
    'public_site_url' => 'https://www.trustlabthailand.com',
    'cases' => array_values($cases),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'Exported ' . count($cases) . " cases to {$out}\n";
