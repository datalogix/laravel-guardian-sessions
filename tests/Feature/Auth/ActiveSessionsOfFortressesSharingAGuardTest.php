<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Actions\ChangePassword;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Auth;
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

/**
 * Another browser of the user, logged in to the default fortress only, then this one, logged in to it too.
 *
 * @return array<string, mixed>
 */
function otherBrowserOnTheDefaultFortress(User $user): array
{
    $sessions = app(AuthenticatedSessions::class);
    $sessions->start(Guardian::getFortress('default'), $user);
    $browser = Session::all();

    Session::flush();
    $sessions->start(Guardian::getFortress('default'), $user);
    test()->actingAs($user);
    Guardian::markPasswordConfirmed();

    return $browser;
}

test('the browser that logged the other sessions out stays logged in to the other fortresses of the guard', function () {
    $user = $this->createUser();
    $browser = otherBrowserOnTheDefaultFortress($user);
    $thisBrowser = Session::all();

    app(LogoutSessions::class)($user);

    expect(stillLoggedInToTheApp($user, $thisBrowser))->toBeTrue();
    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->distinct()->count('browser_hash'))->toBe(1);
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('changing the password keeps this browser logged in to the other fortresses of the guard', function () {
    $user = $this->createUser();
    $browser = otherBrowserOnTheDefaultFortress($user);
    $thisBrowser = Session::all();

    app(ChangePassword::class)($user, 'new-password-123');

    expect(stillLoggedInToTheApp($user, $thisBrowser))->toBeTrue();
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('logging the user out everywhere logs this browser out of the other fortresses of the guard too', function () {
    $user = $this->createUser();
    otherBrowserOnTheDefaultFortress($user);
    $thisBrowser = Session::all();

    Guardian::logoutEverywhere($user);

    expect(stillLoggedInToTheApp($user, $thisBrowser))->toBeFalse();
});

test('logging out one session ends it in every fortress of the guard', function () {
    $user = $this->createUser();
    $browser = otherBrowserOnBothFortresses($user);

    expect(app(LogoutSessions::class)($user, otherSessionOfTheDefaultFortress($user)))->toBe(1);
    expect(DB::table('guardian_authenticated_sessions')->whereNull('revoked_at')->count())->toBe(1);
    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
});

test('logging out one session logs its browser out of the fortresses of the guard it has no session in yet', function () {
    $user = $this->createUser();
    $unrelated = otherBrowserOnTheDefaultFortress($user);
    $browser = otherBrowserOnTheDefaultFortress($user);
    $thisBrowser = Session::all();
    $browserId = DB::table('guardian_authenticated_sessions')->where('token_hash', hash('sha256', data_get($browser, 'guardian.default.session-token')))->value('id');

    app(LogoutSessions::class)($user, $browserId);

    expect(stillLoggedInToTheApp($user, $browser))->toBeFalse();
    expect(stillLoggedInToTheApp($user, $thisBrowser))->toBeTrue();
    expect(stillLoggedInToTheApp($user, $unrelated))->toBeTrue();
});

test('a browser logged in again after its session was logged out is started in the other fortresses of the guard', function (bool $startingARow) {
    $user = $this->createUser();
    $browser = otherBrowserOnTheDefaultFortress($user);
    app(LogoutSessions::class)($user, otherSessionOfTheDefaultFortress($user));

    $this->travel(1)->seconds();
    Session::flush();
    Session::put($browser);
    Session::forget('guardian.default.session-token');
    Auth::login($user);

    if ($startingARow) {
        app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);
        Session::forget('guardian.guard.web.logged-in-at');
    }

    expect(app(AuthenticatedSessions::class)->check(Guardian::getFortress('app'), $user))->toBeTrue();
})->with(['starting a row' => true, 'starting none' => false]);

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
