<?php

namespace Rushing\NotificationStatus\Examples;

use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Models\NotificationStatus;

/**
 * The thesis policy, shipped as a documented example — NOT the bound default.
 *
 * It encodes temporal-relevance × durability: some notifications are worse late
 * than never (an OTP delivered 20 minutes late should NOT be re-sent — allow it
 * to fail past a short TTL); others must eventually land (an invoice — retry
 * hard, long horizon). Neither Laravel's flat $tries nor a dumb outbox captures
 * that a *late* send can be worse than *no* send; a per-notification policy seam
 * does.
 *
 * Bind it by setting config('notification-status.retry_policy') to this class,
 * then tune the map below for your own notification types.
 */
class TemporalRelevanceRetryPolicy implements RetryPolicy
{
    /**
     * Per-notification-type horizons.
     *
     * ttl_seconds: give up once the row is older than this (0/null = no TTL).
     * max_attempts: hard attempt cap regardless of age.
     *
     * @var array<string, array{ttl_seconds: ?int, max_attempts: int}>
     */
    protected array $horizons = [
        // OTPs are worthless late — short TTL, so a stale one is allowed to fail.
        // e.g. App\Notifications\OneTimePasscode::class => ['ttl_seconds' => 120, 'max_attempts' => 3],

        // Invoices must land — no TTL, high cap.
        // e.g. App\Notifications\InvoiceIssued::class => ['ttl_seconds' => null, 'max_attempts' => 50],
    ];

    protected array $default = ['ttl_seconds' => 3600, 'max_attempts' => 10];

    public function shouldRetry(NotificationStatus $status): bool
    {
        $horizon = $this->horizons[$status->notification_type] ?? $this->default;

        if ($status->attempts >= $horizon['max_attempts']) {
            return false;
        }

        $ttl = $horizon['ttl_seconds'] ?? null;
        if ($ttl !== null && $status->queued_at !== null) {
            $ageSeconds = now()->diffInSeconds($status->queued_at, true);
            if ($ageSeconds > $ttl) {
                // Aged out: a late delivery here is worse than no delivery.
                return false;
            }
        }

        return true;
    }
}
