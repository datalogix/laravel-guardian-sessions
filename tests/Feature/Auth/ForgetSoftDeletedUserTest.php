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

class ForgetSoftDeletedUserTest extends TestCase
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

    protected function signedInUser(): SoftDeletingUser
    {
        $user = SoftDeletingUser::create(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret')]);

        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

        return $user;
    }

    protected function sessions(): int
    {
        return DB::table('authenticated_sessions')->count();
    }

    public function test_a_soft_deleted_user_keeps_its_sessions(): void
    {
        $this->signedInUser()->delete();

        $this->assertSame(1, $this->sessions());
    }

    public function test_a_force_deleted_user_loses_its_sessions(): void
    {
        $this->signedInUser()->forceDelete();

        $this->assertSame(0, $this->sessions());
    }

    public function test_a_deletion_rolled_back_forgets_nothing(): void
    {
        $user = $this->signedInUser();

        DB::beginTransaction();
        $user->forceDelete();
        DB::rollBack();

        $this->assertSame(1, $this->sessions());
    }
}
