<?php

use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Tests\Support\FailingNotification;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;

it('gives up inline on failure when the policy denies a retry', function () {
    // Cap at 1 attempt: the first failure exhausts it, so the row is given up.
    config(['notification-status.max_attempts' => 1]);

    $user = TestNotifiable::create(['email' => 'g@example.test']);

    sendExpectingFailure($user, new FailingNotification);

    $row = NotificationStatus::first();

    expect($row->status)->toBe(NotificationDeliveryStatus::GivenUp)
        ->and($row->given_up_at)->not->toBeNull()
        ->and($row->failed_at)->not->toBeNull();
});

it('leaves the row failed (not given up) when the policy still allows retry', function () {
    config(['notification-status.max_attempts' => 10]);

    $user = TestNotifiable::create(['email' => 'h@example.test']);

    sendExpectingFailure($user, new FailingNotification);

    $row = NotificationStatus::first();

    expect($row->status)->toBe(NotificationDeliveryStatus::Failed)
        ->and($row->given_up_at)->toBeNull();
});
