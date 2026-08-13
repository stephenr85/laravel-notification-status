<?php

namespace Rushing\NotificationStatus\Tests;

use Illuminate\Notifications\ChannelManager;
use Orchestra\Testbench\TestCase as Orchestra;
use Rushing\NotificationStatus\NotificationStatusServiceProvider;
use Rushing\NotificationStatus\Tests\Support\FailingChannel;
use Rushing\NotificationStatus\Tests\Support\FlakyChannel;
use Rushing\NotificationStatus\Tests\Support\SucceedingChannel;
use Rushing\NotificationStatus\Tests\Support\TestNotifiable;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            NotificationStatusServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        SucceedingChannel::$sends = 0;
        FailingChannel::$sends = 0;
        FlakyChannel::$failuresRemaining = 0;

        // Register the custom test channels on Laravel's ChannelManager.
        $manager = $this->app->make(ChannelManager::class);
        $manager->extend('succeeding', fn () => new SucceedingChannel);
        $manager->extend('failing', fn () => new FailingChannel);
        $manager->extend('flaky', fn () => new FlakyChannel);
    }

    protected function defineDatabaseMigrations(): void
    {
        $migration = require __DIR__.'/../database/migrations/shared/create_notification_statuses_table.php.stub';
        $migration->up();

        TestNotifiable::bootMigration();
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }
}
