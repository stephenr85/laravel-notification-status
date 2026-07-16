<?php

use Illuminate\Support\Facades\Notification;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Tests\Support\SucceedingNotification;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;

it('skips notifications on the ignore list', function () {
    config(['notification-status.record.ignore' => [SucceedingNotification::class]]);

    $user = TestNotifiable::create(['email' => 'i@example.test']);
    Notification::send($user, new SucceedingNotification);

    expect(NotificationStatus::count())->toBe(0);
});

it('skips channels outside the allowlist', function () {
    config(['notification-status.record.channels' => ['mail']]);

    $user = TestNotifiable::create(['email' => 'j@example.test']);
    Notification::send($user, new SucceedingNotification); // routes to 'succeeding'

    expect(NotificationStatus::count())->toBe(0);
});

it('does not store the serialized instance when serialize_for_replay is false', function () {
    config(['notification-status.record.serialize_for_replay' => false]);

    $user = TestNotifiable::create(['email' => 'k@example.test']);
    Notification::send($user, new SucceedingNotification);

    $row = NotificationStatus::first();

    expect($row)->not->toBeNull()
        ->and($row->replayable)->toBeFalse()
        ->and($row->notification)->toBeNull();
});
