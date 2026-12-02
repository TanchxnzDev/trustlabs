<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;

/**
 * Route alias "role:admin,staff". The user must be logged in and have one of the roles.
 * Superusers pass every role check (like Django's is_superuser).
 */
class RoleRequired implements Middleware
{
    /** @var list<string> */
    private array $roles;

    public function __construct(string ...$roles)
    {
        $this->roles = array_values(array_filter(array_map('trim', $roles)));
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $request->user;
        if ($user === null) {
            return (new LoginRequired())->handle($request, $next);
        }
        if (!$user->is_superuser && !in_array((string) $user->role, $this->roles, true)) {
            throw HttpException::forbidden();
        }
        return $next($request);
    }
}
