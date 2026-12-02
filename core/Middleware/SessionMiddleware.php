<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Session;

/** Starts the session and attaches it as $request->attributes['session']. */
class SessionMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!isset($request->attributes['session'])) {
            $config = (array) settings('SESSION', []);
            $config['cookie_path'] = ($request->basePath !== '' ? $request->basePath : '') . '/';
            $request->attributes['session'] = PHP_SAPI === 'cli' && !isset($request->server['__native_session'])
                ? Session::array()
                : Session::native($config);
        }
        $response = $next($request);
        $request->attributes['session']->save();
        return $response;
    }
}
