<?php

namespace Rushing\NotificationStatus\Policies;

use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Models\NotificationStatus;

/**
 * The shipped default: retry while attempts are under the configured cap.
 *
 * Deliberately dumb — the point is the seam, not the default. For a policy
 * that encodes temporal-relevance × durability, see
 * examples/TemporalRelevanceRetryPolicy.php.
 */
class AttemptCappedRetryPolicy implements RetryPolicy
{
    public function shouldRetry(NotificationStatus $status): bool
    {
        $max = (int) config('notification-status.max_attempts', 10);

        return $status->attempts < $max;
    }
}
