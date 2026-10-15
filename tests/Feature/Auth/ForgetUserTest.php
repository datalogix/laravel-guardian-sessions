<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ForgetUserTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        if ($this->name() === 'test_the_config_turns_it_off') {
            $app['config']->set('guardian.forget_deleted_users', false);
        }
    }

    protected function signedIn($user): void
    {
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    }

    protected function sessionsOf($user): int
    {
        return DB::table('authenticated_sessions')->where('authenticatable_id', (string) $user->getKey())->count();
    }

    public function test_forget_user_deletes_the_sessions_of_the_user_only(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $this->signedIn($user);
        $this->signedIn($other);

        Guardian::forgetUser($user);

        $this->assertSame(0, $this->sessionsOf($user));
        $this->assertSame(1, $this->sessionsOf($other));
    }

    public function test_deleting_the_user_forgets_its_sessions(): void
    {
        $user = $this->createUser();
        $this->signedIn($user);

        $user->delete();

        $this->assertSame(0, $this->sessionsOf($user));
    }

    public function test_the_config_turns_it_off(): void
    {
        $user = $this->createUser();
        $this->signedIn($user);

        $user->delete();

        $this->assertSame(1, $this->sessionsOf($user));
    }
}
