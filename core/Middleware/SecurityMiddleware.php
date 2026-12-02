<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;

/**
 * SecurityMiddleware + ALLOWED_HOSTS check.
 * The Content-Security-Policy only allows our own origin, which also enforces "no CDN".
 */
class SecurityMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $this->checkHost($request);

        $response = $next($request);

        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=()',
            'Content-Security-Policy' => (string) settings('CONTENT_SECURITY_POLICY'),
        ];
        foreach ($defaults as $name => $value) {
            if ($value !== '' && !$response->hasHeader($name)) {
                $response->setHeader($name, $value);
            }
        }
        if ($request->isSecure() && settings('SECURE_HSTS_SECONDS', 0) > 0) {
            $response->setHeader('Strict-Transport-Security', 'max-age=' . (int) settings('SECURE_HSTS_SECONDS'));
        }
        return $response;
    }

    private function checkHost(Request $request): void
    {
        $allowed = (array) settings('ALLOWED_HOSTS', []);
        if ($allowed === [] || in_array('*', $allowed, true)) {
            return;
        }
        $host = preg_replace('/:\d+$/', '', $request->host());
        foreach ($allowed as $pattern) {
            $pattern = strtolower(trim($pattern));
            if ($pattern === $host || (str_starts_with($pattern, '.') && (str_ends_with($host, $pattern) || $host === substr($pattern, 1)))) {
                return;
            }
        }
        throw HttpException::badRequest('Invalid host header');
    }
}
