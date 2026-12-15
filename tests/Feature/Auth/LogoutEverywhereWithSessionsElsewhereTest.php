<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic(), Fortress::make()->admin()->plugin(SessionsPlugin::make())]);
});

test('the command warns when the fortress does not track its sessions', function () {
    $this->createUser(['email' => 'jane@example.com']);

    $this->artisan('guardian:logout', ['users' => ['jane@example.com']])
        ->expectsOutputToContain('Nothing logs the open sessions out on their next request')
        ->assertSuccessful();
});
