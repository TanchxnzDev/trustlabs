<?php

declare(strict_types=1);

namespace Apps\notifications\Services;

use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Core\Http\Kernel;

/** Port of api/services/line_service.py (LINE Messaging API push). */
final class Line
{
    /** @var list<array{to:string, messages:array}> pushes made (tests / no token) */
    public static array $sent = [];

    public static function target(?string $explicit = null): string
    {
        foreach ([$explicit, env('LINE_NOTIFY_TARGET_ID'), env('LINE_GROUP_ID'), env('LINE_NOTIFY_GROUP_ID'), env('LINE_DEFAULT_NOTIFY_USER_ID')] as $t) {
            if (is_string($t) && $t !== '') {
                return $t;
            }
        }
        return '';
    }

    public static function accessToken(): string
    {
        return (string) (env('LINE_ACCESS_TOKEN') ?: env('LINE_CHANNEL_ACCESS_TOKEN') ?: '');
    }

    public static function push(string $to, array $messages): array
    {
        $token = self::accessToken();
        self::$sent[] = ['to' => $to, 'messages' => $messages];
        if ($token === '') {
            return ['status' => 'mock', 'message' => 'LINE_ACCESS_TOKEN is not configured.'];
        }
        $ch = curl_init('https://api.line.me/v2/bot/message/push');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            CURLOPT_POSTFIELDS => json_encode(['to' => $to, 'messages' => $messages], JSON_UNESCAPED_UNICODE),
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($code === 200) {
            return ['status' => 'success', 'response' => $body !== '' ? json_decode($body, true) : []];
        }
        Kernel::log(new \RuntimeException("LINE Push Failed ({$code}): {$body} {$err}"));
        return ['status' => 'error', 'code' => $code, 'message' => $body !== '' ? $body : $err];
    }

    public static function bookingFlex(Booking $b): array
    {
        $name = $b->customer?->full_name ?? 'ลูกค้าทั่วไป';
        $phone = $b->customer?->phone_number ?? '-';
        $branch = $b->branch?->name ?? 'สาขาหลัก';
        $id = sprintf('BK-%06d', $b->pk);
        $date = $b->booking_date->format('Y-m-d');
        $time = $b->booking_time ? substr($b->booking_time, 0, 5) : '-';
        $item = trim("{$b->brand_name} {$b->model}") ?: ($b->category ?: 'สินค้าตรวจ');
        $pkg = $b->service_package ?: 'Physical Inspection';
        $price = number_format((float) ($b->price_snapshot['total'] ?? 0), 2);
        $method = ['shop' => 'ชำระหน้าร้าน', 'promptpay' => 'PromptPay', 'wallet' => 'เครดิตสมาชิก', 'transfer' => 'โอนผ่านธนาคาร', 'cash' => 'เงินสด', 'credit_card' => 'บัตรเครดิต'][$b->payment_method] ?? ($b->payment_method ?: '-');
        $status = ['paid' => 'ชำระแล้ว', 'pending_review' => 'รอตรวจสลิป', 'unpaid' => 'ยังไม่ชำระ'][$b->payment_status] ?? ($b->payment_status ?: '-');
        $delivery = $b->delivery_method === 'shipping' ? 'จัดส่งพัสดุ' : 'มารับด้วยตัวเอง';
        $row = static fn (string $label, string $text, string $color = '#1E293B', bool $bold = false, bool $wrap = false): array => [
            'type' => 'box', 'layout' => 'horizontal', 'contents' => [
                ['type' => 'text', 'text' => $label, 'size' => 'xs', 'color' => '#64748B', 'flex' => 2],
                array_filter(['type' => 'text', 'text' => $text, 'size' => 'xs', 'color' => $color, 'weight' => $bold ? 'bold' : null, 'flex' => 5, 'wrap' => $wrap ?: null], fn ($v) => $v !== null),
            ],
        ];
        return [
            'type' => 'flex',
            'altText' => "📋 มีการจองคิวใหม่! {$id} ({$name})",
            'contents' => [
                'type' => 'bubble', 'size' => 'mega',
                'header' => ['type' => 'box', 'layout' => 'vertical', 'backgroundColor' => '#1E293B', 'paddingAll' => '15px', 'contents' => [
                    ['type' => 'text', 'text' => '📋 TRUST LAB • NEW BOOKING', 'weight' => 'bold', 'color' => '#F59E0B', 'size' => 'xs'],
                    ['type' => 'text', 'text' => "คิวจองใหม่ #{$id}", 'weight' => 'bold', 'color' => '#FFFFFF', 'size' => 'lg', 'margin' => 'xs'],
                ]],
                'body' => ['type' => 'box', 'layout' => 'vertical', 'spacing' => 'md', 'contents' => [
                    $row('ลูกค้า', "{$name} ({$phone})", '#1E293B', true, true),
                    $row('นัดหมาย', "{$date} เวลา {$time} น.", '#2563EB', true),
                    $row('สาขา', $branch),
                    ['type' => 'separator', 'margin' => 'md'],
                    $row('สินค้า', "[{$b->category}] {$item}", '#1E293B', true, true),
                    $row('แพ็กเกจ', $pkg),
                    $row('ยอดรวม', "฿{$price} ({$status} / {$method})", '#059669', true, true),
                    $row('การจัดส่ง', $delivery),
                ]],
            ],
        ];
    }

    /** @var (callable(string, array): array{0:int,1:array})|null test double for HTTPS calls to LINE */
    public static $http = null;

    /** LINE Login channel id shown on the login page (old default 2006394541). */
    public static function loginChannelId(): string
    {
        return (string) (env('LINE_CHANNEL_ID') ?: env('LINE_CLIENT_ID') ?: '2006394541');
    }

    private static function call(string $url, array $options): array
    {
        if (self::$http !== null) {
            return (self::$http)($url, $options);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10] + $options);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode($body, true) ?: []];
    }

    /**
     * line_service.get_line_user_profile(): exchange a LINE Login code for the user's profile.
     * Unlike the old code there is no made-up "mock" profile when the channel is not set up.
     *
     * @return array{status:string, line_user_id?:string, display_name?:string, picture_url?:string, message?:string}
     */
    public static function profileFromCode(string $code, string $redirectUri): array
    {
        $id = (string) (env('LINE_CHANNEL_ID') ?: env('LINE_CLIENT_ID') ?: '');
        $secret = (string) (env('LINE_CHANNEL_SECRET') ?: env('LINE_CLIENT_SECRET') ?: '');
        if ($id === '' || $secret === '') {
            return ['status' => 'error', 'message' => 'ยังไม่ได้ตั้งค่า LINE Login (LINE_CHANNEL_ID / LINE_CHANNEL_SECRET)'];
        }
        try {
            [$status, $token] = self::call('https://api.line.me/oauth2/v2.1/token', [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'client_id' => $id, 'client_secret' => $secret]),
            ]);
            if ($status !== 200 || empty($token['access_token'])) {
                return ['status' => 'error', 'message' => (string) ($token['error_description'] ?? 'Failed to exchange LINE code')];
            }
            [$status, $profile] = self::call('https://api.line.me/v2/profile', [CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']]]);
            if ($status !== 200) {
                return ['status' => 'error', 'message' => 'Failed to fetch LINE profile'];
            }
            return ['status' => 'success', 'line_user_id' => (string) ($profile['userId'] ?? ''), 'display_name' => (string) ($profile['displayName'] ?? ''),
                'picture_url' => (string) ($profile['pictureUrl'] ?? ''), 'status_message' => (string) ($profile['statusMessage'] ?? '')];
        } catch (\Throwable $e) {
            Kernel::log($e);
            return ['status' => 'error', 'message' => 'LINE Login ขัดข้อง กรุณาลองใหม่'];
        }
    }

    /**
     * views.send_line_flex_message(): certificate result card pushed to the customer's LINE.
     * Without a channel token the old code only pretended to send (returned true).
     */
    public static function certificateFlex(string $to, \Apps\certificates\Models\Certificate $cert): bool
    {
        if ((string) (env('LINE_CHANNEL_ACCESS_TOKEN') ?: '') === '') {
            self::$sent[] = ['to' => $to, 'messages' => []];
            return true;
        }
        $status = (string) $cert->cert_status;
        $label = [
            'authentic' => 'AUTHENTIC – ผ่านเกณฑ์',
            'fake' => 'NOT AUTHENTICATED – ไม่ผ่านเกณฑ์การรับรองความแท้',
            'inconclusive' => 'UNABLE TO AUTHENTICATE – ข้อมูลหรือผลตรวจไม่เพียงพอที่จะสรุป',
        ][$status] ?? strtoupper($status);
        $color = ['fake' => '#EF4444', 'revoked' => '#6B7280', 'expired' => '#F59E0B'][$status] ?? '#10B981';
        $job = $cert->job;
        $brand = $job ? (string) $job->brand : 'แบรนด์เนม';
        $model = $job ? (string) $job->model : 'ทั่วไป';
        $row = static fn (string $k, string $v): array => ['type' => 'box', 'layout' => 'baseline', 'spacing' => 'sm', 'contents' => [
            ['type' => 'text', 'text' => $k, 'color' => '#aaaaaa', 'size' => 'sm', 'flex' => 2],
            ['type' => 'text', 'text' => $v, 'weight' => 'bold', 'size' => 'sm', 'color' => '#333333', 'flex' => 3],
        ]];
        $contents = [
            'type' => 'bubble',
            'header' => ['type' => 'box', 'layout' => 'vertical', 'contents' => [
                ['type' => 'text', 'text' => 'TRUST LAB THAILAND', 'weight' => 'bold', 'color' => '#D4AF37', 'size' => 'md'],
                ['type' => 'text', 'text' => 'Luxury Authentication Results', 'size' => 'xs', 'color' => '#aaaaaa'],
            ]],
            'body' => ['type' => 'box', 'layout' => 'vertical', 'contents' => [
                ['type' => 'text', 'text' => 'ใบรับรองผลเลขที่: ' . $cert->cert_code, 'size' => 'xs', 'color' => '#888888', 'margin' => 'sm'],
                ['type' => 'box', 'layout' => 'vertical', 'margin' => 'lg', 'spacing' => 'sm', 'contents' => [$row('แบรนด์ / Brand', $brand), $row('รุ่น / Model', $model)]],
                ['type' => 'box', 'layout' => 'vertical', 'margin' => 'xl', 'backgroundColor' => $color, 'cornerRadius' => 'md', 'paddingAll' => 'md', 'contents' => [
                    ['type' => 'text', 'text' => 'ผลการตรวจ: ' . $label, 'color' => '#ffffff', 'weight' => 'bold', 'align' => 'center', 'size' => 'sm'],
                ]],
            ]],
            'footer' => ['type' => 'box', 'layout' => 'vertical', 'spacing' => 'sm', 'contents' => [
                ['type' => 'button', 'style' => 'primary', 'color' => '#111111', 'height' => 'sm', 'action' => [
                    'type' => 'uri', 'label' => 'ตรวจสอบใบรับรองออนไลน์', 'uri' => settings('PUBLIC_SITE_URL') . '/verify?id=' . $cert->cert_code,
                ]],
            ]],
        ];
        $res = self::push($to, [['type' => 'flex', 'altText' => "แจ้งผลตรวจสินค้า {$brand}: {$label}", 'contents' => $contents]]);
        return $res['status'] === 'success';
    }

    /** send_line_booking_notification(): flex card + up to 3 customer photos to the staff group. */
    public static function bookingNotification(Booking $b, ?string $target = null): array
    {
        $to = self::target($target);
        if ($to === '') {
            return ['status' => 'mock', 'message' => 'LINE_NOTIFY_TARGET_ID is not configured.'];
        }
        $messages = [self::bookingFlex($b)];
        $base = rtrim((string) (env('BACKEND_BASE_URL') ?: settings('SITE_URL')), '/');
        foreach (BookingPhoto::objects()->filter(['booking' => $b, 'photo_type' => 'customer'])->orderBy('id')->limit(3) as $p) {
            if ($p->photo === '') {
                continue;
            }
            $url = preg_replace('#^http://#', 'https://', $base . '/media/' . ltrim($p->photo, '/'));
            $messages[] = ['type' => 'image', 'originalContentUrl' => $url, 'previewImageUrl' => $url];
        }
        return self::push($to, $messages);
    }
}
