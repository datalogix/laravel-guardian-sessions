<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\SignedOutEverywhere;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

class SignOutEverywhereTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    public function test_it_ends_every_session(): void
    {
        Event::fake([SignedOutEverywhere::class]);
        $user = $this->createUser(['password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $this->assertSame(1, Guardian::signOutEverywhere($user));

        $this->assertSame(0, DB::table('authenticated_sessions')->whereNull('revoked_at')->count());
        Event::assertDispatched(SignedOutEverywhere::class, fn ($event) => $event->sessions === 1);

        // The session of that sign-in ends on its next request.
        $this->get('/account/sessions')->assertRedirect(url('/login'));
        $this->assertGuest();
    }

    public function test_the_command_counts_the_sessions_it_signs_out(): void
    {
        $user = $this->createUser(['email' => 'jane@example.com', 'password' => Hash::make('secret123')]);
        app(Login::class)(['login' => $user->email, 'password' => 'secret123']);

        $this->artisan('guardian:sign-out', ['users' => ['jane@example.com']])
            ->expectsOutput('Signed out jane@example.com (1 session(s)).')
            ->doesntExpectOutputToContain('Nothing signs the open sessions out')
            ->assertSuccessful();
    }

    protected function withSessionsElsewhere(): array
    {
        return [Fortress::make()->basic(), Fortress::make()->admin()->plugin(SessionsPlugin::make())];
    }

    #[WithFortresses('withSessionsElsewhere')]
    public function test_the_command_warns_when_the_fortress_does_not_track_its_sessions(): void
    {
        $this->createUser(['email' => 'jane@example.com']);

        $this->artisan('guardian:sign-out', ['users' => ['jane@example.com']])
            ->expectsOutputToContain('Nothing signs the open sessions out on their next request')
            ->assertSuccessful();
    }
}
