<?php

declare(strict_types=1);

namespace Core\Http;

/** JSON response (django.http.JsonResponse / DRF Response). */
class JsonResponse extends Response
{
    public function __construct(public mixed $data = [], int $status = 200, array $headers = [])
    {
        $json = json_encode(
            self::prepare($data),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
        );
        parent::__construct($json, $status, $headers + ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** Convert models, dates and other objects to plain JSON values. */
    public static function prepare(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            // DRF: local time (Asia/Bangkok), Python isoformat (microseconds only when non-zero).
            $local = \DateTimeImmutable::createFromInterface($value)->setTimezone(local_tz());
            return $local->format($local->format('u') === '000000' ? 'Y-m-d\TH:i:sP' : 'Y-m-d\TH:i:s.uP');
        }
        if ($value instanceof \JsonSerializable) {
            return self::prepare($value->jsonSerialize());
        }
        if ($value instanceof \Traversable) {
            $value = iterator_to_array($value, false);
        }
        if (is_array($value)) {
            return array_map([self::class, 'prepare'], $value);
        }
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        return $value;
    }
}
