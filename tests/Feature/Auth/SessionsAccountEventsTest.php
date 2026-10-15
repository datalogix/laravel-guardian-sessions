<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\Actions\SignOutSessions;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class SessionsAccountEventsTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    public function test_signing_the_other_sessions_out_is_recorded(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $user = $this->createUser();
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
        session()->forget('guardian_session_default');
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
        $this->actingAs($user);
        Guardian::markPasswordConfirmed();

        app(SignOutSessions::class)($user);

        $this->assertSame([SessionsAccountEvent::SessionsSignedOut], Event::dispatched(AccountEventRecorded::class)->map(fn (array $args) => $args[0]->event)->values()->all());
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->details === ['count' => 1]);
    }

    public function test_signing_the_other_sessions_out_is_described_and_kept_by_default(): void
    {
        $this->assertSame('Other sessions were signed out', SessionsAccountEvent::SessionsSignedOut->describe());
        $this->assertTrue(SessionsAccountEvent::SessionsSignedOut->isKeptByDefault());
        $this->assertFalse(SessionsAccountEvent::SessionsSignedOut->isFailure());
    }
}
