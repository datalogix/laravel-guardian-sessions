<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;

class GuardianServiceProviderActiveSessionsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    public function test_the_sessions_migration_is_loaded(): void
    {
        $this->assertStringContainsString('create_authenticated_sessions_table', implode('|', $this->app->make('migrator')->paths()));
    }

    public function test_session_pruning_is_scheduled_daily(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->map(fn ($event) => $event->command ?? '')
            ->implode('|');

        $this->assertStringContainsString('guardian:prune', $events);
    }
}
