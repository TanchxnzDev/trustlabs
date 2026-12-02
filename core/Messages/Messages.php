<?php

declare(strict_types=1);

namespace Core\Messages;

use Core\Http\Request;
use Core\Session\Session;

/**
 * django.contrib.messages: one-time notices shown on the next page (rendered as toasts).
 *   Messages::success($request, 'บันทึกแล้ว');
 */
final class Messages
{
    private const KEY = '_messages';

    public static function add(Request $request, string $level, string $message): void
    {
        $session = self::session($request);
        $list = $session->get(self::KEY, []);
        $list[] = ['level' => $level, 'message' => $message];
        $session->set(self::KEY, $list);
    }

    public static function success(Request $request, string $message): void
    {
        self::add($request, 'success', $message);
    }

    public static function info(Request $request, string $message): void
    {
        self::add($request, 'info', $message);
    }

    public static function warning(Request $request, string $message): void
    {
        self::add($request, 'warning', $message);
    }

    public static function error(Request $request, string $message): void
    {
        self::add($request, 'error', $message);
    }

    /** Read and clear. @return list<array{level:string,message:string}> */
    public static function consume(Request $request): array
    {
        $session = $request->attributes['session'] ?? null;
        if (!$session instanceof Session) {
            return [];
        }
        return $session->pull(self::KEY, []);
    }

    private static function session(Request $request): Session
    {
        return $request->attributes['session'] ?? throw new \LogicException('Session is not started');
    }
}
