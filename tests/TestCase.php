<?php

namespace Datalogix\GuardianSessions\Tests;

use Datalogix\Guardian\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianSessions\SessionsServiceProvider;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), SessionsServiceProvider::class];
    }

    protected function fixtureViewPaths(): array
    {
        return [__DIR__.'/Fixtures/views/guardian'];
    }

    protected function packageMigrationPaths(): array
    {
        return [...$this->migrationsIn(dirname(__DIR__).'/database/migrations'), ...parent::packageMigrationPaths()];
    }
}
