<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make()), Fortress::make()->admin()->plugin(SessionsPlugin::make())]);
});

test('the sessions come from every fortress', function () {
    $user = $this->createUser();
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('admin'), $user);
    app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);

    event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), $user));
    $data = $collecting->sections();

    expect(array_column($data['sessions'], 'fortress_id'))->toEqualCanonicalizing(['admin', 'default']);
    expect(array_keys($data['sessions'][0]))->toBe(['fortress_id', 'device', 'ip_address', 'location', 'last_device', 'last_ip_address', 'last_location', 'remembered', 'created_at', 'last_active_at']);
});
