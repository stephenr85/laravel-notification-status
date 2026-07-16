<?php

use Rushing\NotificationStatus\Models\NotificationStatus;
use Rushing\NotificationStatus\Policies\AttemptCappedRetryPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | The ledger model is swappable (Spatie convention). Subclass the base
    | model, repoint this key, and add columns/relations without forking the
    | package. Resolved at runtime via NotificationStatus::resolveModel().
    |
    */
    'models' => [
        'notification_status' => NotificationStatus::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Table names
    |--------------------------------------------------------------------------
    */
    'table_names' => [
        'notification_statuses' => 'notification_statuses',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | Null falls back to the model's / application's default connection. Set
    | this if the ledger should live on a specific (e.g. central) connection.
    |
    */
    'database' => [
        'connection' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry policy seam
    |--------------------------------------------------------------------------
    |
    | The first-class differentiator. Container-resolved; swap for your own
    | implementation of Rushing\NotificationStatus\Contracts\RetryPolicy.
    | The shipped default is deliberately dumb — the point is the seam.
    | See examples/TemporalRelevanceRetryPolicy.php for the thesis policy.
    |
    */
    'retry_policy' => AttemptCappedRetryPolicy::class,
    'max_attempts' => 10,

    /*
    |--------------------------------------------------------------------------
    | Recording scope
    |--------------------------------------------------------------------------
    |
    | 'enabled'              — master switch for the event subscriber.
    | 'channels'             — allowlist of channels, or ['*'] for all.
    | 'ignore'               — notification FQCNs to skip entirely.
    | 'serialize_for_replay' — false => track-only, never store the instance
    |                          (every row becomes replayable:false).
    |
    */
    'record' => [
        'enabled' => true,
        'channels' => ['*'],
        'ignore' => [],
        'serialize_for_replay' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Replay dispatch target
    |--------------------------------------------------------------------------
    */
    'replay' => [
        'connection' => null,
        'queue' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional HTTP replay endpoint (off by default)
    |--------------------------------------------------------------------------
    |
    | Opt-in so a headless deploy (no SSH) can trigger replay over HTTP.
    | Guarded by the configured middleware; documented as a seam, not
    | force-mounted.
    |
    */
    'http' => [
        'enabled' => false,
        'middleware' => ['web', 'auth'],
        'prefix' => 'notification-status',
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention (Laravel Prunable)
    |--------------------------------------------------------------------------
    */
    'prune_after_days' => 90,

];
