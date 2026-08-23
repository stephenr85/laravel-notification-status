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
    | AT A BEAM HOST, LEAVE THIS OFF. splicewire/laravel-beam-notifications registers this
    | ledger as a particle resource and mounts `replay` as a particle op, which is that
    | estate's door onto the same Job — with its authorization, its declared shapes and its
    | ?async convention. Turning this on there stands up a second, ungated-by-beam door onto
    | one operation and is what makes beam's `particle.operation-bypass` audit fire on the
    | route below. That finding names a HOST misconfiguration; the remedy is to turn this
    | back off, never to annotate this package's controller with a beam attribute — this
    | package has never heard of beam and must not start.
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
