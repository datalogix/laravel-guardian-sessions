<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\Concerns\ForgetsSessions;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ForgetsSessions::class);

defineEnvironment(function ($app) {
    $app['config']->set('guardian.forget_deleted_users', false);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

test('the config turns it off', function () {
    $user = $this->createUser();
    $this->loggedIn($user);

    $user->delete();

    expect($this->sessionsOf($user))->toBe(1);
});
