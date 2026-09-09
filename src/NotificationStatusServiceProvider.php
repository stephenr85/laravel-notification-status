<?php

namespace Rushing\NotificationStatus;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Rushing\NotificationStatus\Console\ReplayCommand;
use Rushing\NotificationStatus\Console\SweepCommand;
use Rushing\NotificationStatus\Contracts\RetryPolicy;
use Rushing\NotificationStatus\Listeners\RecordsNotificationStatus;
use Rushing\NotificationStatus\Policies\AttemptCappedRetryPolicy;

class NotificationStatusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/notification-status.php', 'notification-status');

        $this->app->bind(RetryPolicy::class, function ($app) {
            $class = config('notification-status.retry_policy', AttemptCappedRetryPolicy::class);

            return $app->make($class);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/notification-status.php' => config_path('notification-status.php'),
        ], 'notification-status-config');

        $this->publishes([
            __DIR__.'/../database/migrations/shared/create_notification_statuses_table.php.stub' => $this->publishedMigrationPath(),
        ], 'notification-status-migrations');

        // Global-by-default recorder. Config can scope/ignore; the master
        // 'record.enabled' switch is also honored inside the subscriber.
        if (config('notification-status.record.enabled', true)) {
            Event::subscribe(RecordsNotificationStatus::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                ReplayCommand::class,
                SweepCommand::class,
            ]);
        }

        $this->registerReplayRoutes();
    }

    /**
     * loadMigrationsFrom needs to see the .php.stub; register the directory but
     * publish under a timestamped .php name.
     *
     * Published under migrations/shared/, not the central-only root: the recorder is a
     * global `Event::subscribe`, so `NotificationSending`/`Sent`/`Failed` fire from
     * whatever context (central or tenant) sent the notification. A central-only table
     * is reachable but wrong from tenant context via Postgres's `,public` search_path
     * fallback — same failure mode this estate already fixed once for
     * `compliance_rules`/`knowledge_events`/`concepts`. `shared/` (picked up by
     * beam-tenancy's `registerSharedMigrationsPath()` in both the central and tenant
     * migration passes) exists identically in both, so status rows always land on
     * whichever connection was actually current.
     */
    protected function publishedMigrationPath(): string
    {
        $directory = database_path('migrations/shared');
        $suffix = '_create_notification_statuses_table.php';

        // Resolve onto a copy the host already has, so re-publishing is idempotent. Without this the
        // path below mints a FRESH timestamp on every publish, and `publishes()` runs at boot, so a
        // host that already tracks this migration silently gets a SECOND file creating the same table
        // — which is what a clean `composer setup` was producing. spatie/laravel-package-tools does
        // this same same-stem lookup in `generateMigrationName()`; this package hand-rolls its
        // destination and so has to do it too.
        //
        // Earliest match wins, so the answer is stable once a host has (as some do) accumulated more
        // than one copy. Returning an existing path also means `vendor:publish --force` OVERWRITES
        // that file rather than adding another — deliberate, and the same bargain package-tools makes,
        // but it is why --force must not be pointed at a host-authored variant of this table.
        $existing = glob($directory.'/*'.$suffix);

        if ($existing !== false && $existing !== []) {
            sort($existing);

            return $existing[0];
        }

        return $directory.'/'.date('Y_m_d_His').$suffix;
    }

    protected function registerReplayRoutes(): void
    {
        if (! config('notification-status.http.enabled', false)) {
            return;
        }

        Route::group([
            'prefix' => config('notification-status.http.prefix', 'notification-status'),
            'middleware' => config('notification-status.http.middleware', ['web', 'auth']),
        ], function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/replay.php');
        });
    }
}
