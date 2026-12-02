<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Routing\Route;
use Core\Security\Csrf;

/**
 * CsrfViewMiddleware.
 * Every POST/PUT/PATCH/DELETE must carry the session token, either as the form field
 * "csrfmiddlewaretoken" or the "X-CSRFToken" header (fetch). Routes marked with the
 * "csrf_exempt" middleware alias (webhooks) are skipped; they must verify a signature instead.
 */
class CsrfMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $session = $request->attributes['session'] ?? throw new \LogicException('CsrfMiddleware needs SessionMiddleware first');
        $request->attributes['csrf_token'] = Csrf::token($session);

        // No matched route means the kernel answers 404/405 anyway; nothing to protect.
        $routed = isset($request->attributes['route']);
        if ($routed && !$request->isMethodSafe() && !$this->isExempt($request)) {
            $this->checkOrigin($request);
            $candidate = $request->header(Csrf::HEADER) ?? ($request->post[Csrf::FIELD] ?? null);
            if (!Csrf::matches($session, is_string($candidate) ? $candidate : null)) {
                throw new HttpException(403, 'CSRF verification failed. กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง');
            }
        }
        return $next($request);
    }

    private function isExempt(Request $request): bool
    {
        $route = $request->attributes['route'] ?? null;
        return $route instanceof Route && in_array('csrf_exempt', $route->middleware, true);
    }

    /** Reject cross-site requests by Origin header when the browser sends one. */
    private function checkOrigin(Request $request): void
    {
        $origin = $request->header('Origin');
        if ($origin === null || $origin === '' || $origin === 'null') {
            if ($origin === 'null') {
                throw new HttpException(403, 'CSRF verification failed (origin).');
            }
            return;
        }
        $own = $request->scheme() . '://' . $request->host();
        $trusted = array_filter(array_map('trim', (array) settings('CSRF_TRUSTED_ORIGINS', [])));
        if (strcasecmp(rtrim($origin, '/'), $own) !== 0 && !in_array(rtrim($origin, '/'), $trusted, true)) {
            throw new HttpException(403, 'CSRF verification failed (origin).');
        }
    }
}
