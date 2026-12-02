<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Auth\Auth;
use Core\Http\Request;
use Core\Http\Response;

/** AuthenticationMiddleware: sets $request->user (null for anonymous). */
class AuthenticationMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $request->user = Auth::user($request);
        return $next($request);
    }
}
