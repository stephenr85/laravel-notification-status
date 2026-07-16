<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;

class FlakyNotification extends Notification
{
    public function __construct(public string $body = 'flaky') {}

    public function via($notifiable): array
    {
        return ['flaky'];
    }
}
