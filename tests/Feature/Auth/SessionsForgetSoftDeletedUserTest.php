<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Fixtures\SoftDeletingUser;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SessionsForgetSoftDeletedUserTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('auth.providers.users.model', SoftDeletingUser::class);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
    }

    protected function userWithASession(): SoftDeletingUser
    {
        $user = SoftDeletingUser::create(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret')]);

        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

        return $user;
    }

    public function test_a_soft_deleted_user_keeps_its_sessions(): void
    {
        $user = $this->userWithASession();

        $user->delete();

        $this->assertSame(1, DB::table('authenticated_sessions')->count());
    }

    public function test_a_force_deleted_user_loses_its_sessions(): void
    {
        $user = $this->userWithASession();

        $user->forceDelete();

        $this->assertSame(0, DB::table('authenticated_sessions')->count());
    }
}
