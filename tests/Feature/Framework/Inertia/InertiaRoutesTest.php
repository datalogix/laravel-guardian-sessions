<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\GuardianSessions\Framework\Inertia\Controllers\ActiveSessionsController;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(SessionsPlugin::make())]);
});

test('the page registers all of its endpoints', function () {
    foreach (array_keys(ActiveSessionsController::endpoints()) as $endpoint) {
        $this->assertNotNull(
            Route::getRoutes()->getByName("auth.account.sessions.{$endpoint}"),
            "auth.account.sessions.{$endpoint} is not registered"
        );
    }

    $destroy = Route::getRoutes()->getByName('auth.account.sessions.destroy');

    expect($destroy->wheres)->toBe(['session' => '[0-9]+']);
    expect($destroy->methods())->toBe(['DELETE']);
});

test('endpoints keep the page middleware', function () {
    $page = Route::getRoutes()->getByName('auth.account.sessions');
    $destroyOthers = Route::getRoutes()->getByName('auth.account.sessions.destroy-others');

    expect($destroyOthers->middleware())->toBe($page->middleware());
});

test('the page component is named after the prefix and the page', function () {
    expect(app(InertiaAdapter::class)->componentFor('active-sessions', Fortress::make()->inertia()))->toBe('Guardian/ActiveSessions');
});
