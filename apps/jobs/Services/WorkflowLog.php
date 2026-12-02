<?php

declare(strict_types=1);

namespace Apps\jobs\Services;

use Apps\bookings\Models\Booking;
use Apps\jobs\Models\Job;
use Apps\jobs\Models\WorkflowEvent;

/** workflows.record(): audit row for actions done by a logged-in user. */
final class WorkflowLog
{
    public static function record(?object $actor, string $action, ?Booking $booking = null, ?Job $job = null, array $detail = []): void
    {
        if ($actor === null) {
            return;
        }
        WorkflowEvent::create(['actor' => $actor, 'action' => $action, 'booking' => $booking, 'job' => $job, 'detail' => $detail ?: new \stdClass()]);
    }
}
