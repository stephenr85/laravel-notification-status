<?php

namespace Rushing\NotificationStatus\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Rushing\NotificationStatus\Enums\NotificationDeliveryStatus;

/**
 * The durable delivery ledger row: one per (notification, notifiable, channel).
 *
 * @property string $id
 * @property string $notification_id
 * @property string $notification_type
 * @property string $channel
 * @property string|null $notifiable_type
 * @property string|null $notifiable_id
 * @property NotificationDeliveryStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $notification
 * @property Carbon|null $queued_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $given_up_at
 */
class NotificationStatus extends Model
{
    use HasUuids, MassPrunable;

    /**
     * All writes come from the recorder / replay, never user input.
     *
     * @var array<int, string>
     */
    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'status' => NotificationDeliveryStatus::class,
        'attempts' => 'integer',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
        'given_up_at' => 'datetime',
    ];

    public function getTable()
    {
        return config('notification-status.table_names.notification_statuses', 'notification_statuses');
    }

    public function getConnectionName()
    {
        return config('notification-status.database.connection') ?? $this->connection;
    }

    /**
     * Resolve the configured (swappable) ledger model class.
     */
    public static function resolveModelClass(): string
    {
        return config('notification-status.models.notification_status', static::class);
    }

    /**
     * A fresh query on the configured (swappable) ledger model.
     */
    public static function resolveModel(): self
    {
        $class = static::resolveModelClass();

        return new $class;
    }

    /**
     * A notification row is replayable only if its serialized instance was stored.
     */
    public function getReplayableAttribute(): bool
    {
        return $this->notification !== null;
    }

    /**
     * Laravel Prunable window.
     */
    public function prunable()
    {
        $days = (int) config('notification-status.prune_after_days', 90);

        return static::where('created_at', '<=', now()->subDays($days));
    }
}
