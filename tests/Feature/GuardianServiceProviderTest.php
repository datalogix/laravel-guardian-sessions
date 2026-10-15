<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\Tests\TestCase;

class GuardianServiceProviderTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()];
    }

    public function test_the_migration_is_not_loaded_without_the_plugin(): void
    {
        $this->assertStringNotContainsString('create_authenticated_sessions_table', implode('|', $this->app->make('migrator')->paths()));
    }
}
