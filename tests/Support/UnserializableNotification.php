<?php

namespace Rushing\NotificationStatus\Tests\Support;

use Closure;
use Illuminate\Notifications\Notification;

/**
 * Carries a closure — cannot be PHP-serialized — so it is tracked but marked
 * replayable:false. Routes to the failing channel so a row is written.
 */
class UnserializableNotification extends Notification
{
    public Closure $callback;

    public function __construct()
    {
        $this->callback = fn () => 'nope';
    }

    public function via($notifiable): array
    {
        return ['failing'];
    }
}
