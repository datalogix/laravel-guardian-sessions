<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\SessionLifetime;
use Datalogix\GuardianSessions\Tests\Concerns\LogsInForALifetime;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInForALifetime::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()
        ->authenticatedRoutes('dashboard', fn () => Route::get('dashboard', fn () => 'the dashboard'))
        ->plugin(SessionsPlugin::make())]);
});

test('there is no limit by default', function () {
    $this->login();

    $this->travel(365)->days();

    expect(SessionsPlugin::get()->getAbsoluteLifetimeDays())->toBeFalse();
    $this->get('/dashboard')->assertOk();
    expect(Guardian::isAuthenticated())->toBeTrue();
});

test('without a lifetime every browser may stay logged in', function () {
    expect(app(SessionLifetime::class)->check(Guardian::getCurrentOrDefaultFortress(), $this->createUser()))->toBeTrue();
});
