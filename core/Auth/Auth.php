<?php

declare(strict_types=1);

namespace Core\Auth;

use Core\Db\Model;
use Core\Http\Request;
use Core\Security\Csrf;
use Core\Session\Session;

/**
 * django.contrib.auth: authenticate(), login(), logout(), get_user().
 * The user model is settings('AUTH_USER_MODEL') and must have the Django AbstractUser
 * columns (username, password, is_active, last_login).
 */
final class Auth
{
    public const SESSION_KEY = '_auth_user_id';
    public const HASH_KEY = '_auth_user_hash';

    public static function hasher(): Pbkdf2Hasher
    {
        return new Pbkdf2Hasher((int) settings('PASSWORD_ITERATIONS', 1_000_000));
    }

    /** @return class-string<Model> */
    public static function userModel(): string
    {
        return (string) settings('AUTH_USER_MODEL');
    }

    /** Check credentials. Returns the user or null. Upgrades old hashes on success. */
    public static function authenticate(string $username, string $password): ?Model
    {
        $model = self::userModel();
        $user = $model::objects()->filter(['username__iexact' => trim($username)])->first();
        $hasher = self::hasher();
        if ($user === null) {
            // Spend the same time as a real check so usernames cannot be probed by timing.
            $hasher->verify($password, $hasher->make('dummy-password', 'dummysalt'));
            return null;
        }
        if (!$user->is_active || !$hasher->verify($password, $user->password)) {
            return null;
        }
        if ($hasher->needsRehash($user->password)) {
            $user->password = $hasher->make($password);
            $user->save(['password']);
        }
        return $user;
    }

    public static function login(Request $request, Model $user): void
    {
        $session = self::session($request);
        if ($session->get(self::SESSION_KEY) !== $user->pk) {
            $session->flush();
        }
        $session->regenerate();
        $session->set(self::SESSION_KEY, $user->pk);
        $session->set(self::HASH_KEY, self::sessionHash($user));
        Csrf::rotate($session);
        $user->last_login = now();
        $user->save(['last_login']);
        $request->user = $user;
    }

    public static function logout(Request $request): void
    {
        $session = self::session($request);
        $session->flush();
        Csrf::rotate($session);
        $request->user = null;
    }

    /** Load the logged-in user. Sessions die when the password changes (like Django). */
    public static function user(Request $request): ?Model
    {
        $session = self::session($request);
        $id = $session->get(self::SESSION_KEY);
        if ($id === null) {
            return null;
        }
        $model = self::userModel();
        $user = $model::objects()->filter(['pk' => $id])->first();
        if ($user === null || !$user->is_active || !hash_equals((string) $session->get(self::HASH_KEY), self::sessionHash($user))) {
            $session->flush();
            return null;
        }
        return $user;
    }

    /** Keep the current session valid after the user changes their own password. */
    public static function updateSessionHash(Request $request, Model $user): void
    {
        self::session($request)->set(self::HASH_KEY, self::sessionHash($user));
    }

    public static function setPassword(Model $user, string $raw): void
    {
        $user->password = self::hasher()->make($raw);
    }

    private static function sessionHash(Model $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) settings('SECRET_KEY'));
    }

    private static function session(Request $request): Session
    {
        return $request->attributes['session'] ?? throw new \LogicException('Session is not started');
    }
}
