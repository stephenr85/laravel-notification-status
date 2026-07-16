<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;
use RuntimeException;

/**
 * A channel that always throws. Laravel catches the throwable and fires
 * NotificationFailed with the exception in its data payload.
 */
class FailingChannel
{
    public static int $sends = 0;

    public function send($notifiable, Notification $notification): void
    {
        self::$sends++;

        throw new RuntimeException('deliberate channel failure');
    }
}
