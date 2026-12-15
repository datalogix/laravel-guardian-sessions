<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\Concerns\LogsInForALifetime;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInForALifetime::class);

// Named like its guard: the time of the login of the guard, set again by "remember me", is another one.
defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->id('web')->guard('web')->default()
        ->authenticatedRoutes('dashboard', fn () => Route::get('dashboard', fn () => 'the dashboard'))
        ->plugin(SessionsPlugin::make(absoluteLifetimeDays: 30))]);
});

test('remember me keeps the time of the login of a fortress named like its guard', function () {
    $this->login(remember: true);
    $recaller = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    $loggedInAt = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === 'guardian_web_lifetime');
    $this->sessionEnded();

    $this->travel(31)->days();
    $this->withCookie($recaller->getName(), $recaller->getValue())->withCookie('guardian_web_lifetime', $loggedInAt->getValue())
        ->get('/dashboard')->assertRedirect(url('/login'));
    $this->assertGuest();
});
