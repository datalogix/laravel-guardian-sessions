<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Logout;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make()), Fortress::make()->admin()->plugin(SessionsPlugin::make())]);
});

test('logging out ends the sessions of every fortress of this browser', function () {
    $user = $this->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('admin'), $user);

    app(Logout::class)();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});

test('logging out the others everywhere keeps every fortress of this browser', function () {
    $user = $this->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('admin'), $user);

    expect(app(AuthenticatedSessions::class)->revokeOthersEverywhere($user))->toBe(0);
    expect(DB::table('guardian_authenticated_sessions')->whereNotNull('revoked_at')->count())->toBe(0);
});
