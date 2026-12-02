<?php

declare(strict_types=1);

namespace Apps\certificates\Pdf;

use Apps\bookings\Models\BookingPhoto;
use Apps\certificates\Models\Certificate;
use DateTimeImmutable;

/** Everything the certificate PDF needs, detached from the database. */
final class CertificateData
{
    /**
     * @param list<PhotoData> $photos booking photos in id order
     * @param list<mixed> $selectedPhotoIds as stored in certificates.selected_photos
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $certCode,
        public readonly string $status,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly ?int $validityDays,
        public readonly array $selectedPhotoIds,
        public readonly ?string $result,
        public readonly string $category,
        public readonly string $brand,
        public readonly string $model,
        public readonly ?string $serialNumber,
        public readonly ?string $servicePackage,
        public readonly array $photos,
    ) {
    }

    public static function fromModel(Certificate $cert): self
    {
        $job = $cert->job;
        $photos = [];
        if ($job->booking_id !== null) {
            $media = rtrim((string) settings('MEDIA_ROOT'), '/\\');
            foreach (BookingPhoto::objects()->filter(['booking_id' => $job->booking_id])->orderBy('id') as $p) {
                $photos[] = new PhotoData($p->id, $p->photo_type, $p->photo !== '' ? $media . '/' . ltrim($p->photo, '/') : null);
            }
        }
        return new self(
            $cert->id,
            $cert->cert_code,
            $cert->cert_status,
            $cert->created_at,
            $cert->expires_at,
            $cert->validity_days,
            is_array($cert->selected_photos) ? $cert->selected_photos : [],
            $job->result,
            (string) $job->category,
            (string) $job->brand,
            (string) $job->model,
            $job->serial_number,
            $job->service_package,
            $photos,
        );
    }
}
