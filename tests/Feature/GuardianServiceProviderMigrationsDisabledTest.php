<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;

class GuardianServiceProviderMigrationsDisabledTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('guardian.migrations', false);
    }

    public function test_the_migration_is_not_loaded_when_disabled(): void
    {
        $paths = implode('|', $this->app->make('migrator')->paths());

        $this->assertStringNotContainsString('create_authenticated_sessions_table', $paths);
    }
}
