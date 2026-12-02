<?php

declare(strict_types=1);

namespace Apps\certificates\Services;

use Apps\bookings\Models\BookingPhoto;
use Apps\certificates\Models\Certificate;
use Core\Http\Request;

/** The old CertificateSerializer output (same keys and rules). */
final class CertificatePresenter
{
    public static function toArray(Certificate $cert, ?Request $request = null, ?\DateTimeImmutable $now = null): array
    {
        $now ??= now();
        $job = $cert->job;
        $booking = $job->booking;
        $photos = $booking !== null
            ? BookingPhoto::objects()->filter(['booking' => $booking])->orderBy('id')->toList()
            : [];
        $url = static function (BookingPhoto $p) use ($request): string {
            $path = '/media/' . ltrim($p->photo, '/');
            return $request !== null ? $request->absoluteUrl($path) : $path;
        };

        $selected = is_array($cert->selected_photos) ? $cert->selected_photos : [];
        if ($selected === []) {
            $fallback = array_slice(array_values(array_filter($photos, fn ($p) => $p->photo_type === 'staff')), 0, 3);
            if ($fallback === []) {
                $fallback = array_slice($photos, 0, 3);
            }
            $selected = array_map(fn ($p) => $p->id, $fallback);
        }
        $byId = [];
        foreach ($photos as $p) {
            if ($p->photo !== '') {
                $byId[$p->id] = $p;
            }
        }
        $ordered = [];
        foreach ($selected as $id) {
            if (is_int($id) && isset($byId[$id])) {
                $ordered[] = $url($byId[$id]);
            }
        }
        $byUpload = $photos;
        usort($byUpload, fn ($a, $b) => $a->uploaded_at <=> $b->uploaded_at ?: $a->id <=> $b->id);
        $all = [];
        foreach ($byUpload as $p) {
            if ($p->photo === '') {
                continue;
            }
            $pos = array_search($p->id, $selected, true);
            $all[] = [
                'photo_id' => $p->id,
                'url' => $url($p),
                'source' => $p->photo_type,
                'selected_for_cert' => $pos === false ? 0 : 1,
                'display_order' => $pos === false ? 99 : $pos,
            ];
        }

        $validity = $cert->validity_days ?: ($job->service_package === 'cert_15d' ? 15 : 90);
        $local = fn (?\DateTimeImmutable $d) => $d === null ? null : localtime_of($d)->format('Y-m-d');
        $expire = $local($cert->expires_at) ?? $local($cert->expired_at)
            ?? localtime_of($cert->created_at)->setTime(0, 0)->modify("+{$validity} days")->format('Y-m-d');
        $status = ($cert->cert_status === 'authentic' && $cert->expires_at !== null && $now >= $cert->expires_at) ? 'expired' : $cert->cert_status;
        $code = $cert->cert_code ?: (string) $cert->id;
        $pdf = "/api/certificates/{$code}/pdf";

        return [
            'id' => $cert->id,
            'certificate_id' => $cert->cert_code,
            'job' => $cert->job_id,
            'cert_status' => $status,
            'result' => $job->result ?? '',
            'revoke_reason' => $cert->revoke_reason,
            'expired_at' => $cert->expired_at,
            'created_at' => $cert->created_at,
            'updated_at' => $cert->updated_at,
            'brand_name' => $job->brand,
            'model' => $job->model,
            'category_name' => $job->category,
            'product_category_id' => ['Bag' => 1, 'Watch' => 2, 'Clothes' => 3, 'Shoes' => 4, 'Accessories' => 5][$job->category] ?? 5,
            'issue_date' => $local($cert->created_at),
            'expire_date' => $expire,
            'validity_days' => $validity,
            'service_package' => $job->service_package ?? '',
            'serial_number' => $job->serial_number ?? '',
            'color' => $job->color,
            'material' => $job->material,
            'accessories' => $job->accessories,
            'pdf_url' => $request !== null ? $request->absoluteUrl($pdf) : $pdf,
            'price_snapshot' => $booking?->price_snapshot ?: new \stdClass(),
            'photos' => $ordered,
            'all_photos' => $all,
            'branch_name' => $booking?->branch?->name ?? 'สาขาหลัก (Headquarters - Bangkok)',
            'expert_name' => 'สถาบันตรวจวิเคราะห์ TRUST LAB (Senior Specialist)',
        ];
    }
}
