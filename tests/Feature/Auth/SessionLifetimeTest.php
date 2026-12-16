<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\Concerns\LogsInForALifetime;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

const LIFETIME_COOKIE = 'guardian_default_lifetime';

uses(LogsInForALifetime::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()
        ->authenticatedRoutes('dashboard', fn () => Route::get('dashboard', fn () => 'the dashboard'))
        ->plugin(SessionsPlugin::make(absoluteLifetimeDays: 30))]);
});

test('a browser stays logged in within the days', function () {
    $this->login();

    $this->travel(29)->days();

    $this->get('/dashboard')->assertOk();
});

test('a browser is logged out once the days pass', function () {
    $this->login();

    $this->travel(31)->days();

    $this->get('/dashboard')->assertRedirect(url('/login'))->assertCookieExpired(LIFETIME_COOKIE);
    $this->assertGuest();
});

test('a session logged in before the limit starts now', function () {
    $this->actingAs($this->createUser());

    $this->get('/dashboard')->assertOk();
    $this->travel(31)->days();

    $this->get('/dashboard')->assertRedirect(url('/login'));
});

test('remember me keeps the time of the login', function () {
    $this->login(remember: true);
    $recaller = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    $loggedInAt = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === LIFETIME_COOKIE);
    $this->sessionEnded();

    $this->travel(20)->days();
    $this->withCookie($recaller->getName(), $recaller->getValue())->withCookie(LIFETIME_COOKIE, $loggedInAt->getValue())
        ->get('/dashboard')->assertOk();

    $this->sessionEnded();
    $this->travel(11)->days();
    $this->withCookie($recaller->getName(), $recaller->getValue())->withCookie(LIFETIME_COOKIE, $loggedInAt->getValue())
        ->get('/dashboard')->assertRedirect(url('/login'));
});

test('remember me without the time is logged out', function () {
    $this->login(remember: true);
    $recaller = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    $this->sessionEnded();

    $this->withCookie($recaller->getName(), $recaller->getValue())->get('/dashboard')->assertRedirect(url('/login'));
});

test('remember me with the time of another user is logged out', function () {
    $this->login();
    $ofTheAttacker = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === LIFETIME_COOKIE);
    $this->sessionEnded();
    Cookie::flushQueuedCookies();

    $this->login(remember: true);
    $recaller = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    $this->sessionEnded();

    $this->withCookie($recaller->getName(), $recaller->getValue())->withCookie(LIFETIME_COOKIE, $ofTheAttacker->getValue())
        ->get('/dashboard')->assertRedirect(url('/login'))->assertCookieExpired(LIFETIME_COOKIE);
    $this->assertGuest();
});

test('remember me with a time not signed is logged out', function () {
    $this->login(remember: true);
    $recaller = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    $this->sessionEnded();

    $this->withCookie($recaller->getName(), $recaller->getValue())->withCookie(LIFETIME_COOKIE, (string) now()->getTimestamp())
        ->get('/dashboard')->assertRedirect(url('/login'));
    $this->assertGuest();
});

test('the time of another user in the session starts over', function () {
    $this->login();
    $ofAnotherUser = session('guardian.default.lifetime-started-at');
    $this->travel(31)->days();
    $this->login();
    session()->put('guardian.default.lifetime-started-at', $ofAnotherUser);

    $this->get('/dashboard')->assertOk();
});
