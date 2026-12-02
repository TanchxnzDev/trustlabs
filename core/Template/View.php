<?php

declare(strict_types=1);

namespace Core\Template;

use Core\Http\Request;
use Core\Http\Response;
use Core\Messages\Messages;
use Core\Routing\Router;
use Core\Security\Csrf;
use Core\Support\Decimal;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig setup (Django templates). Autoescape is on for every template.
 *
 * Templates: templates/ (project) and apps/<app>/templates/ as @<app>/...
 *   {% extends "layouts/public.html.twig" %} {% block content %} ... {% endblock %}
 *   {{ csrf_field() }}  {{ url('booking') }}  {{ static('css/theme.css') }}  {{ icon('check') }}
 *   {{ job.price|money }}  {{ job.created_at|localdate('d/m/Y H:i') }}
 */
final class View
{
    private static ?Environment $twig = null;
    private static ?Request $request = null;

    public static function setRequest(?Request $request): void
    {
        self::$request = $request;
    }

    public static function twig(): Environment
    {
        if (self::$twig !== null) {
            return self::$twig;
        }
        $loader = new FilesystemLoader(base_path('templates'));
        foreach ((array) settings('INSTALLED_APPS', []) as $label => $dir) {
            $tpl = rtrim($dir, '/\\') . '/templates';
            if (is_dir($tpl)) {
                $loader->addPath($tpl, $label);
            }
        }
        $debug = (bool) settings('DEBUG', false);
        $twig = new Environment($loader, [
            'cache' => $debug ? false : base_path('storage/cache/twig'),
            'debug' => $debug,
            'strict_variables' => $debug,
            'autoescape' => 'html',
        ]);
        self::register($twig);
        return self::$twig = $twig;
    }

    public static function reset(): void
    {
        self::$twig = null;
    }

    public static function render(string $template, array $context = [], int $status = 200): Response
    {
        return new Response(self::renderToString($template, $context), $status);
    }

    public static function renderToString(string $template, array $context = []): string
    {
        $request = self::$request;
        $base = [
            'request' => $request,
            'user' => $request?->user,
            'settings' => [
                'DEBUG' => (bool) settings('DEBUG', false),
                'SITE_URL' => (string) settings('SITE_URL', ''),
            ],
        ];
        return self::twig()->render($template, $context + $base);
    }

    private static function register(Environment $twig): void
    {
        $twig->addFunction(new TwigFunction('url', fn (string $name, array $params = [], array $query = []) => url($name, $params, $query)));
        $twig->addFunction(new TwigFunction('static', [self::class, 'staticUrl']));
        $twig->addFunction(new TwigFunction('media', fn (?string $path) => $path ? Router::instance()->basePath() . '/media/' . ltrim($path, '/') : ''));
        $twig->addFunction(new TwigFunction('path', fn (string $path) => Router::instance()->basePath() . '/' . ltrim($path, '/')));
        $twig->addFunction(new TwigFunction('csrf_token', fn () => self::csrfToken()));
        $twig->addFunction(new TwigFunction(
            'csrf_field',
            fn () => new Markup('<input type="hidden" name="' . Csrf::FIELD . '" value="' . e(self::csrfToken()) . '">', 'UTF-8'),
        ));
        $twig->addFunction(new TwigFunction('icon', [self::class, 'icon'], ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('picture', [Picture::class, 'render'], ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('webp_url', [Picture::class, 'webpUrl']));
        $twig->addFunction(new TwigFunction('messages', fn () => self::$request ? Messages::consume(self::$request) : []));
        $twig->addFunction(new TwigFunction('is_active', function (string ...$prefixes): bool {
            $path = self::$request?->path ?? '';
            foreach ($prefixes as $p) {
                if ($p === '/' ? $path === '/' : str_starts_with($path, $p)) {
                    return true;
                }
            }
            return false;
        }));

        $twig->addFilter(new TwigFilter('money', fn ($v, int $scale = 2) => $v === null || $v === '' ? '-' : Decimal::format($v, $scale)));
        $twig->addFilter(new TwigFilter('baht', fn ($v) => $v === null || $v === '' ? '-' : '฿' . Decimal::format($v, 2)));
        $twig->addFilter(new TwigFilter('localdate', function ($v, string $format = 'd/m/Y H:i'): string {
            if ($v === null || $v === '') {
                return '';
            }
            $dt = $v instanceof \DateTimeInterface ? $v : new \DateTimeImmutable((string) $v);
            return localtime_of($dt)->format($format);
        }));
        $twig->addFilter(new TwigFilter('thaidate', [ThaiDate::class, 'format']));
        $twig->addFilter(new TwigFilter('json_attr', fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)));
    }

    public static function staticUrl(string $path): string
    {
        $path = ltrim($path, '/');
        $file = base_path('public/static/' . $path);
        $version = is_file($file) ? '?v=' . substr(md5((string) filemtime($file)), 0, 8) : '';
        return Router::instance()->basePath() . '/static/' . $path . $version;
    }

    /** Inline SVG from the local icon sprite (same lucide icons the old site used). */
    public static function icon(string $name, string $class = '', int $size = 16, float $stroke = 2): string
    {
        $href = Router::instance()->basePath() . '/static/icons/sprite.svg#i-' . e($name);
        return sprintf(
            '<svg class="icon %s" width="%d" height="%d" stroke-width="%s" aria-hidden="true" focusable="false"><use href="%s"></use></svg>',
            e($class), $size, $size, e((string) $stroke), $href,
        );
    }

    private static function csrfToken(): string
    {
        $session = self::$request?->attributes['session'] ?? null;
        return $session ? Csrf::token($session) : '';
    }
}
