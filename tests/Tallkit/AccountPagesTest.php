<?php

namespace Datalogix\GuardianSessions\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Status;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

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

test('the active sessions', function () {
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/sessions'), [
        'Active sessions',
        'This device',
    ], ['127.0.0.1']);
});

test('the active sessions show that the sessions were logged out', function () {
    // tallkit alerts only once the session has started, as it has on a request.
    $this->withSession([]);
    $user = login();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    Status::flash('The sessions were logged out.', 'success');

    $this->get('/account/sessions')->assertOk()
        ->assertSeeInOrder(['<h1', 'data-tallkit-alert', 'The sessions were logged out.', 'This device'], false);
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
        ->assertDontSee('logout(', false)
        ->assertDontSee(__('Log out other sessions'));
});

test('logging out other sessions asks first', function () {
    $user = login();
    $sessions = app(AuthenticatedSessions::class);
    $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);
    session()->forget('guardian.default.session-token');
    $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);

    $this->get('/account/sessions')
        ->assertSee(__('Log out other sessions'))
        ->assertSee('$tallkit.confirm(', false)
        ->assertSee(__('Log out this session?'), false)
        ->assertSee(__('Log out all other sessions?'), false)
        ->assertDontSee('wire:confirm', false);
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
