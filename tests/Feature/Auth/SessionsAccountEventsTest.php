<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

test('logging the other sessions out is recorded', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    session()->forget('guardian.default.session-token');
    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    app(LogoutSessions::class)($user);

    expect(Event::dispatched(AccountEventRecorded::class)->map(fn (array $args) => $args[0]->type)->values()->all())->toBe([SessionsAccountEvent::SessionsLoggedOut]);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user) && $event->details === ['count' => 1]);
});

test('logging the other sessions out is described and kept by default', function () {
    expect(SessionsAccountEvent::SessionsLoggedOut->describe())->toBe('Other sessions were logged out');
    expect(SessionsAccountEvent::SessionsLoggedOut->describe(['count' => 1]))->toBe('Another session was logged out');
    expect(SessionsAccountEvent::SessionsLoggedOut->describe(['count' => 3]))->toBe('3 other sessions were logged out');
    expect(SessionsAccountEvent::SessionsLoggedOut->isKeptByDefault())->toBeTrue();
    expect(SessionsAccountEvent::SessionsLoggedOut->isFailure())->toBeFalse();
});
