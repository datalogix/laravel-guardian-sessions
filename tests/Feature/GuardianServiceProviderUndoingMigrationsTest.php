<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->argv = $_SERVER['argv'];
    $_SERVER['argv'] = ['artisan', 'migrate:rollback'];

    $this->withFortresses(fn (): array => [Fortress::make()->basic()]);
});

afterEach(function () {
    $_SERVER['argv'] = $this->argv;
});

test('rolling back finds the migration once no fortress uses the plugin', function () {
    $paths = implode('|', $this->loadedMigrations());

    expect($paths)->toContain('create_authenticated_sessions_table')->toContain('add_browser_hash_column_to_authenticated_sessions_table');
});
