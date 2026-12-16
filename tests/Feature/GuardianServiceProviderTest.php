<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Console\Scheduling\Schedule;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

test('the sessions migration is loaded', function () {
    expect(implode('|', $this->loadedMigrations()))->toContain('create_authenticated_sessions_table')->toContain('add_browser_hash_column_to_authenticated_sessions_table');
});

test('session pruning is scheduled daily', function () {
    $events = collect($this->app->make(Schedule::class)->events())
        ->map(fn ($event) => $event->command ?? '')
        ->implode('|');

    expect($events)->toContain('guardian:prune');
});
