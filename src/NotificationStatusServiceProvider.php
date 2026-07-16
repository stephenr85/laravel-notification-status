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
            __DIR__.'/../database/migrations/create_notification_statuses_table.php.stub' => $this->publishedMigrationPath(),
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
     */
    protected function publishedMigrationPath(): string
    {
        return database_path('migrations/'.date('Y_m_d_His').'_create_notification_statuses_table.php');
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
