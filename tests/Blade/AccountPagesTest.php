<?php

namespace Datalogix\GuardianSessions\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()
            ->emailVerification(isRequired: false)
            ->plugin(SessionsPlugin::make()),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

function login(): User
{
    $user = test()->createUser(['email' => 'me@example.com', 'email_verified_at' => now()]);
    test()->actingAs($user);

    return $user;
}

function startOtherSession(User $user): void
{
    $sessions = app(AuthenticatedSessions::class);
    $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);
    session()->forget('guardian.default.session-token');
    $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);
}

test('the active sessions', function () {
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/sessions'), [
        'Active sessions',
        "Where your account is logged in. Log out the sessions you don't recognize.",
        'This device',
    ]);
});

test('the other sessions can be logged out after asking', function () {
    startOtherSession(login());

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/sessions'), [
        'Log out',
        'Log out other sessions',
    ]);

    $this->get('/account/sessions')
        ->assertSee('wire:click="logout(', false)
        ->assertSee('wire:click="logout"', false)
        ->assertSee('wire:confirm="'.e(__('Log out this session?')).'"', false)
        ->assertSee('wire:confirm="'.e(__('Log out all other sessions?')).'"', false);
});

test('a remembered session has the badge of a session', function () {
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user, remembered: true);

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/sessions'), ['Remembered session']);
});

test('the current session is not logged out alone', function () {
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

    $this->get('/account/sessions')
        ->assertOk()
        ->assertDontSee('wire:click="logout(', false)
        ->assertDontSee(__('Log out other sessions'));
});

test('the slots are placed like those of the inertia page', function () {
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    Guardian::getCurrentOrDefaultFortress()
        ->slot('active-sessions.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('active-sessions.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/account/sessions')->assertOk()->assertSeeInOrder([
        "Where your account is logged in. Log out the sessions you don't recognize.",
        'slot: before',
        'This device',
        'slot: after',
    ], false);
});
