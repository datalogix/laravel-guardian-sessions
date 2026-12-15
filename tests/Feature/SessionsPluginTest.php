<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

it('belongs to its fortress', function () {
    expect(SessionsPlugin::get()->getFortress())->toBe(Guardian::getDefaultFortress());
});

test('the page has no rate limit', function () {
    expect(SessionsPlugin::get()->getActiveSessionsFeature()->getMaxAttempts())->toBeFalse();
});
