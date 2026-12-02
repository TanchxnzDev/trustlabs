<?php

declare(strict_types=1);

namespace Apps\public_site\Support;

use Core\Http\Request;

/**
 * Site language, as on the old site: "en" by default, "th" when chosen in the header.
 * The old site kept it in localStorage; here it is also a cookie so pages render server-side
 * in the right language (public.js keeps both in sync).
 */
final class I18n
{
    public const LANGS = ['en', 'th'];

    public static function lang(?Request $request): string
    {
        $lang = $request?->cookies['lang'] ?? 'en';
        return in_array($lang, self::LANGS, true) ? $lang : 'en';
    }

    /** Strings of one file in apps/public_site/i18n/, for one language. */
    public static function load(string $name, string $lang): array
    {
        static $cache = [];
        $all = $cache[$name] ??= require dirname(__DIR__) . "/i18n/{$name}.php";
        return $all[$lang] ?? $all['en'];
    }
}
