<?php

namespace Rushing\NotificationStatus\Enums;

enum NotificationDeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case GivenUp = 'given_up';

    /**
     * Terminal states are never re-dispatched and never transition again.
     */
    public function isTerminal(): bool
    {
        return $this === self::Sent || $this === self::GivenUp;
    }

    /**
     * Only failed rows are candidates for retry evaluation / replay.
     */
    public function isRetryable(): bool
    {
        return $this === self::Failed;
    }
}
