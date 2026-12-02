<?php

declare(strict_types=1);

namespace Apps\jobs\Services;

use Apps\accounts\Models\Branch;
use Apps\accounts\Models\StaffUser;
use Apps\bookings\Models\Booking;
use Apps\bookings\Models\BookingPhoto;
use Apps\bookings\Services\BookingFlow;
use Apps\catalog\Models\ServiceType;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Services\CertificateIssuer;
use Apps\jobs\Models\Job;
use Apps\jobs\Serializers\JobSerializer;
use Apps\notifications\Services\Mailer;
use Apps\notifications\Services\StaffOutbox;
use Core\Db\DB;
use Core\Forms\ValidationError;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Storage\Base64Image;

/**
 * Port of the inspection parts of api/workflows.py (job_update, photo_export) and
 * api/views.py (job_photos). Each public method runs in one transaction like @transaction.atomic.
 */
final class JobFlow
{
    /** Python str() of a JSON value, so "expert_instruction": null still becomes "None" like before. */
    public static function pyStr(mixed $v): string
    {
        return match (true) {
            $v === null => 'None',
            $v === true => 'True',
            $v === false => 'False',
            is_scalar($v) => (string) $v,
            default => json_encode($v, JSON_UNESCAPED_UNICODE),
        };
    }

    /** views.resolve_job_pk(): "TL2612-B-0084" -> 84, "84" -> 84. */
    public static function resolvePk(string $pk): ?int
    {
        $v = $pk;
        if (str_starts_with(strtoupper($pk), 'TL')) {
            $parts = explode('-', $pk);
            $v = end($parts);
        }
        return preg_match('/^\s*[+-]?\d+\s*$/', $v) ? (int) $v : null;
    }

    /** UTC isoformat() of an aware datetime, as Python printed it (microseconds only when set). */
    public static function isoUtc(\DateTimeInterface $dt): string
    {
        $u = \DateTimeImmutable::createFromInterface($dt)->setTimezone(new \DateTimeZone('UTC'));
        return $u->format('Y-m-d\TH:i:s') . ((int) $u->format('u') !== 0 ? $u->format('.u') : '') . '+00:00';
    }

    /** PUT/POST jobs/<pk> (workflows.job_update): stage, result, expert, tag; issues the certificate. */
    public static function update(Request $request, string $pk): array
    {
        return DB::atomic(function () use ($request, $pk): array {
            $data = $request->data();
            try {
                $job = Job::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->selectForUpdate()->first();
            } catch (\Throwable) {
                $job = null;
            }
            if ($job === null) {
                throw new ValidationError('ไม่พบรายการสั่งงานนี้');
            }
            if ($job->booking_id) {
                Booking::objects()->filter(['pk' => $job->booking_id])->selectForUpdate()->first();
            }
            if ($job->status === 'cancelled') {
                throw new ValidationError('งานถูกยกเลิกแล้ว');
            }
            $previous = [$job->status, $job->result, $job->expert_source];
            $result = array_key_exists('result', $data) ? $data['result'] : $job->result;
            if ($result === 'pending') {
                $result = null;
            }
            $state = array_key_exists('status', $data) ? $data['status'] : $job->status;
            if (!in_array($state, ['pending', 'in_progress', 'completed'], true)
                || !in_array($result, [null, '', 'authentic', 'fake', 'inconclusive'], true)) {
                throw new ValidationError('สถานะหรือผลตรวจไม่ถูกต้อง; กรณีตรวจไม่ได้ให้ขอยกเลิก');
            }
            if ($state === 'completed' && !in_array($result, ['authentic', 'fake', 'inconclusive'], true)) {
                throw new ValidationError('กรุณาระบุผลตรวจ');
            }
            $hasCert = Certificate::objects()->filter(['job' => $job])->exists();
            if ($hasCert && ($result !== $job->result || $state !== $job->status)) {
                throw new ValidationError('งานมีใบรับรองแล้ว กรุณาเพิกถอนและตรวจทานก่อนเปลี่ยนผล');
            }
            if (!empty($data['payment_status']) && $data['payment_status'] !== $job->payment_status) {
                throw new ValidationError('กรุณารับชำระผ่านหน้าตรวจการเงิน');
            }
            $job->expert_instruction = array_key_exists('expert_instruction', $data)
                ? self::pyStr($data['expert_instruction'])
                : (string) ($job->expert_instruction ?: '');
            $job->status = $state;
            $job->result = $result;
            if (array_key_exists('tag_code', $data)) {
                $job->tag_code = trim(self::pyStr($data['tag_code']));
            }

            $expertId = $data['expert_id'] ?? null;
            if (!empty($expertId)) {
                $parts = explode('-', self::pyStr($expertId));
                $last = trim((string) end($parts));
                if (preg_match('/^[+-]?\d+$/', $last)) {
                    $expert = StaffUser::objects()->filter(['pk' => (int) $last])->first();
                    if ($expert !== null) {
                        $job->result_recorded_by = $expert;
                        $job->expert_source = $expert->full_name ?: $expert->username;
                    }
                }
            } elseif (!empty($data['expert_source'])) {
                $job->expert_source = trim(self::pyStr($data['expert_source']));
            } elseif (!$job->result_recorded_by_id) {
                $job->result_recorded_by = $request->user;
            }

            $job->save();
            if ($state === 'completed' && in_array($result, ['authentic', 'fake'], true) && $job->service_package !== 'photo_review') {
                CertificateIssuer::issue($job);
            }
            if ($state === 'completed') {
                Mailer::inspectionResult($job);
            }
            WorkflowLog::record($request->user, 'inspection', null, $job, ['result' => $result, 'status' => $state, 'expert_source' => $job->expert_source]);
            if ($previous !== [$job->status, $job->result, $job->expert_source]) {
                StaffOutbox::queue('job:' . $job->pk . ':updated:' . self::isoUtc($job->updated_at), 'job_updated',
                    ['job_id' => $job->pk, 'booking_id' => $job->booking_id, 'status' => $job->status, 'result' => $job->result]);
            }
            if ($job->booking_id && $state === 'completed') {
                $booking = $job->booking;
                $booking->status = 'completed';
                $booking->save(['status']);
            }
            return JobSerializer::toArray($job);
        });
    }

    /** POST certificates (workflows.certificate_create): issue the certificate of a finished job. */
    public static function issueCertificate(Request $request): array
    {
        return DB::atomic(function () use ($request): array {
            $data = $request->data();
            $jobId = $data['job_id'] ?? null;
            if (empty($jobId)) {
                throw new ValidationError('กรุณาระบุ job_id');
            }
            $job = Job::objects()->filter(['pk' => BookingFlow::pkValue($jobId)])->selectForUpdate()->first()
                ?? throw HttpException::notFound('No Job matches the given query.');
            try {
                $cert = DB::atomic(fn () => CertificateIssuer::issue($job, isset($data['cert_code']) ? self::pyStr($data['cert_code']) : null));
            } catch (\Core\Db\IntegrityError) {
                throw new ValidationError('เลขใบเซอร์ซ้ำ กรุณาใช้เลขอื่น');
            }
            WorkflowLog::record($request->user, 'issue_certificate', null, $job, ['cert_code' => $cert->cert_code]);
            return \Apps\certificates\Services\CertificatePresenter::toArray($cert);
        });
    }

    /**
     * views.job_photos: GET a flat photo list, POST base64 staff photos (bad images are skipped).
     * A job without a booking gets an empty completed booking first, as before.
     */
    public static function photos(Request $request, string $pk): array
    {
        $id = self::resolvePk($pk);
        $job = $id !== null ? Job::objects()->filter(['pk' => $id])->first() : null;
        if ($job === null) {
            throw HttpException::notFound('No Job matches the given query.');
        }
        if (!$job->booking_id) {
            $local = new \DateTimeImmutable('now', local_tz());
            $booking = Booking::create([
                'customer' => $job->customer,
                // The old code left the branch out (its column cannot be empty); use the first branch.
                'branch' => Branch::objects()->orderBy('id')->first(),
                'booking_date' => $local->format('Y-m-d'),
                'booking_time' => $local->format('H:i:s'),
                'service_type' => ServiceType::objects()->orderBy('id')->first(),
                'status' => 'completed',
            ]);
            $job->booking = $booking;
            $job->save();
        }
        if ($request->method === 'POST') {
            $photos = $request->data()['photos'] ?? [];
            $dir = BookingPhoto::meta()->field('photo')->uploadDirectory();
            foreach (is_array($photos) ? $photos : [] as $b64) {
                try {
                    BookingPhoto::create(['booking' => $job->booking, 'photo' => Base64Image::store(is_string($b64) ? $b64 : '', $dir), 'photo_type' => 'staff']);
                } catch (\Throwable) {
                    // The old view skipped photos it could not read.
                }
            }
            return [['status' => 'success'], 201];
        }
        $out = [];
        foreach (BookingPhoto::objects()->filter(['booking' => $job->booking])->orderBy('uploaded_at', 'id') as $p) {
            if ($p->photo !== '') {
                $out[] = ['photo_id' => $p->id, 'photo_url' => $request->absoluteUrl('/media/' . ltrim($p->photo, '/'))];
            }
        }
        return [$out, 200];
    }

    /** GET jobs/<pk>/photos-export (workflows.photo_export): ZIP of job.txt + every booking photo. */
    public static function exportPhotos(string $pk): array
    {
        $job = Job::objects()->filter(['pk' => BookingFlow::pkValue($pk)])->first()
            ?? throw HttpException::notFound('No Job matches the given query.');
        if (!$job->booking_id) {
            throw new ValidationError('ไม่พบภาพของงานนี้');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'tlzip');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        $zip->addFromString('job.txt', "Job {$job->pk}\n{$job->brand} {$job->model}\nSerial: " . ($job->serial_number ?: '-') . "\n");
        $root = rtrim((string) settings('MEDIA_ROOT'), '/\\');
        foreach (BookingPhoto::objects()->filter(['booking' => $job->booking])->orderBy('id') as $p) {
            $file = $root . '/' . ltrim($p->photo, '/');
            if ($p->photo === '' || !is_file($file)) {
                continue; // the old code stopped with a server error on a missing file
            }
            $parts = explode('.', $p->photo);
            $zip->addFromString("{$p->photo_type}-{$p->pk}." . end($parts), (string) file_get_contents($file));
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return [$bytes, "job-{$job->pk}-photos.zip"];
    }
}
