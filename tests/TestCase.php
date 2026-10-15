<?php

namespace Datalogix\GuardianSessions\Tests;

use Datalogix\GuardianPluginKit\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianSessions\SessionsServiceProvider;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function setUp(): void
    {
        // Each test has its own database: a table found by the last one may be missing here.
        AuthenticatedSessions::flushState();

        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), SessionsServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        if ($this->usesFixtureViews()) {
            $app['view']->prependNamespace('guardian', __DIR__.'/Fixtures/views/guardian');
        }

        parent::getEnvironmentSetUp($app);
    }

    protected function packageMigrationPaths(): array
    {
        return [
            dirname(__DIR__).'/database/migrations/2026_01_01_000005_create_authenticated_sessions_table.php',
            ...parent::packageMigrationPaths(),
        ];
    }
}
