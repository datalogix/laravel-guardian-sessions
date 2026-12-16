<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->plugin(SessionsPlugin::make()),
        Fortress::make()->basic()->id('app')->path('app')->plugin(SessionsPlugin::make()),
    ]);
});

/**
 * Another browser of the user, logged in to both fortresses: what its session keeps.
 *
 * @return array<string, mixed>
 */
function otherBrowserOnBothFortresses(User $user, bool $rememberedOnTheOther = false): array
{
    $sessions = app(AuthenticatedSessions::class);
    $sessions->start(Guardian::getFortress('default'), $user);
    $sessions->start(Guardian::getFortress('app'), $user, $rememberedOnTheOther);
    $browser = Session::all();

    // This browser, logged in to the default fortress only.
    Session::flush();
    $sessions->start(Guardian::getFortress('default'), $user);
    test()->actingAs($user);
    Guardian::markPasswordConfirmed();

    return $browser;
}

function otherSessionOfTheDefaultFortress(User $user): int
{
    return collect(app(AuthenticatedSessions::class)->list(Guardian::getFortress('default'), $user))->firstWhere('current', false)['id'];
}

/**
 * @param  array<string, mixed>  $browser
 */
function stillLoggedInToTheApp(User $user, array $browser): bool
{
    Session::flush();
    Session::put($browser);

    return app(AuthenticatedSessions::class)->check(Guardian::getFortress('app'), $user);
}

test('logging out the other sessions ends them in every fortress of the guard', function () {
    $user = $this->createUser();
    $browser = otherBrowserOnBothFortresses($user);

    expect(app(LogoutSessions::class)($user))->toBe(1);
    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->pluck('fortress_id')->all())->toBe(['default']);
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('logging out the other sessions ends one listed only in another fortress', function () {
    $user = $this->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('app'), $user);
    $browser = Session::all();
    Session::flush();
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    expect(app(LogoutSessions::class)($user))->toBe(1);
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('logging out one session ends it in every fortress of the guard', function () {
    $user = $this->createUser();
    $browser = otherBrowserOnBothFortresses($user);

    expect(app(LogoutSessions::class)($user, otherSessionOfTheDefaultFortress($user)))->toBe(1);
    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->count())->toBe(1);
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('logging out one session remembered in another fortress ends its remember me', function () {
    $user = $this->createUser(['remember_token' => 'old-token']);
    otherBrowserOnBothFortresses($user, rememberedOnTheOther: true);

    app(LogoutSessions::class)($user, otherSessionOfTheDefaultFortress($user));

    expect($user->fresh()->remember_token)->not->toBe('old-token');
});

test('logging out one session from before the browser was kept ends only its row', function () {
    $user = $this->createUser();
    otherBrowserOnBothFortresses($user);
    DB::table('guardian_authenticated_sessions')->update(['browser_hash' => null]);

    expect(app(LogoutSessions::class)($user, otherSessionOfTheDefaultFortress($user)))->toBe(1);
    expect(DB::table('guardian_authenticated_sessions')->whereNotNull('revoked_at')->pluck('fortress_id')->all())->toBe(['default']);
});

test('the rows of this browser share it, and those of another do not', function () {
    $user = $this->createUser();
    otherBrowserOnBothFortresses($user);
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('app'), $user);

    expect(DB::table('guardian_authenticated_sessions')->distinct()->count('browser_hash'))->toBe(2);
});
