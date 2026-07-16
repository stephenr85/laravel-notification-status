<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;

/**
 * A channel that always succeeds. Its send() returns normally, so Laravel fires
 * NotificationSent.
 */
class SucceedingChannel
{
    public static int $sends = 0;

    public function send($notifiable, Notification $notification): void
    {
        self::$sends++;
    }
}
