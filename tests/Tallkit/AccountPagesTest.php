<?php

namespace Datalogix\GuardianSessions\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;

#[Group('tallkit')]
class AccountPagesTest extends TallkitTestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->product()->default()
                ->emailVerification(isRequired: false)
                ->passwordUpdate()
                ->plugin(SessionsPlugin::make()),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function signIn(): User
    {
        $user = $this->createUser(['email' => 'me@example.com', 'email_verified_at' => now()]);
        $this->actingAs($user);

        return $user;
    }

    public function test_active_sessions(): void
    {
        $user = $this->signIn();
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

        $this->assertRendersInBothLanguages(fn () => $this->get('/account/sessions'), [
            'Active sessions',
            'IP address',
            'Last active',
            'This device',
        ]);
    }

    public function test_signing_out_other_sessions_asks_first(): void
    {
        $user = $this->signIn();
        $sessions = app(AuthenticatedSessions::class);
        $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);
        session()->forget('guardian_session_default');
        $sessions->start(Guardian::getCurrentOrDefaultFortress(), $user);

        $this->get('/account/sessions')
            ->assertSee('wire:confirm="'.e(__('Sign out this session?')).'"', false)
            ->assertSee('wire:confirm="'.e(__('Sign out all other sessions?')).'"', false);
    }
}
