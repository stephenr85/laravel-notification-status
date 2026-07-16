<?php

use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Policies\AttemptCappedRetryPolicy;

it('retries while attempts are under the cap and gives up at the cap', function () {
    config(['notification-status.max_attempts' => 3]);

    $policy = new AttemptCappedRetryPolicy;

    $under = new NotificationStatus(['attempts' => 2]);
    $at = new NotificationStatus(['attempts' => 3]);
    $over = new NotificationStatus(['attempts' => 5]);

    expect($policy->shouldRetry($under))->toBeTrue()
        ->and($policy->shouldRetry($at))->toBeFalse()
        ->and($policy->shouldRetry($over))->toBeFalse();
});
