<?php

use Rushing\NotificationStatus\Examples\TemporalRelevanceRetryPolicy;
use Rushing\NotificationStatus\Models\NotificationStatus;

it('gives up a stale row past the default TTL (late is worse than never)', function () {
    $policy = new TemporalRelevanceRetryPolicy; // default: 3600s TTL, 10 attempts

    $stale = new NotificationStatus([
        'attempts' => 1,
        'queued_at' => now()->subHours(2),
    ]);

    expect($policy->shouldRetry($stale))->toBeFalse();
});

it('retries a fresh row under the TTL and attempt cap', function () {
    $policy = new TemporalRelevanceRetryPolicy;

    $fresh = new NotificationStatus([
        'attempts' => 1,
        'queued_at' => now()->subSeconds(30),
    ]);

    expect($policy->shouldRetry($fresh))->toBeTrue();
});

it('gives up once the attempt cap is hit regardless of age', function () {
    $policy = new TemporalRelevanceRetryPolicy;

    $capped = new NotificationStatus([
        'attempts' => 10,
        'queued_at' => now(),
    ]);

    expect($policy->shouldRetry($capped))->toBeFalse();
});
