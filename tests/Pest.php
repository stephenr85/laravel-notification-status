<?php

use Illuminate\Support\Facades\Notification;
use Rushing\NotificationStatus\Tests\HttpTestCase;
use Rushing\NotificationStatus\Tests\TestCase;

uses(TestCase::class)->in('Unit');
uses(TestCase::class)->in('Feature');
uses(HttpTestCase::class)->in('Http');

/**
 * Laravel's NotificationSender fires NotificationFailed and then re-throws the
 * channel exception to the synchronous caller. Our recorder has already run by
 * then, so swallow the expected throw and assert on the ledger afterwards.
 */
function sendExpectingFailure(mixed $notifiable, object $notification): void
{
    try {
        Notification::send($notifiable, $notification);
    } catch (Throwable $e) {
        // expected — the recorder captured NotificationFailed before the re-throw
    }
}
