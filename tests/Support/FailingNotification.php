<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Illuminate\Notifications\Notification;

class FailingNotification extends Notification
{
    public function __construct(public string $body = 'boom') {}

    public function via($notifiable): array
    {
        return ['failing'];
    }
}
