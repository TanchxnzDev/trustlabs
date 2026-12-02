<?php

declare(strict_types=1);

namespace Apps\accounts\Support;

/** The old api/permissions.py classes as simple checks on the current user (null = anonymous). */
final class Perm
{
    public static function isStaff(?object $u): bool
    {
        return $u !== null && $u->is_active && ($u->is_superuser || in_array($u->role, ['admin', 'manager', 'front', 'expert'], true));
    }

    public static function isAdministrator(?object $u): bool
    {
        return self::isStaff($u) && ($u->is_superuser || $u->role === 'admin');
    }

    public static function isFrontDesk(?object $u): bool
    {
        return self::isStaff($u) && ($u->is_superuser || in_array($u->role, ['admin', 'manager', 'front'], true));
    }

    /**
     * Gate for back-office pages (old administator/layout.tsx): anonymous visitors go to the
     * login page, logged-in customers to /member, staff get null (allowed).
     */
    public static function staffPage(\Core\Http\Request $r): ?\Core\Http\Response
    {
        if ($r->user === null) {
            $back = $r->basePath . $r->path . ($r->query ? '?' . http_build_query($r->query) : '');
            return new \Core\Http\RedirectResponse(url('login', [], ['next' => $back]));
        }
        if (!self::isStaff($r->user)) {
            return new \Core\Http\RedirectResponse($r->basePath . '/member');
        }
        return null;
    }

    public static function isInspector(?object $u): bool
    {
        return self::isStaff($u) && ($u->is_superuser || in_array($u->role, ['admin', 'expert'], true));
    }
}
