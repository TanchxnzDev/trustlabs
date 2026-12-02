<?php

declare(strict_types=1);

namespace Apps\certificates\Controllers;

use Apps\accounts\Support\Perm;
use Apps\certificates\Models\Certificate;
use Apps\certificates\Models\CertificateSendLog;
use Apps\certificates\Services\CertificateLookup;
use Apps\certificates\Services\CertificatePresenter;
use Apps\jobs\Services\JobFlow;
use Apps\notifications\Services\Line;
use Apps\notifications\Services\Mailer;
use Core\Http\HttpException;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** The old certificate API views (views.py certificate_* + workflows.certificate_create), same paths and rules. */
final class CertificateApiController
{
    private static function require(bool $ok, Request $r): void
    {
        if (!$ok) {
            throw PermissionDenied::for($r->user);
        }
    }

    private static function find(string $pk): Certificate
    {
        return CertificateLookup::resolve($pk) ?? throw HttpException::notFound('Certificate not found');
    }

    public static function logArray(CertificateSendLog $l): array
    {
        return ['id' => $l->id, 'method' => $l->method, 'recipient' => $l->recipient, 'sent_at' => $l->sent_at, 'certificate' => $l->certificate_id];
    }

    /** POST certificates (inspector): issue a certificate for a completed job. */
    public function create(Request $r): Response
    {
        self::require(Perm::isInspector($r->user), $r);
        return new JsonResponse(JobFlow::issueCertificate($r), 201);
    }

    /** GET / PUT / PATCH certificates/<pk> (staff): details, or change the certificate number. */
    public function detail(Request $r, string $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        $cert = self::find($pk);
        if (in_array($r->method, ['PUT', 'PATCH'], true)) {
            $data = $r->data();
            $raw = array_key_exists('cert_code', $data) ? $data['cert_code'] : ($data['certificate_id'] ?? '');
            $new = trim(JobFlow::pyStr($raw));
            if ($new === '') {
                return new JsonResponse(['error' => 'กรุณาระบุเลขใบเซอร์'], 400);
            }
            if (mb_strlen($new) > 50 || strpbrk($new, '/?#') !== false) {
                return new JsonResponse(['error' => 'เลขใบเซอร์ต้องไม่เกิน 50 ตัวอักษร และไม่มี / ? #'], 400);
            }
            if (Certificate::objects()->filter(['cert_code' => $new])->exclude(['pk' => $cert->pk])->exists()) {
                return new JsonResponse(['error' => 'เลขใบเซอร์นี้ถูกใช้แล้ว กรุณาใช้เลขอื่น'], 400);
            }
            $old = $cert->cert_code;
            $cert->cert_code = $new;
            $cert->save(['cert_code']);
            $job = $cert->job;
            if ($job !== null && $job->tag_code === $old) {
                $job->tag_code = $new;
                $job->save(['tag_code']);
            }
        }
        return new JsonResponse(CertificatePresenter::toArray($cert, $r));
    }

    /** POST certificates/<pk>/photos (inspector): the photo ids (in order) shown on the certificate. */
    public function photos(Request $r, string $pk): Response
    {
        self::require(Perm::isInspector($r->user), $r);
        $cert = self::find($pk);
        $ids = $r->data()['photo_ids'] ?? [];
        // Python: [int(pid) for pid in photo_ids]; a string is iterated per character.
        $items = is_string($ids) ? mb_str_split($ids) : (is_array($ids) ? array_values($ids) : null);
        $out = [];
        foreach ($items ?? [null] as $id) {
            if (is_int($id) || is_float($id) || is_bool($id)) {
                $out[] = (int) $id;
            } elseif (is_string($id) && preg_match('/^\s*[+-]?\d+\s*$/', $id)) {
                $out[] = (int) $id;
            } else {
                return new JsonResponse(['error' => 'Invalid photo IDs structure'], 400);
            }
        }
        $cert->selected_photos = $out;
        $cert->save();
        return new JsonResponse(CertificatePresenter::toArray($cert, $r));
    }

    /** GET certificates/<pk>/send-logs (staff) */
    public function sendLogs(Request $r, string $pk): array
    {
        self::require(Perm::isStaff($r->user), $r);
        $cert = self::find($pk);
        return array_map([self::class, 'logArray'], CertificateSendLog::objects()->filter(['certificate' => $cert])->orderBy('-sent_at')->toList());
    }

    /** POST certificates/<pk>/send (staff): LINE flex message or email, then a send log row. */
    public function send(Request $r, string $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        $cert = self::find($pk);
        $data = $r->data();
        $method = strtolower(JobFlow::pyStr($data['method'] ?? 'email'));
        $recipient = trim(JobFlow::pyStr($data['recipient'] ?? ''));
        if ($method === 'line' && $recipient !== '') {
            Line::certificateFlex($recipient, $cert);
        } elseif ($method === 'email') {
            Mailer::certificate($cert, $recipient);
        }
        $log = CertificateSendLog::create(['certificate' => $cert, 'method' => $method, 'recipient' => $recipient]);
        return new JsonResponse(self::logArray($log), 201);
    }

    /** POST certificates/<pk>/revoke (administrator) */
    public function revoke(Request $r, string $pk): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        $cert = self::find($pk);
        $cert->cert_status = 'revoked';
        $reason = $r->data()['reason'] ?? '';
        $cert->revoke_reason = is_string($reason) ? $reason : JobFlow::pyStr($reason);
        $cert->save();
        return CertificatePresenter::toArray($cert);
    }

    /** POST certificates/<pk>/expire (administrator) */
    public function expire(Request $r, string $pk): array
    {
        self::require(Perm::isAdministrator($r->user), $r);
        $cert = self::find($pk);
        $cert->cert_status = 'expired';
        $cert->expired_at = now();
        $cert->save();
        return CertificatePresenter::toArray($cert);
    }
}
