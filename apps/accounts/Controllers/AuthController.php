<?php

declare(strict_types=1);

namespace Apps\accounts\Controllers;

use Apps\accounts\Forms\LoginForm;
use Core\Auth\Auth;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Template\View;

/**
 * Back-office login page (old app/login/page.tsx). The page logs in through /api/auth/login
 * with JavaScript; a plain form POST to this view does the same for browsers without JS.
 */
final class AuthController
{
    public function login(Request $request): Response
    {
        $next = $this->safeNext((string) ($request->method === 'POST' ? ($request->post['next'] ?? '') : ($request->query['next'] ?? '')));
        // The old page sent a logged-in visitor straight on (experts to their portal).
        if ($request->user !== null && $request->method === 'GET') {
            return new RedirectResponse($next ?: $this->home($request->user));
        }
        $error = '';
        $username = '';
        if ($request->method === 'POST') {
            $form = new LoginForm($request->data());
            $username = (string) ($request->post['username'] ?? '');
            if (!$form->isValid()) {
                $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
            } elseif (($user = Auth::authenticate($form->cleanedData['username'], $form->cleanedData['password'])) !== null) {
                Auth::login($request, $user);
                return new RedirectResponse($next ?: $this->home($user));
            } else {
                $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
            }
        }
        return View::render('@accounts/login.html.twig', ['next' => $next, 'error' => $error, 'username' => $username, 'line_client_id' => \Apps\notifications\Services\Line::loginChannelId()], $error !== '' ? 400 : 200);
    }

    public function logout(Request $request): Response
    {
        Auth::logout($request);
        // Back-office pages went to /login after logout; TrustLab Cam back to /trustlabcam.
        return new RedirectResponse($this->safeNext((string) ($request->post['next'] ?? '')) ?: url('login'));
    }

    private function home(object $user): string
    {
        return url($user->role === 'expert' ? 'expert-jobs' : 'admin-walk-in');
    }

    /** Only allow redirects back into this site (url_has_allowed_host_and_scheme). */
    private function safeNext(string $next): string
    {
        if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//') && !str_contains($next, '\\')) {
            return $next;
        }
        return '';
    }
}
