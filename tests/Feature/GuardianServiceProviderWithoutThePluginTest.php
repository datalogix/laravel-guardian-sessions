<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()]);
});

test('the migration is not loaded without the plugin', function () {
    expect(implode('|', $this->loadedMigrations()))->not->toContain('create_authenticated_sessions_table');
});
