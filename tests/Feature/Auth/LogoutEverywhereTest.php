<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\LoggingOut;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

/**
 * Logs the user in here, after a session of the same user in another browser.
 */
function loggedInTwice(): User
{
    $user = test()->createUser(['password' => Hash::make('secret123')]);

    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    session()->forget('guardian.default.session-token');

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    return $user;
}

it('ends every session', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    expect(Guardian::logoutEverywhere($user))->toBe(1);

    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->count())->toBe(0);
    $this->assertAccountEventRecorded(AccountEvent::LoggedOutEverywhere, $user, ['count' => 1]);

    // The session of that login ends on its next request.
    $this->get('/account/sessions')->assertRedirect(url('/login'));
    $this->assertGuest();
});

test('the command counts the sessions it logs out', function () {
    $user = $this->createUser(['email' => 'jane@example.com', 'password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    $this->artisan('guardian:logout', ['users' => ['jane@example.com']])
        ->expectsOutput('Logged out jane@example.com (1 session(s)).')
        ->doesntExpectOutputToContain('Nothing logs the open sessions out')
        ->assertSuccessful();
});

test('revoking the access everywhere ends this session too', function () {
    $user = loggedInTwice();

    event($event = new RevokingAccess(Guardian::getCurrentOrDefaultFortress(), $user, everywhere: true));

    expect($event->loggedOutSessionCount())->toBe(2);
    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->count())->toBe(0);
});

test('revoking the access of the others keeps this session', function () {
    $user = loggedInTwice();

    event(new RevokingAccess(Guardian::getCurrentOrDefaultFortress(), $user));

    expect(DB::table('guardian_authenticated_sessions')->whereNotNull('revoked_at')->count())->toBe(1);
    $sessions = app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user);
    expect($sessions)->toHaveCount(1);
    expect($sessions[0]['current'])->toBeTrue();
});

test('revoking the other access ends the other sessions and keeps this one', function () {
    $user = loggedInTwice();

    Guardian::revokeOtherAccess($user);

    expect(DB::table('guardian_authenticated_sessions')->whereNotNull('revoked_at')->count())->toBe(1);
    $sessions = app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user);
    expect($sessions)->toHaveCount(1);
    expect($sessions[0]['current'])->toBeTrue();
    expect(app(AuthenticatedSessions::class)->check(Guardian::getCurrentOrDefaultFortress(), $user))->toBeTrue();
});

test('logging out ends the session of this browser only', function () {
    $user = loggedInTwice();

    event(new LoggingOut(Guardian::getCurrentOrDefaultFortress(), $user));

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);
    expect(collect(app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user))->contains('current', true))->toBeFalse();
});
