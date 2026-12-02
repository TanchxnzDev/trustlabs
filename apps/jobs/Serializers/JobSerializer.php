<?php

declare(strict_types=1);

namespace Apps\jobs\Serializers;

use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Serializers\BookingSerializer;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Services\CertificateIssuer;
use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;

/** The old JobSerializer output (same keys, including its habit of issuing missing certificates on read). */
final class JobSerializer
{
    public static function jobId(Job $j): string
    {
        $code = ['Bag' => 'B', 'Watch' => 'W', 'Accessories' => 'A', 'Shoes' => 'S', 'Clothes' => 'C'][$j->category] ?? 'B';
        // Django formatted the stored (UTC) timestamp here, not local time.
        return sprintf('TL%s-%s-%04d', $j->created_at->format('ym'), $code, $j->pk);
    }

    public static function toArray(Job $j): array
    {
        $customer = $j->customer;
        $booking = $j->booking;
        $cert = Certificate::objects()->filter(['job' => $j])->first();
        if ($cert === null && $j->status === 'completed' && in_array($j->result, ['authentic', 'fake'], true) && $j->service_package !== 'photo_review') {
            try {
                $cert = CertificateIssuer::issue($j);
            } catch (\Throwable) {
                $cert = null;
            }
        }
        $delivered = null;
        if ($j->shipping_status === 'delivered') {
            foreach (WorkflowEvent::objects()->filter(['job' => $j, 'action' => 'shipping'])->orderBy('-created_at') as $ev) {
                if (($ev->detail['status'] ?? null) === 'delivered') {
                    $delivered = $ev;
                    break;
                }
            }
        }
        $recorder = $j->result_recorded_by;
        return [
            'id' => $j->id,
            'job_id' => self::jobId($j),
            'booking' => $j->booking_id,
            'booking_id' => $booking !== null ? BookingSerializer::bookingId($booking) : null,
            'customer' => $j->customer_id,
            'customer_name' => $customer?->full_name,
            'customer_phone' => $customer?->phone_number,
            'customer_email' => $customer?->email ?? '',
            'customer_line' => $customer?->line_id ?? '',
            'category' => $j->category,
            'category_name' => $j->category,
            'brand' => $j->brand,
            'brand_name' => $j->brand,
            'sub_category' => $j->sub_category,
            'model' => $j->model,
            'color' => $j->color,
            'material' => $j->material,
            'serial_number' => $j->serial_number,
            'accessories' => $j->accessories,
            'notes' => $j->notes,
            'expert_instruction' => $j->expert_instruction,
            'status' => $j->status,
            'result' => $j->result,
            'queue_no' => $j->queue_no,
            'payment_method' => $j->payment_method,
            'payment_status' => $j->payment_status,
            'price' => $j->price,
            'express_service' => $j->express_service,
            'created_at' => $j->created_at,
            'updated_at' => $j->updated_at,
            'service_package' => $j->service_package,
            'price_snapshot' => $j->price_snapshot ?: new \stdClass(),
            'vat_amount' => $j->vat_amount,
            'tag_code' => $j->tag_code,
            'shipping_status' => $j->shipping_status,
            'tracking_number' => $j->tracking_number,
            'expert_source' => $j->expert_source,
            'certificate_id' => $cert !== null ? ($cert->cert_code ?: $cert->id) : null,
            'certificate_created_at' => $cert?->created_at,
            'cert_status' => $cert?->cert_status,
            'photos' => $booking !== null ? array_map([BookingSerializer::class, 'photo'], BookingPhoto::objects()->filter(['booking' => $booking])->orderBy('id')->toList()) : [],
            'branch_name' => $booking?->branch?->name ?? 'สาขาหลัก (Headquarters - Bangkok)',
            'expert_name' => $recorder !== null ? ($recorder->full_name ?: $recorder->username) : ($j->expert_source ?: 'สถาบันตรวจวิเคราะห์ TRUST LAB (Senior Specialist)'),
            'delivered_at' => $j->shipping_status !== 'delivered' ? null : ($delivered?->created_at ?? $j->updated_at),
            'delivered_by' => $j->shipping_status !== 'delivered' ? null : ($delivered?->actor !== null ? ($delivered->actor->full_name ?: $delivered->actor->username) : 'เจ้าหน้าที่หน้าร้าน (Front Desk)'),
        ];
    }
}
