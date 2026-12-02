<?php

declare(strict_types=1);

namespace Apps\customers\Controllers;

use Apps\public_site\Controllers\PageController;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;

/** Member portal pages (old app/(public)/member/*) and the LINE login callback page. */
final class MemberPageController
{
    public function login(Request $r): Response { return $this->page($r, 'login', 'เข้าสู่ระบบสมาชิก'); }
    public function register(Request $r): Response { return $this->page($r, 'register', 'สมัครสมาชิก'); }

    /** The old layout sent visitors without a login to /member/login. */
    public function dashboard(Request $r): Response { return $this->gate($r) ?? $this->page($r, 'dashboard', 'Member'); }
    public function profile(Request $r): Response { return $this->gate($r) ?? $this->page($r, 'profile', 'Member'); }

    public function lineCallback(Request $r): Response
    {
        return PageController::render($r, '@accounts/line_callback.html.twig');
    }

    /** /authenzs/administator had no page of its own; send staff to Walk-in like /login does. */
    public function adminHome(Request $r): Response
    {
        return new RedirectResponse(url('admin-walk-in'));
    }

    private function gate(Request $r): ?Response
    {
        return $r->user === null ? new RedirectResponse(url('member-login')) : null;
    }

    private function page(Request $r, string $page, string $title): Response
    {
        return PageController::render($r, '@customers/member.html.twig', null, ['page' => $page, 'page_title' => $title]);
    }
}
