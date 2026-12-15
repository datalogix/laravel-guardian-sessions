<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianSessions\SessionsPlugin;

test('validate throws when the page is on without the password confirmation', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->login()->plugin(SessionsPlugin::make()));

    expect(fn () => $registry->validate())->toThrow(
        PasswordConfirmationConfigurationException::class,
        PasswordConfirmationConfigurationException::missing('default', 'activeSessions')->getMessage(),
    );
});
