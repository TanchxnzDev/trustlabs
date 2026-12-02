<?php

declare(strict_types=1);

namespace Apps\jobs\Controllers;

use Apps\accounts\Support\Perm;
use Apps\jobs\Models\Job;
use Apps\jobs\Serializers\JobSerializer;
use Apps\jobs\Services\JobFlow;
use Core\Http\JsonResponse;
use Core\Http\PermissionDenied;
use Core\Http\Request;
use Core\Http\Response;

/** The old job API views (JobListCreateView, job_update, job_photos, photo_export). */
final class JobApiController
{
    private static function require(bool $ok, Request $r): void
    {
        if (!$ok) {
            throw PermissionDenied::for($r->user);
        }
    }

    /** GET jobs?status= (staff) · POST is refused: jobs only come from a booking check-in. */
    public function index(Request $r): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        if ($r->method === 'POST') {
            return new JsonResponse(['error' => 'กรุณาสร้าง Booking พร้อมราคายืนยัน แล้วรับงานผ่าน bookings/<id>/check-in'], 409);
        }
        $qs = Job::objects()->orderBy('-created_at');
        $status = (string) ($r->query['status'] ?? '');
        if ($status !== '') {
            $qs = $qs->filter(['status' => $status]);
        }
        return new JsonResponse(array_map([JobSerializer::class, 'toArray'], $qs->toList()));
    }

    /** PUT / POST jobs/<pk> (staff) */
    public function update(Request $r, string $pk): array
    {
        self::require(Perm::isStaff($r->user), $r);
        return JobFlow::update($r, $pk);
    }

    /** GET / POST jobs/<pk>/photos (staff) */
    public function photos(Request $r, string $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        [$data, $status] = JobFlow::photos($r, $pk);
        return new JsonResponse($data, $status);
    }

    /** GET jobs/<pk>/photos-export (staff): ZIP download. */
    public function exportPhotos(Request $r, string $pk): Response
    {
        self::require(Perm::isStaff($r->user), $r);
        [$bytes, $name] = JobFlow::exportPhotos($pk);
        $res = new Response($bytes, 200, ['Content-Type' => 'application/zip']);
        $res->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"');
        return $res;
    }
}
