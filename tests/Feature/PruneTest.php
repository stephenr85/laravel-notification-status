<?php

use Illuminate\Support\Str;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;

function makeAgedRow(int $ageDays): NotificationStatus
{
    $row = NotificationStatus::create([
        'notification_id' => (string) Str::uuid(),
        'notification_type' => 'App\\Notifications\\Whatever',
        'channel' => 'mail',
        'status' => NotificationDeliveryStatus::Sent,
        'attempts' => 1,
    ]);

    $row->created_at = now()->subDays($ageDays);
    $row->save();

    return $row;
}

it('prunes rows older than the configured retention window', function () {
    config(['notification-status.prune_after_days' => 30]);

    $old = makeAgedRow(90);
    $recent = makeAgedRow(1);

    expect(NotificationStatus::count())->toBe(2);

    (new NotificationStatus)->pruneAll();

    expect(NotificationStatus::count())->toBe(1)
        ->and(NotificationStatus::whereKey($recent->getKey())->exists())->toBeTrue()
        ->and(NotificationStatus::whereKey($old->getKey())->exists())->toBeFalse();
});
