<?php

namespace Rushing\NotificationStatus\Tests;

class HttpTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // Opt into the HTTP replay endpoint, sans auth for the test.
        $app['config']->set('notification-status.http.enabled', true);
        $app['config']->set('notification-status.http.middleware', []);
    }
}
