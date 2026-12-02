<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\Request;
use Core\Http\Response;

/**
 * django-cors-headers equivalent: only origins listed in CORS_ALLOWED_ORIGINS get CORS headers.
 * The new site serves pages and API from one origin, so production normally lists none.
 */
class CorsMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $origin = (string) $request->header('Origin', '');
        $allowed = $origin !== '' && in_array(rtrim($origin, '/'), (array) settings('CORS_ALLOWED_ORIGINS', []), true);

        if ($allowed && $request->method === 'OPTIONS') {
            $response = new Response('', 204);
        } else {
            $response = $next($request);
        }
        if ($allowed) {
            $response->setHeader('Access-Control-Allow-Origin', $origin);
            $response->setHeader('Vary', 'Origin');
            $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
            $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-CSRFToken, X-Requested-With');
        }
        return $response;
    }
}
