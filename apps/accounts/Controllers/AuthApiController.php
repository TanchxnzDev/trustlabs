<?php

declare(strict_types=1);

namespace Apps\accounts\Controllers;

use Apps\accounts\Models\StaffUser;
use Apps\accounts\Support\Perm;
use Core\Auth\Auth;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** views.auth_login and the read side of UserListCreateView (old API paths). */
final class AuthApiController
{
    /** StaffUserSerializer (password is write-only). */
    public static function userArray(StaffUser $u): array
    {
        return [
            'user_id' => $u->id,
            'username' => $u->username,
            'email' => $u->email,
            'role' => $u->role,
            'branch' => $u->branch_id,
            'full_name' => $u->full_name,
            'phone' => $u->phone,
            'is_active' => $u->is_active,
            'line_user_id' => $u->line_user_id,
        ];
    }

    /**
     * POST auth/login: same request, messages and answer shape as before. The old answer carried
     * JWT tokens kept in localStorage; this system logs the user in with the session cookie instead,
     * so "token" only tells the page that the login worked.
     */
    public function login(Request $r): Response
    {
        $data = $r->data();
        $username = $data['username'] ?? null;
        $password = $data['password'] ?? null;
        if (empty($username) || empty($password) || !is_string($username) || !is_string($password)) {
            return new JsonResponse(['error' => 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน'], 400);
        }
        $user = Auth::authenticate($username, $password);
        if ($user === null) {
            return new JsonResponse(['error' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'], 401);
        }
        Auth::login($r, $user);
        return new JsonResponse(['data' => ['token' => 'session', 'refresh' => '', 'user' => self::userArray($user)]]);
    }

    /**
     * GET/POST auth/line-login and auth/line/callback: LINE Login for staff. The code is exchanged
     * for the LINE profile, and the staff account linked to that LINE user id is logged in.
     *
     * The old file had two views with this name; the second (the one in use) never returned a
     * token, so LINE login never worked, and without LINE keys it trusted a made-up profile.
     * This follows the first one: real profile only, matched on staff_users.line_user_id.
     */
    public function lineLogin(Request $r): Response
    {
        $data = $r->method === 'GET' ? $r->query : $r->data();
        $code = is_string($data['code'] ?? null) ? $data['code'] : '';
        $redirect = is_string($data['redirect_uri'] ?? null) ? $data['redirect_uri'] : '';
        if ($code === '') {
            // LINE Messaging webhook verification posts events/destination here.
            if ($r->method !== 'GET' && (array_key_exists('events', $data) || array_key_exists('destination', $data))) {
                return new JsonResponse(['status' => 'ok']);
            }
            return new JsonResponse(['status' => 'error', 'message' => 'Missing authorization code'], 400);
        }
        $profile = \Apps\notifications\Services\Line::profileFromCode($code, $redirect !== '' ? $redirect : (string) env('LINE_CALLBACK_URL', ''));
        if ($profile['status'] !== 'success' || ($profile['line_user_id'] ?? '') === '') {
            return new JsonResponse(['status' => 'error', 'error' => $profile['message'] ?? 'LINE Login failed', 'message' => $profile['message'] ?? 'LINE Login failed'], 400);
        }
        $staff = StaffUser::objects()->filter(['line_user_id' => $profile['line_user_id']])->first();
        if ($staff === null || !$staff->is_active || $staff->role === 'customer') {
            return new JsonResponse(['error' => 'ไม่พบบัญชีพนักงานที่เชื่อม LINE นี้'], 403);
        }
        Auth::login($r, $staff);
        return new JsonResponse(['token' => 'session', 'user' => [
            'id' => $staff->id, 'username' => $staff->username, 'role' => $staff->role, 'full_name' => $staff->full_name ?: $staff->username,
            'line_user_id' => $staff->line_user_id, 'line_display_name' => $profile['display_name'] ?? '',
        ]]);
    }

    /** GET/POST notifications/line/webhook: LINE Messaging API webhook (logs group / user ids, answers ok). */
    public function lineWebhook(Request $r): Response
    {
        if ($r->method === 'POST') {
            foreach ((array) ($r->data()['events'] ?? []) as $ev) {
                $src = is_array($ev) ? (array) ($ev['source'] ?? []) : [];
                $id = !empty($src['groupId']) ? 'group ' . $src['groupId'] : (!empty($src['userId']) ? 'user ' . $src['userId'] : '');
                if ($id !== '' && is_scalar($src['groupId'] ?? $src['userId'])) {
                    // The old view printed these so staff could copy the group id into .env (LINE_GROUP_ID).
                    @file_put_contents(settings('LOG_DIR', base_path('storage/logs')) . '/line-webhook-' . date('Y-m-d') . '.log', '[' . date('c') . "] {$id}
", FILE_APPEND);
                }
            }
        }
        return new JsonResponse(['status' => 'ok']);
    }

    /** GET users / POST users (administrator) */
    public function users(Request $r): Response
    {
        if (!Perm::isAdministrator($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        if ($r->method === 'GET') {
            return new JsonResponse(array_map([self::class, 'userArray'], StaffUser::objects()->orderBy('id')->toList()));
        }
        $u = new StaffUser(['role' => 'front', 'is_active' => true, 'password' => '!']);
        $err = $this->fillUser($u, $r->data(), true);
        return $err !== null ? new JsonResponse(['error' => $err], 400) : new JsonResponse(self::userArray($u), 201);
    }

    /** GET / PUT / DELETE users/<pk> (administrator). Nobody can delete their own account. */
    public function user(Request $r, int $pk): Response
    {
        if (!Perm::isAdministrator($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        $u = StaffUser::objects()->filter(['pk' => $pk])->first() ?? throw \Core\Http\HttpException::notFound('No StaffUser matches the given query.');
        if ($r->method === 'DELETE') {
            if ($u->pk === $r->user->pk) {
                return new JsonResponse(['error' => 'ไม่สามารถลบบัญชีของตัวเองได้'], 400);
            }
            try {
                $u->delete();
            } catch (\Core\Db\IntegrityError) {
                // Staff with recorded work (audit trail) cannot be removed; the old code crashed here.
                return new JsonResponse(['error' => 'ไม่สามารถลบพนักงานที่มีประวัติการทำรายการได้ กรุณาปิดการใช้งานแทน'], 400);
            }
            return new JsonResponse(['status' => 'success']);
        }
        if ($r->method === 'PUT') {
            $err = $this->fillUser($u, $r->data(), false);
            if ($err !== null) {
                return new JsonResponse(['error' => $err], 400);
            }
            if ($u->pk === $r->user->pk) {
                Auth::updateSessionHash($r, $u);
            }
        }
        return new JsonResponse(self::userArray($u));
    }

    /** StaffUserSerializer create / partial update (password write-only, hashed). */
    private function fillUser(StaffUser $u, array $d, bool $create): ?string
    {
        $s = static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '';
        if ($create || array_key_exists('username', $d)) {
            $name = $s($d['username'] ?? '');
            if ($name === '' || mb_strlen($name) > 150 || !preg_match('/^[\w.@+-]+$/u', $name)) {
                return 'Username ต้องไม่ว่าง ไม่เกิน 150 ตัวอักษร ใช้ได้เฉพาะตัวอักษร ตัวเลข และ @ . + - _';
            }
            if (StaffUser::objects()->filter(['username__iexact' => $name])->exclude(['pk' => $u->pk ?? 0])->exists()) {
                return 'Username นี้ถูกใช้งานแล้ว';
            }
            $u->username = $name;
        }
        if (array_key_exists('email', $d)) {
            $email = $s($d['email']);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return 'รูปแบบอีเมลไม่ถูกต้อง';
            }
            $u->email = $email;
        }
        if (array_key_exists('role', $d)) {
            if (!array_key_exists((string) $d['role'], StaffUser::ROLE_CHOICES)) {
                return 'ตำแหน่งไม่ถูกต้อง';
            }
            $u->role = (string) $d['role'];
        }
        if (array_key_exists('full_name', $d)) {
            $u->full_name = mb_substr($s($d['full_name']), 0, 100);
        }
        if (array_key_exists('phone', $d)) {
            $u->phone = $d['phone'] === null ? null : mb_substr($s($d['phone']), 0, 20);
        }
        if (array_key_exists('branch', $d)) {
            $u->branch = is_numeric($d['branch']) ? \Apps\accounts\Models\Branch::objects()->filter(['pk' => (int) $d['branch']])->first() : null;
        }
        if (array_key_exists('is_active', $d)) {
            if (!is_bool($d['is_active'])) {
                return 'สถานะการใช้งานไม่ถูกต้อง';
            }
            $u->is_active = $d['is_active'];
        }
        // Added so LINE Login can be linked from the Users page (the old page had no field for it).
        if (array_key_exists('line_user_id', $d)) {
            $line = $s($d['line_user_id']);
            if ($line !== '' && StaffUser::objects()->filter(['line_user_id' => $line])->exclude(['pk' => $u->pk ?? 0])->exists()) {
                return 'LINE User ID นี้ผูกกับพนักงานคนอื่นแล้ว';
            }
            $u->line_user_id = $line === '' ? null : $line;
        }
        $password = $d['password'] ?? null;
        if (is_string($password) && $password !== '') {
            $u->password = Auth::hasher()->make($password);
        }
        $u->save();
        return null;
    }
}
