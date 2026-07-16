<?php

namespace Rushing\NotificationStatus\Listeners;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;
use Rushing\NotificationStatus\Models\NotificationStatus;
use Throwable;

/**
 * The recorder. One subscriber over Laravel's three native notification events,
 * observing every notification on every channel without per-call opt-in.
 *
 * Row identity is (notification_id, channel, notifiable_type, notifiable_id) so
 * fan-out sends (one notification → many notifiables/channels) get one row each.
 * The correlator is $notification->id — a UUID the NotificationSender assigns
 * once per send and carries across all three events.
 */
class RecordsNotificationStatus
{
    public const MAX_ERROR_LENGTH = 1000;

    public function subscribe(Dispatcher $events): array
    {
        return [
            NotificationSending::class => 'onSending',
            NotificationSent::class => 'onSent',
            NotificationFailed::class => 'onFailed',
        ];
    }

    public function onSending(NotificationSending $event): void
    {
        if ($this->shouldIgnore($event->notification, $event->channel)) {
            return;
        }

        $row = $this->firstOrNew($event);

        if (! $row->exists) {
            $row->status = NotificationDeliveryStatus::Pending;
            $row->queued_at = now();
            $row->attempts = 0;
        }

        // Re-arm on any fresh Sending (e.g. a replay) unless already terminal-sent.
        if ($row->status !== NotificationDeliveryStatus::Sent) {
            $row->status = NotificationDeliveryStatus::Pending;
        }

        $row->attempts = ($row->attempts ?? 0) + 1;
        $row->notification = $this->serialize($event->notification);

        $row->save();
    }

    public function onSent(NotificationSent $event): void
    {
        if ($this->shouldIgnore($event->notification, $event->channel)) {
            return;
        }

        $row = $this->firstOrNew($event);

        $row->status = NotificationDeliveryStatus::Sent;
        $row->sent_at = now();
        $row->last_error = null;

        $row->save();
    }

    public function onFailed(NotificationFailed $event): void
    {
        if ($this->shouldIgnore($event->notification, $event->channel)) {
            return;
        }

        $row = $this->firstOrNew($event);

        $row->status = NotificationDeliveryStatus::Failed;
        $row->failed_at = now();
        $row->last_error = $this->extractError($event->data ?? []);

        $row->save();

        // Evaluate the RetryPolicy inline: give up straight away if not retryable.
        if (! app(RetryPolicy::class)->shouldRetry($row)) {
            $this->giveUp($row);
        }
    }

    protected function giveUp(NotificationStatus $row): void
    {
        // given_up_at is write-once; a given_up row is never re-dispatched.
        if ($row->status === NotificationDeliveryStatus::GivenUp) {
            return;
        }

        $row->status = NotificationDeliveryStatus::GivenUp;
        $row->given_up_at = now();
        $row->save();
    }

    /**
     * Resolve (or build) the single ledger row for this event's identity tuple.
     */
    protected function firstOrNew(NotificationSending|NotificationSent|NotificationFailed $event): NotificationStatus
    {
        $model = NotificationStatus::resolveModel();

        [$notifiableType, $notifiableId] = $this->morph($event->notifiable);

        return $model->newQuery()->firstOrNew([
            'notification_id' => $this->notificationId($event->notification),
            'channel' => $event->channel,
            'notifiable_type' => $notifiableType,
            'notifiable_id' => $notifiableId,
        ], [
            'notification_type' => get_class($event->notification),
        ]);
    }

    protected function notificationId(object $notification): string
    {
        // Assigned by NotificationSender before events fire. Fall back defensively.
        return (string) ($notification->id ?? spl_object_hash($notification));
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function morph(mixed $notifiable): array
    {
        if ($notifiable instanceof Model) {
            return [$notifiable->getMorphClass(), (string) $notifiable->getKey()];
        }

        // On-demand Notification::route(...) targets have no model.
        return [null, null];
    }

    /**
     * Serialize the live notification for replay, honestly. If it can't be
     * serialized (closures, unresolvable state) or serialization is disabled,
     * return null → the row is tracked but replayable:false.
     */
    protected function serialize(object $notification): ?string
    {
        if (! config('notification-status.record.serialize_for_replay', true)) {
            return null;
        }

        try {
            return serialize($notification);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function extractError(array $data): ?string
    {
        $exception = $data['exception'] ?? null;

        $message = $exception instanceof Throwable
            ? $exception->getMessage()
            : (is_string($exception) ? $exception : null);

        if ($message === null) {
            return null;
        }

        return mb_substr($message, 0, self::MAX_ERROR_LENGTH);
    }

    protected function shouldIgnore(object $notification, string $channel): bool
    {
        if (! config('notification-status.record.enabled', true)) {
            return true;
        }

        $ignore = (array) config('notification-status.record.ignore', []);
        foreach ($ignore as $fqcn) {
            if ($notification instanceof $fqcn) {
                return true;
            }
        }

        $channels = (array) config('notification-status.record.channels', ['*']);
        if (! in_array('*', $channels, true) && ! in_array($channel, $channels, true)) {
            return true;
        }

        return false;
    }
}
