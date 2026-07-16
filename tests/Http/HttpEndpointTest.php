<?php

use Illuminate\Support\Facades\Queue;
use Rushing\NotificationStatus\Jobs\ReplayNotificationStatus;
use Rushing\NotificationStatus\Tests\Support\FlakyChannel;
use Rushing\NotificationStatus\Tests\Support\FlakyNotification;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;

it('dispatches replay jobs over the opt-in HTTP endpoint when enabled', function () {
    Queue::fake();

    $user = TestNotifiable::create(['email' => 'http@example.test']);
    FlakyChannel::$failuresRemaining = 1;
    sendExpectingFailure($user, new FlakyNotification);

    $this->postJson('/notification-status/replay', ['status' => 'failed'])
        ->assertOk()
        ->assertJson(['dispatched' => 1]);

    Queue::assertPushed(ReplayNotificationStatus::class, 1);
});
