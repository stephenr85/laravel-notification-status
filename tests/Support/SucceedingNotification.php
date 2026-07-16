<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;

class SucceedingNotification extends Notification
{
    public function __construct(public string $body = 'hello') {}

    public function via($notifiable): array
    {
        return ['succeeding'];
    }
}
