<?php

use Illuminate\Support\Facades\Queue;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Jobs\ReplayNotificationStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Tests\Support\FlakyChannel;
use Rushing\NotificationStatus\Tests\Support\FlakyNotification;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;
use Rushing\NotificationStatus\Tests\Support\UnserializableNotification;

it('serializes a serializable notification on sending', function () {
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'r@example.test']);
    FlakyChannel::$failuresRemaining = 1;

    sendExpectingFailure($user, new FlakyNotification('data'));

    $row = NotificationStatus::first();

    expect($row->status)->toBe(NotificationDeliveryStatus::Failed)
        ->and($row->replayable)->toBeTrue()
        ->and($row->notification)->not->toBeNull();
});

it('replays a failed row onto the same row and advances it to sent', function () {
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 's@example.test']);
    FlakyChannel::$failuresRemaining = 1; // fail the first send only

    sendExpectingFailure($user, new FlakyNotification);

    $row = NotificationStatus::first();
    expect($row->status)->toBe(NotificationDeliveryStatus::Failed);

    $originalId = $row->getKey();
    $originalNotificationId = $row->notification_id;

    // Run the replay job synchronously.
    (new ReplayNotificationStatus((string) $row->getKey()))->handle();

    // Same ledger row (not a fork): id preserved, status advanced, attempts climbed.
    expect(NotificationStatus::count())->toBe(1);

    $row->refresh();

    expect($row->getKey())->toBe($originalId)
        ->and($row->notification_id)->toBe($originalNotificationId)
        ->and($row->status)->toBe(NotificationDeliveryStatus::Sent)
        ->and($row->attempts)->toBe(2)
        ->and($row->sent_at)->not->toBeNull();
});

it('marks a non-serializable notification replayable:false but still tracks it', function () {
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'u@example.test']);

    sendExpectingFailure($user, new UnserializableNotification);

    $row = NotificationStatus::first();

    // Fully tracked: status/attempts/error all recorded ...
    expect($row->status)->toBe(NotificationDeliveryStatus::Failed)
        ->and($row->attempts)->toBe(1)
        ->and($row->last_error)->not->toBeNull()
        // ... but honestly flagged as not replayable (null serialized instance).
        ->and($row->replayable)->toBeFalse()
        ->and($row->notification)->toBeNull();
});

it('replay job no-ops safely on a replayable:false row', function () {
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'v@example.test']);
    sendExpectingFailure($user, new UnserializableNotification);

    $row = NotificationStatus::first();

    // Should not throw and should leave the row untouched.
    (new ReplayNotificationStatus((string) $row->getKey()))->handle();

    expect($row->fresh()->status)->toBe(NotificationDeliveryStatus::Failed);
});

it('replay command dispatches a job for a policy-eligible failed row', function () {
    Queue::fake();
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'w@example.test']);
    FlakyChannel::$failuresRemaining = 1;
    sendExpectingFailure($user, new FlakyNotification);

    $this->artisan('notification-status:replay --status=failed')
        ->expectsOutputToContain('Dispatched 1 replay job(s).')
        ->assertSuccessful();

    Queue::assertPushed(ReplayNotificationStatus::class, 1);
});

it('replay command --dry-run reports without dispatching', function () {
    Queue::fake();
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'dry@example.test']);
    FlakyChannel::$failuresRemaining = 1;
    sendExpectingFailure($user, new FlakyNotification);

    $this->artisan('notification-status:replay --dry-run')
        ->expectsOutputToContain('Would dispatch 1 replay job(s).')
        ->assertSuccessful();

    Queue::assertNothingPushed();
});
