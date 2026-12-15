<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Actions\Logout;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Requests\IpLocation;
use Datalogix\Guardian\Testing\Fixtures\Actions\ChangePassword;
use Datalogix\Guardian\Testing\Fixtures\BareGuard;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\Framework\Livewire\Pages\ActiveSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

function activeSessions(): AuthenticatedSessions
{
    return app(AuthenticatedSessions::class);
}

/**
 * Logs the user in here, after a session of the same user in another browser.
 */
function loggedInTwiceWithAnOldToken(): User
{
    $user = test()->createUser(['password' => Hash::make('secret123'), 'remember_token' => 'old-token']);

    activeSessions()->start(Guardian::getCurrentOrDefaultFortress(), $user);
    session()->forget('guardian.default.session-token');

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    return $user;
}

function otherSessionId(): int
{
    return collect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), Guardian::user()))
        ->firstWhere('current', false)['id'];
}

test('logging in starts a session', function () {
    $this->freezeSecond();

    $user = $this->createUser(['password' => Hash::make('secret123')]);

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    $sessions = activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
    expect($sessions)->toHaveCount(1);
    expect($sessions[0]['current'])->toBeTrue();
    expect($sessions[0]['last_active']['ago'])->toEndWith('ago');
    expect($sessions[0]['logged_in']['ago'])->toEndWith('ago');
    expect((string) $sessions[0]['created_at'])->toBe(now()->format('Y-m-d H:i:s'));
    expect($sessions[0]['remembered'])->toBeFalse();
});

test('a session tells it was remembered', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123', 'remember' => true], true);

    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user)[0]['remembered'])->toBeTrue();
});

test('an idle session is no longer listed but a remembered one is', function () {
    $user = $this->createUser();
    $fortress = Guardian::getCurrentOrDefaultFortress();
    activeSessions()->start($fortress, $user);
    session()->forget('guardian.default.session-token');
    activeSessions()->start($fortress, $user, remembered: true);
    session()->forget('guardian.default.session-token');

    $this->travel(config('session.lifetime') + 1)->minutes();

    // Its "remember me" cookie can still log it back in: it must stay to be logged out.
    expect(array_column(activeSessions()->list($fortress, $user), 'remembered'))->toBe([true]);
});

test('a session keeps where it logged in from', function () {
    IpLocation::using(fn (string $ip) => 'São Paulo, BR');
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user)[0]['location'])->toBe('São Paulo, BR');
});

test('logging out ends the session', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    app(Logout::class)();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});

test('logging out the other sessions needs the password confirmed', function () {
    $user = loggedInTwiceWithAnOldToken();

    expect(fn () => app(LogoutSessions::class)($user))->toThrow(PasswordConfirmationException::class);
});

test('the other sessions are logged out but this one', function () {
    $user = loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();

    expect(app(LogoutSessions::class)($user))->toBe(1);

    $sessions = activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
    expect($sessions)->toHaveCount(1);
    expect($sessions[0]['current'])->toBeTrue();
    // A "remember me" cookie of the other browser would log it back in.
    expect($user->fresh()->remember_token)->not->toBe('old-token');
});

test('this browser stays remembered with the new token', function () {
    $user = loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();
    $recaller = Guardian::auth()->getRecallerName();
    $this->app['request']->cookies->set($recaller, $user->getKey().'|old-token|hash');

    app(LogoutSessions::class)($user);

    $queued = app('cookie')->queued($recaller);
    expect($queued)->not->toBeNull();
    expect($queued->getValue())->toContain('|'.$user->fresh()->remember_token.'|');
});

test('a browser not remembered gets no cookie', function () {
    $user = loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();
    app('cookie')->unqueue(Guardian::auth()->getRecallerName());

    app(LogoutSessions::class)($user);

    expect(app('cookie')->queued(Guardian::auth()->getRecallerName()))->toBeNull();
});

test('one session is logged out by its id', function () {
    $user = loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();

    expect(app(LogoutSessions::class)($user, otherSessionId()))->toBe(1);
    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user))->toHaveCount(1);
    // Not logged in with "remember me": the token, shared by every browser, stays.
    expect($user->fresh()->remember_token)->toBe('old-token');
});

test('logging out a remembered session ends its remember me', function () {
    $user = $this->createUser(['password' => Hash::make('secret123'), 'remember_token' => 'old-token']);
    activeSessions()->start(Guardian::getCurrentOrDefaultFortress(), $user, remembered: true);
    session()->forget('guardian.default.session-token');
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
    Guardian::markPasswordConfirmed();

    expect(app(LogoutSessions::class)($user, otherSessionId()))->toBe(1);
    expect($user->fresh()->remember_token)->not->toBe('old-token');
});

test('logging in with remember me marks the session', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123'], remember: true);

    expect((bool) DB::table('guardian_authenticated_sessions')->value('remembered'))->toBeTrue();
});

test('this session cannot be logged out by its id', function () {
    $user = loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();
    $current = collect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user))->firstWhere('current', true)['id'];

    expect(app(LogoutSessions::class)($user, $current))->toBe(0);
    expect($user->fresh()->remember_token)->toBe('old-token');
});

test('a logged out session is logged out on its next request', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
    DB::table('guardian_authenticated_sessions')->update(['revoked_at' => now()]);

    $this->get('/account/sessions')->assertRedirect(url('/login'));

    $this->assertGuest();
});

test('a session logged in before the feature is started on its next request', function () {
    $this->actingAs($this->createUser());

    $this->get('/account/sessions')->assertOk();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);
});

test('a session logged in before the feature ends once the user is logged out everywhere', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    Guardian::logoutEverywhere($user);

    $this->get('/account/sessions')->assertRedirect(url('/login'));

    $this->assertGuest();
});

test('a session logged in after the user was logged out everywhere is started', function () {
    $user = $this->createUser();
    Guardian::logoutEverywhere($user);

    $this->travel(1)->seconds();
    Auth::login($user);

    $this->get('/account/sessions')->assertOk();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);
});

test('changing the password logs the other sessions out', function () {
    $user = loggedInTwiceWithAnOldToken();

    app(ChangePassword::class)($user, 'new-password-123');

    $sessions = activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
    expect($sessions)->toHaveCount(1);
    expect($sessions[0]['current'])->toBeTrue();
});

test('pruning deletes logged out and idle sessions', function () {
    $user = loggedInTwiceWithAnOldToken();
    DB::table('guardian_authenticated_sessions')->where('id', otherSessionId())->update(['revoked_at' => now()]);
    $this->travel(2 * config('session.lifetime') + 1)->minutes();
    activeSessions()->start(Guardian::getCurrentOrDefaultFortress(), $user);

    $this->artisan('guardian:prune')->assertSuccessful();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);
});

test('pruning keeps a remembered session for its days', function () {
    $user = $this->createUser();
    activeSessions()->start(Guardian::getCurrentOrDefaultFortress(), $user, remembered: true);
    $this->travel(config('guardian-sessions.prune.remembered_sessions_days') - 1)->days();

    $this->artisan('guardian:prune')->assertSuccessful();
    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);

    $this->travel(2)->days();

    $this->artisan('guardian:prune')->assertSuccessful();
    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});

test('pruning takes the days of the remembered sessions from the command', function () {
    $user = $this->createUser();
    activeSessions()->start(Guardian::getCurrentOrDefaultFortress(), $user, remembered: true);
    $this->travel(8)->days();

    $this->artisan('guardian:prune', ['--days' => ['sessions=10']])->assertSuccessful();
    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(1);

    $this->artisan('guardian:prune', ['--days' => ['sessions=7']])->assertSuccessful();
    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});

test('pruning keeps a session idle only on the routes of the fortress', function () {
    loggedInTwiceWithAnOldToken();
    $this->travel(config('session.lifetime') + 1)->minutes();

    $this->artisan('guardian:prune')->assertSuccessful();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(2);
});

test('the livewire page logs the other sessions out', function () {
    loggedInTwiceWithAnOldToken();
    Guardian::markPasswordConfirmed();

    Livewire::test(ActiveSessions::class)
        ->call('logout')
        ->assertRedirect(url('/account/sessions'));

    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), Guardian::user()))->toHaveCount(1);
})->group('livewire');

test('the livewire page sends to the password confirmation', function () {
    loggedInTwiceWithAnOldToken();

    Livewire::test(ActiveSessions::class)
        ->call('logout', otherSessionId())
        ->assertRedirect(url('/confirm-password'));
})->group('livewire');

test('a session keeps when and from where it was last active', function () {
    $this->freezeSecond();

    $user = $this->createUser(['password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    $this->travel(AuthenticatedSessions::TOUCH_INTERVAL + 1)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Other browser'])->get('/account/sessions')->assertOk();

    $row = DB::table('guardian_authenticated_sessions')->first();
    expect($row->last_ip_address)->toBe('203.0.113.9');
    expect($row->last_user_agent)->toBe('Other browser');
    expect((string) $row->last_active_at)->toBe(now()->format('Y-m-d H:i:s'));
});

test('a session keeps the origin of its login', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);
    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);
    $loggedIn = DB::table('guardian_authenticated_sessions')->first();

    $this->travel(AuthenticatedSessions::TOUCH_INTERVAL + 1)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Other browser'])->get('/account/sessions')->assertOk();

    // Taken elsewhere, a session would otherwise look as if it had always been there.
    $row = DB::table('guardian_authenticated_sessions')->first();
    expect($row->ip_address)->toBe($loggedIn->ip_address);
    expect($row->user_agent)->toBe($loggedIn->user_agent);
    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user)[0]['ip_address'])->toBe($loggedIn->ip_address);
    expect(activeSessions()->list(Guardian::getCurrentOrDefaultFortress(), $user)[0]['last_ip_address'])->toBe('203.0.113.9');
});

test('the livewire page logs nothing out without a user', function () {
    Livewire::test(ActiveSessions::class)
        ->call('logout')
        ->assertNoRedirect();
})->group('livewire');

test('a guard without a provider still logs the other sessions out', function () {
    $user = $this->createUser(['remember_token' => 'old-token']);
    // Without a provider, but with the user logged in: a password is only confirmed for a logged-in user.
    Auth::extend('bare', fn () => new class($user->getKey()) extends BareGuard
    {
        public function __construct(private readonly int|string $userId) {}

        public function id(): int|string
        {
            return $this->userId;
        }
    });
    config(['auth.guards.bare' => ['driver' => 'bare']]);
    $fortress = Fortress::make()->id('bare')->guard('bare')->plugin(SessionsPlugin::make());
    Guardian::setCurrentFortress($fortress);
    activeSessions()->start($fortress, $user);
    session()->forget('guardian.bare.session-token');
    Guardian::markPasswordConfirmed();

    expect(app(LogoutSessions::class)($user))->toBe(1);

    // No provider to rotate it with: the sessions still end.
    expect($user->fresh()->remember_token)->toBe('old-token');
});
