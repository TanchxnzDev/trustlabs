<?php

declare(strict_types=1);

/**
 * Make WebP copies of the public-site images (old Next.js <Image> served WebP automatically).
 * Run once after changing an image; the .webp files are kept next to the originals and uploaded with them.
 *
 *   php tools/seo/optimize_images.php [--force]
 *
 * Naming: images/x/name.jpg -> name.webp (same size) and name-480.webp (480 px wide), ...
 * The picture() Twig function picks these up automatically; without them it prints a plain <img>.
 */

$root = dirname(__DIR__, 2) . '/public/';
$force = in_array('--force', $argv, true);
$jobs = [
    // [glob, widths (smaller copies), quality]. The hero fills a tall phone screen (object-fit: cover),
    // so it keeps full size only.
    ['images/hero/hero-0[1-4].jpg', [], 80],
    ['images/authen/*.jpg', [480], 78],
    ['logo trust lab.png', [300], 90],
    ['logo-trust-lab.png', [300], 90],
];

$made = 0;
foreach ($jobs as [$pattern, $widths, $quality]) {
    foreach (glob($root . $pattern) ?: [] as $file) {
        $info = getimagesize($file);
        if ($info === false) {
            continue;
        }
        [$w, $h] = $info;
        $img = $info[2] === IMAGETYPE_PNG ? imagecreatefrompng($file) : imagecreatefromjpeg($file);
        $base = preg_replace('/\.(jpe?g|png)$/i', '', $file);
        $outputs = [$base . '.webp' => $w];
        foreach ($widths as $tw) {
            if ($tw < $w) {
                $outputs[$base . '-' . $tw . '.webp'] = $tw;
            }
        }
        foreach ($outputs as $out => $tw) {
            if (!$force && is_file($out) && filemtime($out) >= filemtime($file)) {
                continue;
            }
            $th = (int) round($h * $tw / $w);
            $dst = imagecreatetruecolor($tw, $th);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
            imagewebp($dst, $out, $quality);
            printf("%-48s %5d KB -> %4d KB\n", substr($out, strlen($root)), filesize($file) / 1024, filesize($out) / 1024);
            $made++;
        }
    }
}
echo $made ? "done ({$made} files)\n" : "nothing to do\n";
