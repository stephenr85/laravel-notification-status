<?php

namespace Rushing\NotificationStatus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Jobs\ReplayNotificationStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;

/**
 * Optional HTTP wrapper over the replay Job — so a headless deploy (no SSH) can
 * trigger replay. Off by default; mounted only when http.enabled is true.
 *
 * ## If you arrived here from a `particle.operation-bypass` finding
 * That audit reports a hand-wired non-CRUD route acting on the model of a registered particle
 * resource. `splicewire/laravel-beam-notifications` registers this ledger as a resource and mounts
 * `replay` as a particle op, so at a beam host this route satisfies the audit's invariant — and it
 * is only mounted there at all if the host turned `notification-status.http.enabled` on, which at a
 * beam host it should not (the particle op is that estate's door onto this same Job). The finding
 * names a host MISCONFIGURATION, and the fix is the host's config.
 *
 * The fix is NOT to move this controller onto a beam attribute. This package is deliberately
 * beam-agnostic — it subscribes to Laravel's own notification events and knows nothing about beam —
 * and annotating it would invert the family layering by making a generic recorder require
 * `splicewire/laravel-beam`. A host outside the beam estate wants this endpoint exactly as it is.
 */
class ReplayController
{
    public function __invoke(Request $request, RetryPolicy $policy): JsonResponse
    {
        $query = NotificationStatus::resolveModel()->newQuery();

        if ($id = $request->input('id')) {
            $query->whereKey($id);
        } else {
            $query->where('status', $request->input('status', NotificationDeliveryStatus::Failed->value));
        }

        if ($type = $request->input('type')) {
            $query->where('notification_type', $type);
        }

        $dispatched = 0;
        $skipped = 0;

        foreach ($query->cursor() as $row) {
            if ($row->status === NotificationDeliveryStatus::Failed && ! $policy->shouldRetry($row)) {
                $skipped++;

                continue;
            }

            if (! $row->replayable) {
                $skipped++;

                continue;
            }

            ReplayNotificationStatus::dispatch((string) $row->getKey());
            $dispatched++;
        }

        return response()->json([
            'dispatched' => $dispatched,
            'skipped' => $skipped,
        ]);
    }
}
