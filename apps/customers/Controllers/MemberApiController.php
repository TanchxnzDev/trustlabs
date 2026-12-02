<?php

declare(strict_types=1);

namespace Apps\customers\Controllers;

use Apps\accounts\Models\StaffUser;
use Apps\accounts\Support\Perm;
use Apps\bookings\Models\Booking;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\catalog\Models\MembershipLevel;
use Apps\catalog\Services\Pricing;
use Apps\customers\Models\Customer;
use Apps\customers\Serializers\CustomerSerializer;
use Apps\jobs\Services\JobFlow;
use Core\Auth\Auth;
use Core\Db\DB;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/**
 * Member (customer) API of the old views.py: auth_customer_register, customer_dashboard,
 * customer_profile_update, public_customer_lookup and members_list. Logins are sessions now;
 * the "token" field only tells the page that it worked.
 */
final class MemberApiController
{
    private static function own(Request $r): Customer
    {
        if ($r->user === null) {
            throw PermissionDenied::for(null);
        }
        return Customer::objects()->filter(['user' => $r->user])->first() ?? throw HttpException::notFound('No Customer matches the given query.');
    }

    /** POST auth/customer/register (AllowAny): login account (role customer) + customer profile. */
    public function register(Request $r): Response
    {
        $d = $r->data();
        $str = static fn (string $k): string => isset($d[$k]) && is_scalar($d[$k]) ? (string) $d[$k] : '';
        $username = $str('username') ?: $str('phone_number');
        $phone = $str('phone_number');
        $password = $str('password');
        $fullName = $str('full_name') ?: $str('username');
        $email = $str('email');
        if ($phone === '' || $password === '' || $username === '') {
            return new JsonResponse(['error' => 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน (ชื่อผู้ใช้, เบอร์โทร, รหัสผ่าน)'], 400);
        }
        if (Customer::objects()->filter(['phone_number' => $phone])->exists()) {
            return new JsonResponse(['error' => 'เบอร์โทรศัพท์นี้ถูกใช้งานในระบบแล้ว'], 400);
        }
        // Usernames are compared case-insensitively at login, so check them the same way here.
        if (StaffUser::objects()->filter(['username__iexact' => $username])->exists()) {
            return new JsonResponse(['error' => 'ชื่อผู้ใช้นี้ถูกใช้งานในระบบแล้ว'], 400);
        }
        try {
            [$user, $customer] = DB::atomic(function () use ($username, $password, $fullName, $phone, $email): array {
                $user = StaffUser::create(['username' => $username, 'password' => Auth::hasher()->make($password), 'role' => 'customer',
                    'full_name' => $fullName, 'phone' => $phone, 'email' => $email]);
                $level = MembershipLevel::objects()->filter(['level_name__iexact' => 'General'])->first() ?? MembershipLevel::objects()->orderBy('id')->first();
                $customer = Customer::create(['user' => $user, 'full_name' => $fullName, 'phone_number' => $phone, 'email' => $email,
                    'membership_level' => $level, 'credit_balance' => '0.00']);
                return [$user, $customer];
            });
        } catch (\Throwable $e) {
            \Core\Http\Kernel::log($e, $r);
            return new JsonResponse(['error' => 'เกิดข้อผิดพลาดในการสมัครสมาชิก'], 500);
        }
        Auth::login($r, $user);
        return new JsonResponse(['status' => 'success', 'token' => 'session', 'user' => [
            'id' => $user->id, 'username' => $user->username, 'role' => $user->role, 'full_name' => $user->full_name,
            'phone' => $user->phone, 'email' => $user->email, 'credit_balance' => Pricing::money($customer->credit_balance),
            'membership_level' => $customer->membership_level?->level_name ?? 'General',
        ]], 201);
    }

    /** GET customer/dashboard (logged in): profile, wallet and the customer's bookings. */
    public function dashboard(Request $r): array
    {
        $c = self::own($r);
        $u = $r->user;
        $level = $c->membership_level;
        return [
            'profile' => [
                'id' => $u->id, 'username' => $u->username, 'role' => $u->role,
                'full_name' => $u->full_name ?: $c->full_name, 'phone' => $u->phone ?: $c->phone_number, 'email' => $u->email ?: ($c->email ?: ''),
            ],
            'wallet' => [
                'credit_balance' => Pricing::money($c->credit_balance),
                'membership_level' => $level?->level_name ?? 'General',
                'discount_pct' => $level !== null ? ($level->discount_pct === null ? null : (float) $level->discount_pct) : 0.0,
            ],
            'bookings' => array_map([BookingSerializer::class, 'toArray'],
                Booking::objects()->filter(['customer' => $c])->orderBy('-booking_date', '-booking_time')->toList()),
        ];
    }

    /** PUT customer/profile (logged in): name, email and (optionally) a new password. */
    public function profile(Request $r): array
    {
        $c = self::own($r);
        $u = $r->user;
        $d = $r->data();
        $fullName = $d['full_name'] ?? null;
        if (!empty($fullName)) {
            $u->full_name = JobFlow::pyStr($fullName);
            $c->full_name = JobFlow::pyStr($fullName);
        }
        if (array_key_exists('email', $d) && $d['email'] !== null) {
            $u->email = JobFlow::pyStr($d['email']);
            $c->email = JobFlow::pyStr($d['email']);
        }
        $password = $d['password'] ?? null;
        if (!empty($password)) {
            $u->password = Auth::hasher()->make(JobFlow::pyStr($password));
        }
        $u->save();
        $c->save();
        if (!empty($password)) {
            Auth::updateSessionHash($r, $u); // stay logged in after changing the password
        }
        return ['status' => 'success', 'message' => 'อัปเดตข้อมูลโปรไฟล์ส่วนตัวสำเร็จ', 'profile' => [
            'id' => $u->id, 'username' => $u->username, 'full_name' => $u->full_name, 'phone' => $u->phone, 'email' => $u->email,
        ]];
    }

    /** GET public/customer-lookup (AllowAny): the logged-in customer's own profile, if any. */
    public function lookup(Request $r): array
    {
        $c = $r->user !== null ? Customer::objects()->filter(['user' => $r->user])->first() : null;
        if ($c === null) {
            return ['found' => false];
        }
        return ['found' => true, 'customer' => CustomerSerializer::toArray($c), 'membership_tier' => $c->membership_level?->level_name ?? 'general'];
    }

    /** POST customers (staff): find by phone (digits only) or create, as the old customer_create. */
    public function create(Request $r): Response
    {
        if (!Perm::isStaff($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        $d = $r->data();
        $s = static fn (string $k): ?string => isset($d[$k]) && is_scalar($d[$k]) && (string) $d[$k] !== '' ? (string) $d[$k] : null;
        $phone = $s('phone') ?? $s('phone_number');
        if ($phone !== null) {
            $phone = preg_replace('/\D/u', '', $phone);
        }
        $c = $phone ? Customer::objects()->filter(['phone_number' => $phone])->first() : null;
        if ($c === null) {
            $tier = $s('membership_level') ?? $s('membership_tier');
            $level = $tier !== null ? MembershipLevel::objects()->filter(['level_name__iexact' => $tier])->first() : null;
            $level ??= MembershipLevel::objects()->filter(['level_name__iexact' => 'General'])->first() ?? MembershipLevel::objects()->orderBy('id')->first();
            $c = Customer::create([
                'full_name' => $s('full_name') ?? 'Walk-in Customer',
                'phone_number' => $phone ?: 'TEMP-' . substr(bin2hex(random_bytes(4)), 0, 8),
                'email' => $s('email'), 'line_id' => $s('line_id'), 'membership_level' => $level, 'note' => $s('note'),
            ]);
        }
        return new JsonResponse(['status' => 'success', 'customer_id' => $c->id, 'customer' => CustomerSerializer::toArray($c)], 201);
    }

    /** GET members (staff): customers with a membership level, richest first (or everyone by name). */
    public function members(Request $r): array
    {
        if (!Perm::isStaff($r->user)) {
            throw PermissionDenied::for($r->user);
        }
        $qs = Customer::objects()->exclude(['membership_level__isnull' => true])->orderBy('-credit_balance');
        if (!$qs->exists()) {
            $qs = Customer::objects()->orderBy('full_name');
        }
        return array_map([CustomerSerializer::class, 'toArray'], $qs->toList());
    }
}
