<?php

namespace Rushing\NotificationStatus\Contracts;

use Rushing\NotificationStatus\Models\NotificationStatus;

interface RetryPolicy
{
    /**
     * Should a failed notification row be retried, or given up?
     *
     * Pivots available on the passed row: age (now − queued_at), attempts,
     * channel, notification_type. Return false to transition the row to
     * `given_up` (never eligible for replay).
     */
    public function shouldRetry(NotificationStatus $status): bool;
}
