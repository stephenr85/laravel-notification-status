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
