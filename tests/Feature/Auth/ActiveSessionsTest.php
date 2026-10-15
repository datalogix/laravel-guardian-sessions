<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Actions\Logout;
use Datalogix\Guardian\Actions\UpdatePassword;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianSessions\Actions\SignOutSessions;
use Datalogix\GuardianSessions\Framework\Livewire\Pages\ActiveSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

class ActiveSessionsTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
    }

    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())->passwordUpdate()];
    }

    protected function withoutTheFeature(): array
    {
        return [Fortress::make()->basic()];
    }

    protected function sessions(): AuthenticatedSessions
    {
        return app(AuthenticatedSessions::class);
    }

    /**
     * Signs the user in here, after a session of the same user in another browser.
     */
    protected function signedInTwice()
    {
        $user = $this->createUser(['password' => Hash::make('secret123'), 'remember_token' => 'old-token']);

        $this->sessions()->start(Guardian::getCurrentOrDefaultFortress(), $user);
        session()->forget('guardian_session_default');

        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        return $user;
    }

    protected function otherSessionId(): int
    {
        return collect($this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), Guardian::user()))
            ->firstWhere('current', false)['id'];
    }

    public function test_signing_in_starts_a_session(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $sessions = $this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
        $this->assertStringEndsWith('ago', $sessions[0]['last_active']['ago']);
    }

    public function test_signing_out_ends_the_session(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        app(Logout::class)();

        $this->assertSame(0, DB::table('authenticated_sessions')->count());
    }

    protected function twoFortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make()), Fortress::make()->admin()->plugin(SessionsPlugin::make())];
    }

    #[WithFortresses('twoFortresses')]
    public function test_signing_out_ends_the_sessions_of_every_fortress_of_this_browser(): void
    {
        $user = $this->createUser();
        $this->sessions()->start(Guardian::getFortress('default'), $user);
        $this->sessions()->start(Guardian::getFortress('admin'), $user);

        app(Logout::class)();

        $this->assertSame(0, DB::table('authenticated_sessions')->count());
    }

    protected function twoGuards(): array
    {
        return [Fortress::make()->basic(), Fortress::make()->admin()->guard('admin')];
    }

    #[WithFortresses('twoGuards')]
    public function test_signing_out_forgets_the_remember_me_of_every_fortress_of_this_browser(): void
    {
        $recaller = Auth::guard('admin')->getRecallerName();
        $this->app['request']->cookies->set($recaller, '1|token|hash');
        $this->actingAs($this->createUser());

        app(Logout::class)();

        $this->assertTrue(app('cookie')->queued($recaller)?->isCleared() ?? false);
    }

    public function test_signing_out_the_other_sessions_needs_the_password_confirmed(): void
    {
        $user = $this->signedInTwice();

        $this->expectException(PasswordConfirmationException::class);

        app(SignOutSessions::class)($user);
    }

    public function test_the_other_sessions_are_signed_out_but_this_one(): void
    {
        $user = $this->signedInTwice();
        Guardian::markPasswordConfirmed();

        $this->assertSame(1, app(SignOutSessions::class)($user));

        $sessions = $this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
        // A "remember me" cookie of the other browser would sign it back in.
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }

    public function test_this_browser_stays_remembered_with_the_new_token(): void
    {
        $user = $this->signedInTwice();
        Guardian::markPasswordConfirmed();
        $recaller = Guardian::auth()->getRecallerName();
        $this->app['request']->cookies->set($recaller, $user->getKey().'|old-token|hash');

        app(SignOutSessions::class)($user);

        $queued = app('cookie')->queued($recaller);
        $this->assertNotNull($queued);
        $this->assertStringContainsString('|'.$user->fresh()->remember_token.'|', $queued->getValue());
    }

    public function test_a_browser_not_remembered_gets_no_cookie(): void
    {
        $user = $this->signedInTwice();
        Guardian::markPasswordConfirmed();
        app('cookie')->unqueue(Guardian::auth()->getRecallerName());

        app(SignOutSessions::class)($user);

        $this->assertNull(app('cookie')->queued(Guardian::auth()->getRecallerName()));
    }

    public function test_one_session_is_signed_out_by_its_id(): void
    {
        $user = $this->signedInTwice();
        Guardian::markPasswordConfirmed();

        $this->assertSame(1, app(SignOutSessions::class)($user, $this->otherSessionId()));
        $this->assertCount(1, $this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), $user));
        // Not signed in with "remember me": the token, shared by every browser, stays.
        $this->assertSame('old-token', $user->fresh()->remember_token);
    }

    public function test_signing_out_a_remembered_session_ends_its_remember_me(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123'), 'remember_token' => 'old-token']);
        $this->sessions()->start(Guardian::getCurrentOrDefaultFortress(), $user, remembered: true);
        session()->forget('guardian_session_default');
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);
        Guardian::markPasswordConfirmed();

        $this->assertSame(1, app(SignOutSessions::class)($user, $this->otherSessionId()));
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }

    public function test_signing_in_with_remember_me_marks_the_session(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        app(Login::class)(['login' => $user->email, 'password' => 'secret123'], remember: true);

        $this->assertTrue((bool) DB::table('authenticated_sessions')->value('remembered'));
    }

    #[WithFortresses('twoFortresses')]
    public function test_signing_out_the_others_everywhere_keeps_every_fortress_of_this_browser(): void
    {
        $user = $this->createUser();
        $this->sessions()->start(Guardian::getFortress('default'), $user);
        $this->sessions()->start(Guardian::getFortress('admin'), $user);

        $this->assertSame(0, $this->sessions()->revokeOthersEverywhere($user));
        $this->assertSame(0, DB::table('authenticated_sessions')->whereNotNull('revoked_at')->count());
    }

    public function test_this_session_cannot_be_signed_out_by_its_id(): void
    {
        $user = $this->signedInTwice();
        Guardian::markPasswordConfirmed();
        $current = collect($this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), $user))->firstWhere('current', true)['id'];

        $this->assertSame(0, app(SignOutSessions::class)($user, $current));
        $this->assertSame('old-token', $user->fresh()->remember_token);
    }

    public function test_a_signed_out_session_is_signed_out_on_its_next_request(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);
        DB::table('authenticated_sessions')->update(['revoked_at' => now()]);

        $this->get('/account/sessions')->assertRedirect(url('/login'));

        $this->assertGuest();
    }

    public function test_a_session_signed_in_before_the_feature_is_started_on_its_next_request(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/account/sessions')->assertOk();

        $this->assertSame(1, DB::table('authenticated_sessions')->count());
    }

    public function test_a_session_signed_in_before_the_feature_ends_once_the_user_is_signed_out_everywhere(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        Guardian::signOutEverywhere($user);

        $this->get('/account/sessions')->assertRedirect(url('/login'));

        $this->assertGuest();
    }

    public function test_a_session_signed_in_after_the_user_was_signed_out_everywhere_is_started(): void
    {
        $user = $this->createUser();
        Guardian::signOutEverywhere($user);

        $this->travel(1)->seconds();
        Auth::login($user);

        $this->get('/account/sessions')->assertOk();

        $this->assertSame(1, DB::table('authenticated_sessions')->count());
    }

    protected function withAnAdminFortress(): array
    {
        return [
            Fortress::make()->basic(),
            Fortress::make()->admin()->guard('admin')->plugin(SessionsPlugin::make()),
        ];
    }

    #[WithFortresses('withAnAdminFortress')]
    public function test_the_routes_of_the_application_check_the_sessions_of_the_fortress_they_name(): void
    {
        Route::middleware(['web', 'auth:admin', Guardian::getFortress('admin')->getAuthenticateSessionMiddleware()])
            ->get('/admin-dashboard', fn () => 'ok');
        $this->actingAs($this->createUser(), 'admin');

        $this->get('/admin-dashboard')->assertOk();
        $this->assertSame(['admin'], DB::table('authenticated_sessions')->pluck('fortress_id')->all());

        DB::table('authenticated_sessions')->update(['revoked_at' => now()]);

        $this->get('/admin-dashboard')->assertRedirect();
        $this->assertGuest('admin');
    }

    public function test_changing_the_password_signs_the_other_sessions_out(): void
    {
        $user = $this->signedInTwice();

        app(UpdatePassword::class)([
            'current_password' => 'secret123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $sessions = $this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
    }

    public function test_pruning_deletes_signed_out_and_idle_sessions(): void
    {
        $user = $this->signedInTwice();
        DB::table('authenticated_sessions')->where('id', $this->otherSessionId())->update(['revoked_at' => now()]);
        $this->travel(2 * config('session.lifetime') + 1)->minutes();
        $this->sessions()->start(Guardian::getCurrentOrDefaultFortress(), $user);

        $this->artisan('guardian:prune')->assertSuccessful();

        $this->assertSame(1, DB::table('authenticated_sessions')->count());
    }

    public function test_pruning_keeps_a_session_idle_only_on_the_routes_of_the_fortress(): void
    {
        $this->signedInTwice();
        $this->travel(config('session.lifetime') + 1)->minutes();

        $this->artisan('guardian:prune')->assertSuccessful();

        $this->assertSame(2, DB::table('authenticated_sessions')->count());
    }

    public function test_the_livewire_page_signs_the_other_sessions_out(): void
    {
        $this->signedInTwice();
        Guardian::markPasswordConfirmed();

        Livewire::test(ActiveSessions::class)
            ->call('signOut')
            ->assertRedirect(url('/account/sessions'));

        $this->assertCount(1, $this->sessions()->list(Guardian::getCurrentOrDefaultFortress(), Guardian::user()));
    }

    public function test_the_livewire_page_sends_to_the_password_confirmation(): void
    {
        $this->signedInTwice();

        Livewire::test(ActiveSessions::class)
            ->call('signOut', $this->otherSessionId())
            ->assertRedirect(url('/confirm-password'));
    }

    #[WithFortresses('withoutTheFeature')]
    public function test_without_the_feature_no_session_is_kept(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $this->assertSame(0, DB::table('authenticated_sessions')->count());
    }

    public function test_a_session_keeps_when_and_from_where_it_was_last_active(): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $this->travel(AuthenticatedSessions::TOUCH_INTERVAL + 1)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/account/sessions')->assertOk();

        $row = DB::table('authenticated_sessions')->first();
        $this->assertSame('203.0.113.9', $row->ip_address);
        $this->assertSame(now()->format('Y-m-d H:i:s'), (string) $row->last_active_at);
    }
}
