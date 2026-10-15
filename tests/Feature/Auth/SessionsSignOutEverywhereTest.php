<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Events\SignedOutEverywhere;
use Datalogix\Guardian\Events\SigningOut;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

class SessionsSignOutEverywhereTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    /**
     * Signs the user in here, after a session of the same user in another browser.
     */
    protected function signedInTwice()
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
        session()->forget('guardian_session_default');

        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        return $user;
    }

    public function test_it_ends_every_session_and_counts_them(): void
    {
        Event::fake([SignedOutEverywhere::class]);
        $user = $this->createUser(['password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $this->assertSame(1, Guardian::signOutEverywhere($user));

        $this->assertSame(0, DB::table('authenticated_sessions')->whereNull('revoked_at')->count());
        Event::assertDispatched(SignedOutEverywhere::class, fn ($event) => $event->sessions === 1);
    }

    public function test_revoking_the_access_everywhere_ends_this_session_too(): void
    {
        $user = $this->signedInTwice();

        event($event = new RevokingAccess(Guardian::getCurrentOrDefaultFortress(), $user, everywhere: true));

        $this->assertSame(2, $event->sessions());
        $this->assertSame(0, DB::table('authenticated_sessions')->whereNull('revoked_at')->count());
    }

    public function test_revoking_the_access_of_the_others_keeps_this_session(): void
    {
        $user = $this->signedInTwice();

        event(new RevokingAccess(Guardian::getCurrentOrDefaultFortress(), $user));

        $this->assertSame(1, DB::table('authenticated_sessions')->whereNotNull('revoked_at')->count());
        $sessions = app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['current']);
    }

    public function test_signing_out_ends_the_session_of_this_browser_only(): void
    {
        $user = $this->signedInTwice();

        event(new SigningOut(Guardian::getCurrentOrDefaultFortress(), $user));

        $this->assertSame(1, DB::table('authenticated_sessions')->count());
        $this->assertFalse(collect(app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user))->contains('current', true));
    }
}
