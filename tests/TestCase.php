<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const TEST_DATABASE = 'plugme_test';

    /**
     * Refuse to run outside the test database. This happens before any trait
     * can migrate or empty tables.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['db']->connection();

        if (! $app->environment('testing')
            || $connection->getDriverName() !== 'pgsql'
            || $connection->getDatabaseName() !== self::TEST_DATABASE) {
            throw new RuntimeException(sprintf(
                'Tests need APP_ENV=testing and the PostgreSQL database %s. Found %s, %s, %s.',
                self::TEST_DATABASE,
                $app->environment(),
                $connection->getDriverName(),
                $connection->getDatabaseName(),
            ));
        }

        return $app;
    }
}
