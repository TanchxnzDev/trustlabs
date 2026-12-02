<?php

declare(strict_types=1);

/*
 * Project settings (like Django's settings.py). Secrets come from .env.
 */

$debug = (bool) env('DEBUG', false);
$secret = (string) env('SECRET_KEY', '');
if ($secret === '' || strlen($secret) < 32) {
    // No insecure fallback key (the old risk list flagged this).
    throw new RuntimeException('SECRET_KEY must be set in .env (at least 32 characters).');
}

$csv = static fn (string $key, string $default = ''): array => array_values(array_filter(array_map('trim', explode(',', (string) env($key, $default)))));

return [
    'DEBUG' => $debug,
    'SECRET_KEY' => $secret,
    'ALLOWED_HOSTS' => $csv('ALLOWED_HOSTS', 'localhost,127.0.0.1'),
    'CSRF_TRUSTED_ORIGINS' => $csv('CSRF_TRUSTED_ORIGINS'),
    'CORS_ALLOWED_ORIGINS' => $csv('CORS_ALLOWED_ORIGINS'),
    'SITE_URL' => rtrim((string) env('SITE_URL', 'http://localhost:8000'), '/'),
    // Address printed on certificates / QR codes (old: www.trustlabthailand.com/verify).
    'PUBLIC_SITE_URL' => rtrim((string) env('PUBLIC_SITE_URL', 'https://www.trustlabthailand.com'), '/'),
    // Old API_BASE_URL (PDF link in certificate emails), default PUBLIC_SITE_URL + /api.
    'API_BASE_URL' => rtrim((string) env('API_BASE_URL', rtrim((string) env('PUBLIC_SITE_URL', 'https://www.trustlabthailand.com'), '/') . '/api'), '/'),
    'TIME_ZONE' => (string) env('TIME_ZONE', 'Asia/Bangkok'),

    // label => directory. Each app may have Models/, Controllers/, templates/, migrations/, urls.php
    'INSTALLED_APPS' => [
        'accounts' => base_path('apps/accounts'),
        'catalog' => base_path('apps/catalog'),
        'customers' => base_path('apps/customers'),
        'bookings' => base_path('apps/bookings'),
        'jobs' => base_path('apps/jobs'),
        'certificates' => base_path('apps/certificates'),
        'public_site' => base_path('apps/public_site'),
        'notifications' => base_path('apps/notifications'),
        'legacy' => base_path('apps/legacy'), // import tools for the old PostgreSQL data
    ],

    'DATABASE' => [
        'host' => (string) env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', 3306),
        'name' => (string) env('DB_NAME', 'trustlab'),
        'user' => (string) env('DB_USER', 'root'),
        'password' => (string) env('DB_PASSWORD', ''),
    ],
    'TEST_DATABASE_NAME' => (string) env('DB_TEST_NAME', 'trustlab_test'),

    'AUTH_USER_MODEL' => Apps\accounts\Models\StaffUser::class,
    'LOGIN_URL_NAME' => 'login',
    // Same as the old Django 6.1 hashes (1,500,000). Existing hashes with other counts still verify and are upgraded on login.
    'PASSWORD_ITERATIONS' => (int) env('PASSWORD_ITERATIONS', 1_500_000),

    // Global middleware, outermost first (MIDDLEWARE in Django).
    'MIDDLEWARE' => [
        Core\Middleware\CorsMiddleware::class,
        Core\Middleware\SecurityMiddleware::class,
        Core\Middleware\SessionMiddleware::class,
        Core\Middleware\CsrfMiddleware::class,
        Core\Middleware\AuthenticationMiddleware::class,
        Core\Middleware\ApiEnvelopeMiddleware::class,
    ],
    // Per-route middleware aliases used in urls.php: middleware: ['auth', 'role:admin,manager']
    'ROUTE_MIDDLEWARE' => [
        'auth' => Core\Middleware\LoginRequired::class,
        'role' => Core\Middleware\RoleRequired::class,
    ],

    'SESSION' => [
        'cookie_name' => 'tl_session',
        'lifetime' => 60 * 60 * 24 * 14,
        'secure' => (bool) env('SESSION_COOKIE_SECURE', !$debug),
        'samesite' => 'Lax',
        'path' => base_path('storage/sessions'),
    ],

    // Only our own origin: no CDN can load. 'unsafe-inline' styles are needed by Bootstrap components.
    'CONTENT_SECURITY_POLICY' => "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; "
        . "script-src 'self'; font-src 'self' data:; connect-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; "
        // The home page "Video reviews" pop-up embeds YouTube, as on the old site.
        . "frame-src https://www.youtube.com https://www.google.com; "
        . "base-uri 'self'; form-action 'self' https://access.line.me",
    'SECURE_HSTS_SECONDS' => (int) env('SECURE_HSTS_SECONDS', 0),

    'MEDIA_ROOT' => base_path('storage/media'),
    'MEDIA_URL' => '/media/',

    'PAYMENT_DRIVER' => (string) env('PAYMENT_DRIVER', 'null'),
    'WECHAT_DRIVER' => (string) env('WECHAT_DRIVER', 'null'),
    // PromptPay receiver (10-digit phone or 13-digit tax id); empty = QR generation refused, as before.
    'PROMPTPAY_RECEIVER_ID' => (string) env('PROMPTPAY_RECEIVER_ID', ''),

    'LINE' => [
        'channel_id' => (string) env('LINE_CHANNEL_ID', ''),
        'channel_secret' => (string) env('LINE_CHANNEL_SECRET', ''),
        'access_token' => (string) env('LINE_CHANNEL_ACCESS_TOKEN', ''),
        'group_id' => (string) env('LINE_GROUP_ID', ''),
    ],
    'MAIL' => [
        'host' => (string) env('MAIL_HOST', ''),
        'port' => (int) env('MAIL_PORT', 587),
        'user' => (string) env('MAIL_USER', ''),
        'password' => (string) env('MAIL_PASSWORD', ''),
        'from' => (string) env('MAIL_FROM', ''),
    ],

    'FONT_DIR' => base_path('resources/fonts'),
];
