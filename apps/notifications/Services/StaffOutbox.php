<?php

declare(strict_types=1);

namespace Apps\notifications\Services;

use Apps\notifications\Models\StaffNotification;

/** notifications.queue_staff_notification(): local outbox rows, written inside the business transaction. */
final class StaffOutbox
{
    /** @param list<string> $channels */
    public static function queue(string $eventKey, string $eventType, array $payload, array $channels = ['line', 'wechat']): void
    {
        foreach ($channels as $channel) {
            StaffNotification::objects()->getOrCreate(
                ['event_key' => $eventKey, 'channel' => $channel],
                ['event_type' => $eventType, 'payload' => $payload],
            );
        }
    }
}
