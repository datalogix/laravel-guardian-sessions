<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Events\CollectingUserData;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;

class SessionsDataExportTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make()), Fortress::make()->admin()->plugin(SessionsPlugin::make())];
    }

    public function test_the_sessions_come_from_every_fortress(): void
    {
        $user = $this->createUser();
        app(AuthenticatedSessions::class)->start(Guardian::getFortress('admin'), $user);
        app(AuthenticatedSessions::class)->start(Guardian::getFortress('default'), $user);

        event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), $user));
        $data = $collecting->sections;

        $this->assertEqualsCanonicalizing(['admin', 'default'], array_column($data['sessions'], 'fortress_id'));
        $this->assertSame(['fortress_id', 'device', 'ip_address', 'last_active_at'], array_keys($data['sessions'][0]));
    }
}
