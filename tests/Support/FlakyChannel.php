<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;
use RuntimeException;

/**
 * A channel that fails a set number of times, then succeeds — for exercising
 * retry/replay flipping a row from failed → sent.
 */
class FlakyChannel
{
    public static int $failuresRemaining = 0;

    public function send($notifiable, Notification $notification): void
    {
        if (self::$failuresRemaining > 0) {
            self::$failuresRemaining--;

            throw new RuntimeException('flaky channel failure');
        }
    }
}
