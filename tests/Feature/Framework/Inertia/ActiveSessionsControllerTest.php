<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\Framework\Inertia\Controllers\ActiveSessionsController;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(SessionsPlugin::make())->default()]);
});

function loggedInWithAnotherSession(): User
{
    $user = test()->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    test()->actingAs($user)->withSession([]);

    return $user;
}

it('renders the sessions', function () {
    loggedInWithAnotherSession();
    session()->forget('guardian.default.session-token');

    $response = $this->inertiaGet('/account/sessions');

    $this->assertInertiaPage($response, 'Guardian/ActiveSessions', [
        'endpoints.destroy-others' => url('/account/sessions'),
    ]);
    expect($response->json('props.sessions'))->toHaveCount(2);
    expect(collect($response->json('props.sessions'))->where('current', true)->count())->toBe(1);
    expect($response->json('props.sessions.0.remembered'))->toBeFalse();
    expect($response->json('props.sessions.0.created_at'))->not->toBeNull();
    expect($response->json('props.sessions.0.last_ip_address'))->not->toBeNull();
});

test('logout others keeps this session', function () {
    loggedInWithAnotherSession();
    session()->forget('guardian.default.session-token');
    $this->inertiaGet('/account/sessions');
    Guardian::markPasswordConfirmed();

    $this->inertiaDelete('/account/sessions')->assertRedirect(url('/account/sessions'))->assertSessionHas('status');

    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->count())->toBe(1);
    $this->assertAuthenticated();
});

test('logout asks for the password first', function () {
    loggedInWithAnotherSession();
    $id = (int) DB::table('guardian_authenticated_sessions')->value('id');

    $this->inertiaDelete("/account/sessions/{$id}")->assertRedirect(url('/confirm-password'));
});

test('logging out a session that is gone goes back', function () {
    loggedInWithAnotherSession();
    Guardian::markPasswordConfirmed();

    $this->from('/account/sessions')->inertiaDelete('/account/sessions/999')
        ->assertRedirect(url('/account/sessions'))
        ->assertSessionMissing('status');
});

test('without a user nothing is logged out', function () {
    expect(app(ActiveSessionsController::class)->logoutOthers(request()))->toBeInstanceOf(RedirectResponse::class);
    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});
