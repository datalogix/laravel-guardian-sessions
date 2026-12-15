<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

// Before the migration of the plugin runs: nothing is kept, and logging in still works.

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

beforeEach(function () {
    Schema::drop('guardian_authenticated_sessions');
    $this->app->forgetScopedInstances();
});

test('nothing is kept or logged out', function () {
    $fortress = Guardian::getCurrentOrDefaultFortress();
    $user = $this->createUser();
    $sessions = app(AuthenticatedSessions::class);

    $sessions->start($fortress, $user);

    expect($sessions->check($fortress, $user))->toBeTrue();
    expect($sessions->list($fortress, $user))->toBe([]);
    expect($sessions->listEverywhere($user))->toBe([]);
    expect($sessions->isRemembered($fortress, $user, 1))->toBeFalse();
    expect($sessions->revoke($fortress, $user, 1))->toBeFalse();
    expect($sessions->revokeOthers($fortress, $user))->toBe(0);
    expect($sessions->revokeEverywhere($user))->toBe(0);
    expect($sessions->revokeOthersEverywhere($user))->toBe(0);
    expect($sessions->prune(30))->toBe(0);
    expect(session('guardian.default.session-token'))->toBeNull();
});

test('logging out warns that the sessions are not tracked', function () {
    expect(Guardian::getCurrentOrDefaultFortress()->getLogoutWarnings())->toBe(
        ['Sessions are not tracked yet (their table is not migrated): the ones open last until they expire.'],
    );
});
