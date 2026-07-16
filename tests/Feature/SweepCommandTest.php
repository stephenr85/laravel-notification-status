<?php

use Illuminate\Support\Str;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Tests\Support\FailingNotification;

function makeFailedRow(int $attempts = 5): NotificationStatus
{
    return NotificationStatus::create([
        'notification_id' => (string) Str::uuid(),
        'notification_type' => FailingNotification::class,
        'channel' => 'failing',
        'notifiable_type' => 'user',
        'notifiable_id' => '1',
        'status' => NotificationDeliveryStatus::Failed,
        'attempts' => $attempts,
        'queued_at' => now()->subHour(),
        'failed_at' => now(),
    ]);
}

it('sweeps failed rows the policy has given up on into given_up', function () {
    // A policy that gives up everything.
    app()->bind(RetryPolicy::class, fn () => new class implements RetryPolicy
    {
        public function shouldRetry(NotificationStatus $status): bool
        {
            return false;
        }
    });

    $row = makeFailedRow();

    $this->artisan('notification-status:sweep')
        ->expectsOutputToContain('Gave up 1 failed row(s).')
        ->assertSuccessful();

    $row->refresh();

    expect($row->status)->toBe(NotificationDeliveryStatus::GivenUp)
        ->and($row->given_up_at)->not->toBeNull();
});

it('leaves failed rows alone when the policy still allows retry', function () {
    app()->bind(RetryPolicy::class, fn () => new class implements RetryPolicy
    {
        public function shouldRetry(NotificationStatus $status): bool
        {
            return true;
        }
    });

    $row = makeFailedRow();

    $this->artisan('notification-status:sweep')->assertSuccessful();

    $row->refresh();

    expect($row->status)->toBe(NotificationDeliveryStatus::Failed);
});

it('does not write under --dry-run', function () {
    app()->bind(RetryPolicy::class, fn () => new class implements RetryPolicy
    {
        public function shouldRetry(NotificationStatus $status): bool
        {
            return false;
        }
    });

    $row = makeFailedRow();

    $this->artisan('notification-status:sweep --dry-run')
        ->expectsOutputToContain('Would give up 1 failed row(s).')
        ->assertSuccessful();

    expect($row->fresh()->status)->toBe(NotificationDeliveryStatus::Failed);
});
