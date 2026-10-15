<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class ActiveSessionsControllerTest extends InertiaTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->plugin(SessionsPlugin::make())->default()];
    }

    protected function signedInWithAnotherSession()
    {
        $user = $this->createUser();
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->actingAs($user)->withSession([]);

        return $user;
    }

    public function test_it_renders_the_sessions(): void
    {
        $this->signedInWithAnotherSession();
        session()->forget('guardian_session_default');

        $response = $this->inertiaGet('/account/sessions');

        $this->assertPage($response, 'Guardian/ActiveSessions', [
            'endpoints.destroy-others' => url('/account/sessions'),
        ]);
        $this->assertCount(2, $response->json('props.sessions'));
        $this->assertSame(1, collect($response->json('props.sessions'))->where('current', true)->count());
    }

    public function test_sign_out_others_keeps_this_session(): void
    {
        $this->signedInWithAnotherSession();
        session()->forget('guardian_session_default');
        $this->inertiaGet('/account/sessions');
        Guardian::markPasswordConfirmed();

        $this->inertiaDelete('/account/sessions')->assertRedirect(url('/account/sessions'))->assertSessionHas('status');

        $this->assertSame(1, DB::table('authenticated_sessions')->whereNull('revoked_at')->count());
        $this->assertAuthenticated();
    }

    public function test_sign_out_asks_for_the_password_first(): void
    {
        $this->signedInWithAnotherSession();
        $id = (int) DB::table('authenticated_sessions')->value('id');

        $this->inertiaDelete("/account/sessions/{$id}")->assertRedirect(url('/confirm-password'));
    }
}
