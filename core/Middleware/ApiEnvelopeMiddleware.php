<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Http\Response;

/**
 * The old api/renderers.EnvelopedJSONRenderer: every 2xx JSON answer under /api/ is sent as
 * {"data": ...} unless it already is an object with a "data" key. Errors are left as they are.
 */
class ApiEnvelopeMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);
        if (!str_starts_with($request->path, '/api/') || !$response instanceof JsonResponse
            || $response->status < 200 || $response->status >= 300) {
            return $response;
        }
        $data = $response->data;
        if (is_array($data) && !array_is_list($data) && array_key_exists('data', $data)) {
            return $response;
        }
        $wrapped = new JsonResponse(['data' => $data], $response->status);
        $wrapped->headers = $response->headers;
        $wrapped->cookies = $response->cookies;
        return $wrapped;
    }
}
