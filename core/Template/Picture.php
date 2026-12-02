<?php

declare(strict_types=1);

namespace Core\Template;

use Core\Routing\Router;

/**
 * {{ picture('images/hero/hero-01.jpg', {alt: '...', class: '...'}, '(min-width: 1024px) 20vw, 80vw') }}
 *
 * Prints <picture> with the WebP copies made by tools/seo/optimize_images.php (name.webp and
 * name-<width>.webp next to the original) and the original as the <img> fallback. Without WebP
 * copies it prints the plain <img>, so the page looks the same either way.
 */
final class Picture
{
    /** @var array<string, array{0: string, 1: ?string}> */
    private static array $cache = [];

    public static function render(string $src, array $attrs = [], ?string $sizes = null): string
    {
        $rel = ltrim($src, '/');
        $img = '<img src="' . e(self::url($rel)) . '"';
        foreach ($attrs as $k => $v) {
            if ($v === null || $v === false) {
                continue;
            }
            $img .= ' ' . e((string) $k) . ($v === true ? '' : '="' . e((string) $v) . '"');
        }
        $img .= '>';
        [$srcset, $type] = self::$cache[$rel] ??= self::sources($rel);
        if ($srcset === '') {
            return $img;
        }
        $sizesAttr = $sizes !== null && str_contains($srcset, 'w,') ? ' sizes="' . e($sizes) . '"' : '';
        return '<picture><source type="' . $type . '" srcset="' . e($srcset) . '"' . $sizesAttr . '>' . $img . '</picture>';
    }

    /** URL of the full-size WebP copy (for <link rel="preload">), or the original when there is none. */
    public static function webpUrl(string $src): string
    {
        $rel = ltrim($src, '/');
        $webp = preg_replace('/\.(jpe?g|png)$/i', '.webp', $rel);
        return self::url(is_file(base_path('public/' . $webp)) ? $webp : $rel);
    }

    /** @return array{0: string, 1: string} srcset and MIME type */
    private static function sources(string $rel): array
    {
        $base = preg_replace('/\.(jpe?g|png)$/i', '', $rel);
        if ($base === $rel || !is_file(base_path('public/' . $base . '.webp'))) {
            return ['', ''];
        }
        $parts = [];
        foreach (glob(base_path('public/' . $base) . '-*.webp') ?: [] as $file) {
            if (preg_match('/-(\d+)\.webp$/', $file, $m)) {
                $parts[(int) $m[1]] = self::url($base . '-' . $m[1] . '.webp') . ' ' . $m[1] . 'w';
            }
        }
        if ($parts === []) {
            return [self::url($base . '.webp'), 'image/webp'];
        }
        $size = getimagesize(base_path('public/' . $base . '.webp'));
        $parts[(int) $size[0]] = self::url($base . '.webp') . ' ' . $size[0] . 'w';
        ksort($parts);
        return [implode(', ', $parts), 'image/webp'];
    }

    private static function url(string $rel): string
    {
        return Router::instance()->basePath() . '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
    }
}
