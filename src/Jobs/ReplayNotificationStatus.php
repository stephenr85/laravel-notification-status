<?php

namespace Rushing\NotificationStatus\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Throwable;

/**
 * The unit of replay: reconstruct one recorded notification and re-send it.
 *
 * Wrapped by both an artisan command and an optional HTTP endpoint (prod may
 * lack SSH). Re-sending re-enters the event pipeline, so the replay's own
 * outcome is recorded onto the SAME ledger row (the id is preserved), keeping
 * one row rather than forking.
 */
class ReplayNotificationStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public string $statusId) {}

    public function viaConnection(): ?string
    {
        return config('notification-status.replay.connection');
    }

    public function viaQueue(): ?string
    {
        return config('notification-status.replay.queue');
    }

    public function handle(): void
    {
        $row = NotificationStatus::resolveModel()->newQuery()->find($this->statusId);

        if ($row === null) {
            Log::warning('[notification-status] replay skipped: row not found', [
                'status_id' => $this->statusId,
            ]);

            return;
        }

        if (! $row->replayable) {
            Log::warning('[notification-status] replay skipped: replayable:false', [
                'status_id' => $row->getKey(),
                'notification_type' => $row->notification_type,
                'reason' => 'no serialized notification instance stored',
            ]);

            return;
        }

        $notifiable = $this->resolveNotifiable($row);
        if ($notifiable === null) {
            Log::warning('[notification-status] replay skipped: notifiable unresolvable', [
                'status_id' => $row->getKey(),
                'notifiable_type' => $row->notifiable_type,
                'notifiable_id' => $row->notifiable_id,
            ]);

            return;
        }

        $notification = $this->reconstruct($row);
        if ($notification === null) {
            Log::warning('[notification-status] replay skipped: notification unserializable', [
                'status_id' => $row->getKey(),
                'notification_type' => $row->notification_type,
            ]);

            return;
        }

        // Preserve the correlation id so the replay records onto the same row.
        $notification->id = $row->notification_id;

        NotificationFacade::send($notifiable, $notification);
    }

    /**
     * Resolve the notifiable live from the morph pair so model state is current.
     * Notifications routed on-demand (no model) can't be replayed to a target.
     */
    protected function resolveNotifiable(NotificationStatus $row): mixed
    {
        if ($row->notifiable_type === null || $row->notifiable_id === null) {
            return null;
        }

        $class = $this->morphClass($row->notifiable_type);
        if ($class === null || ! class_exists($class)) {
            return null;
        }

        return $class::query()->find($row->notifiable_id);
    }

    protected function morphClass(string $alias): ?string
    {
        $map = Relation::morphMap();

        if (isset($map[$alias])) {
            return $map[$alias];
        }

        return class_exists($alias) ? $alias : null;
    }

    protected function reconstruct(NotificationStatus $row): ?Notification
    {
        try {
            $notification = unserialize($row->notification);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $notification instanceof Notification ? $notification : null;
    }
}
