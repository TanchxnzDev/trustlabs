<?php

declare(strict_types=1);

namespace Apps\bookings\Serializers;

use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\certificates\Models\Certificate;
use Apps\jobs\Models\Job;
use Apps\jobs\Serializers\JobSerializer;

/** The old BookingSerializer output (same keys). */
final class BookingSerializer
{
    public static function bookingId(Booking $b): string
    {
        return sprintf('BK-%s-%03d', $b->booking_date->format('ymd'), $b->pk);
    }

    public static function photo(BookingPhoto $p): array
    {
        return ['id' => $p->id, 'photo' => '/media/' . ltrim($p->photo, '/'), 'photo_type' => $p->photo_type, 'uploaded_at' => $p->uploaded_at];
    }

    public static function toArray(Booking $b): array
    {
        $customer = $b->customer;
        $job = Job::objects()->filter(['booking' => $b])->first();
        $cert = $job !== null ? Certificate::objects()->filter(['job' => $job])->first() : null;
        $snap = is_array($b->price_snapshot) ? $b->price_snapshot : [];
        $tier = $snap['member_tier'] ?? null;
        $level = $customer?->membership_level;
        $photos = BookingPhoto::objects()->filter(['booking' => $b])->orderBy('id')->toList();

        $badge = 'general';
        if ($customer !== null) {
            if ($customer->account_type === 'corporate') {
                $badge = 'corporate';
            } elseif ($tier) {
                $badge = mb_strtolower(trim((string) $tier));
            } elseif ($level !== null) {
                $l = mb_strtolower($level->level_name);
                $badge = match (true) {
                    str_contains($l, 'partner') => 'partner',
                    str_contains($l, 'gold') => 'gold',
                    str_contains($l, 'silver') => 'silver',
                    str_contains($l, 'platinum') => 'platinum',
                    default => 'general',
                };
            }
        }
        if ($tier) {
            $type = ['general' => 'ทั่วไป', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum', 'partner' => 'Partner', 'corporate' => 'Corporate'][mb_strtolower((string) $tier)] ?? $tier;
        } else {
            $type = $level?->level_name ?? 'ทั่วไป';
        }
        $serviceType = $b->service_package ?: (function () use ($b): string {
            $name = mb_strtolower($b->service_type?->service_name ?? '');
            return match (true) {
                $name === '' => 'authentication',
                str_contains($name, 'certificate') && str_contains($name, 'auth') => 'auth_certificate',
                str_contains($name, 'certificate') => 'certificate_only',
                default => 'authentication',
            };
        })();

        return [
            'id' => $b->id,
            'booking_id' => self::bookingId($b),
            'job_id' => $job !== null ? JobSerializer::jobId($job) : null,
            'certificate_id' => $cert?->cert_code,
            'customer' => $b->customer_id,
            'customer_name' => $customer?->full_name,
            'customer_phone' => $customer?->phone_number,
            'customer_email' => $customer?->email ?? '',
            'customer_line' => $customer?->line_id ?? '',
            'customer_type' => $type,
            'customer_credit_balance' => (float) ($customer?->credit_balance ?? 0),
            'customer_discount_percent' => (float) ($level?->discount_pct ?? 0),
            'member_badge' => $badge,
            'branch' => $b->branch_id,
            'branch_name' => $b->branch?->name,
            'booking_date' => $b->booking_date->format('Y-m-d'),
            'booking_time' => $b->booking_time,
            'time_slot' => $b->booking_time ?: '10:30:00',
            'service_type' => $serviceType,
            'service_name' => $b->service_type?->service_name,
            'status' => $b->status,
            'photos' => array_map([self::class, 'photo'], $photos),
            'created_at' => $b->created_at,
            'service_package' => $b->service_package,
            'price_snapshot' => $snap ?: new \stdClass(),
            'promo_code' => $b->promo_code_id,
            'promo_code_str' => $b->promo_code_str,
            'payment_status' => $b->payment_status,
            'payment_method' => $b->payment_method,
            'inspection_result' => $job?->result,
            'category' => $b->category ?: 'BAG',
            'brand_name' => $b->brand_name,
            'brand' => $b->brand_name,
            'model' => $b->model,
            'note' => $b->note,
            'photo_count' => count($photos),
            'delivery_method' => $b->delivery_method,
            'shipping_fee' => $b->shipping_fee,
            'return_address_name' => $b->return_address_name,
            'return_phone' => $b->return_phone,
            'return_address_detail' => $b->return_address_detail,
            'return_subdistrict' => $b->return_subdistrict,
            'return_district' => $b->return_district,
            'return_province' => $b->return_province,
            'return_postal_code' => $b->return_postal_code,
            'cancel_reason' => $b->cancel_reason,
            'cancelled_at' => $b->cancelled_at,
        ];
    }
}
