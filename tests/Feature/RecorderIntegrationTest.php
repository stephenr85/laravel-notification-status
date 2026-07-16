<?php

use Illuminate\Support\Facades\Notification;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Tests\Support\FailingNotification;
use Rushing\NotificationStatus\Tests\Support\SucceedingChannel;
use Rushing\NotificationStatus\Tests\Support\SucceedingNotification;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;

// This is the load-bearing test: it dispatches a real notification through
// Laravel's own notification system (NOT a hand-built ledger row) and asserts
// the recorder observed the native NotificationSending → Sent / Failed events.

it('records pending → sent for a real notification sent through Laravel', function () {
    $user = TestNotifiable::create(['email' => 'a@example.test']);

    Notification::send($user, new SucceedingNotification('hi'));

    expect(SucceedingChannel::$sends)->toBe(1);
    expect(NotificationStatus::count())->toBe(1);

    $row = NotificationStatus::first();

    expect($row->status)->toBe(NotificationDeliveryStatus::Sent)
        ->and($row->channel)->toBe('succeeding')
        ->and($row->notification_type)->toBe(SucceedingNotification::class)
        ->and($row->notifiable_type)->toBe($user->getMorphClass())
        ->and($row->notifiable_id)->toBe((string) $user->getKey())
        ->and($row->attempts)->toBe(1)
        ->and($row->queued_at)->not->toBeNull()
        ->and($row->sent_at)->not->toBeNull()
        ->and($row->last_error)->toBeNull()
        ->and($row->notification_id)->not->toBeNull();
});

it('records pending → failed and captures the error for a real failing send', function () {
    $user = TestNotifiable::create(['email' => 'b@example.test']);

    sendExpectingFailure($user, new FailingNotification('bye'));

    $row = NotificationStatus::first();

    expect($row->status)->toBe(NotificationDeliveryStatus::Failed)
        ->and($row->failed_at)->not->toBeNull()
        ->and($row->last_error)->toContain('deliberate channel failure')
        ->and($row->attempts)->toBe(1);
});

it('uses one stable notification_id across the sending and sent events', function () {
    $user = TestNotifiable::create(['email' => 'c@example.test']);

    Notification::send($user, new SucceedingNotification);

    // A single row means Sending and Sent correlated to the same notification_id;
    // a broken correlator would produce two rows (pending + sent).
    expect(NotificationStatus::count())->toBe(1);
});

it('writes one row per notifiable on a fan-out send', function () {
    $a = TestNotifiable::create(['email' => 'x@example.test']);
    $b = TestNotifiable::create(['email' => 'y@example.test']);

    Notification::send([$a, $b], new SucceedingNotification);

    expect(NotificationStatus::count())->toBe(2)
        ->and(NotificationStatus::where('status', NotificationDeliveryStatus::Sent->value)->count())->toBe(2);
});
