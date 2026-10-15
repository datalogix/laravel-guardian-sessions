<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianPluginKit\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;

class FortressRegistryTest extends TestCase
{
    public function test_validate_throws_when_the_page_is_on_without_the_password_confirmation(): void
    {
        $registry = new FortressRegistry;
        $registry->register(Fortress::make()->id('default')->default()->login()->plugin(SessionsPlugin::make()));

        $this->expectException(PasswordConfirmationConfigurationException::class);
        $this->expectExceptionMessage(PasswordConfirmationConfigurationException::missing('default', 'activeSessions')->getMessage());

        $registry->validate();
    }
}
