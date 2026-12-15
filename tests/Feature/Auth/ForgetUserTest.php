<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\Concerns\ForgetsSessions;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ForgetsSessions::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

test('forget user deletes the sessions of the user only', function () {
    $user = $this->createUser();
    $other = $this->createUser();
    $this->loggedIn($user);
    $this->loggedIn($other);

    Guardian::forgetUser($user);

    expect($this->sessionsOf($user))->toBe(0);
    expect($this->sessionsOf($other))->toBe(1);
});

test('deleting the user forgets its sessions', function () {
    $user = $this->createUser();
    $this->loggedIn($user);

    $user->delete();

    expect($this->sessionsOf($user))->toBe(0);
});
