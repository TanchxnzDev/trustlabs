<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\HttpException;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;

/**
 * @login_required. Route alias "auth".
 * HTML requests are redirected to the login page, JSON requests get 401.
 */
class LoginRequired implements Middleware
{
    public function __construct(private readonly ?string $loginRoute = null)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($request->user !== null) {
            return $next($request);
        }
        if ($request->wantsJson()) {
            throw new HttpException(401);
        }
        $login = $this->loginRoute ?? (string) settings('LOGIN_URL_NAME', 'login');
        $back = $request->basePath . $request->path . ($request->query ? '?' . http_build_query($request->query) : '');
        return new RedirectResponse(url($login, [], ['next' => $back]));
    }
}
