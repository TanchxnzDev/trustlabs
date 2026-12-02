<?php

declare(strict_types=1);

namespace Apps\certificates\Services;

use Apps\certificates\Models\Certificate;
use Apps\jobs\Models\Job;
use Core\Forms\ValidationError;

/** workflows.issue(job, custom_code): create or update the job's certificate. */
final class CertificateIssuer
{
    public static function issue(Job $job, ?string $customCode = null): Certificate
    {
        if (!in_array($job->service_package, ['cert_15d', 'cert_90d'], true) || $job->status !== 'completed' || !$job->result) {
            throw new ValidationError('ออกใบรับรองได้เฉพาะงานตรวจสินค้าจริงที่ตรวจเสร็จแล้ว');
        }
        $days = $job->service_package === 'cert_15d' ? 15 : 90;
        $snap = is_array($job->price_snapshot) ? $job->price_snapshot : [];
        if (!empty($snap['validity_days']) && is_numeric($snap['validity_days'])) {
            $days = (int) $snap['validity_days'];
        }
        $customCode = trim((string) $customCode);
        if (mb_strlen($customCode) > 50 || strpbrk($customCode, '/?#') !== false) {
            throw new ValidationError('เลขใบเซอร์ต้องไม่เกิน 50 ตัวอักษร และไม่มี / ? #');
        }
        if ($customCode !== '' && Certificate::objects()->filter(['cert_code' => $customCode])->exclude(['job' => $job])->exists()) {
            throw new ValidationError('เลขใบเซอร์นี้ถูกใช้แล้ว กรุณาใช้เลขอื่น');
        }
        $code = $customCode !== '' ? $customCode : 'TL-' . strtoupper(substr(bin2hex(random_bytes(16)), 0, 12));
        $status = $job->result === 'authentic' ? 'authentic' : 'unauthentic';
        [$cert, $created] = Certificate::objects()->getOrCreate(['job' => $job], [
            'cert_code' => $code,
            'cert_status' => $status,
            'validity_days' => $days,
            'expires_at' => now()->modify("+{$days} days"),
        ]);
        if (!$created) {
            if (!in_array($cert->cert_status, ['revoked', 'expired'], true) && $cert->cert_status !== $status) {
                $cert->cert_status = $status;
                $cert->save(['cert_status']);
            }
            if ($customCode !== '' && $cert->cert_code !== $customCode) {
                $cert->cert_code = $customCode;
                $cert->save(['cert_code']);
            }
        }
        return $cert;
    }
}
