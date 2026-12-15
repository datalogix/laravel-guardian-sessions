<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\SoftDeletingUser;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.providers.users.model', SoftDeletingUser::class);

    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())]);
});

beforeEach(function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
});

function loggedInSoftDeletingUser(): SoftDeletingUser
{
    $user = SoftDeletingUser::create(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret')]);

    app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);

    return $user;
}

function keptSessions(): int
{
    return DB::table('guardian_authenticated_sessions')->count();
}

test('a soft deleted user keeps its sessions', function () {
    loggedInSoftDeletingUser()->delete();

    expect(keptSessions())->toBe(1);
});

test('a force deleted user loses its sessions', function () {
    loggedInSoftDeletingUser()->forceDelete();

    expect(keptSessions())->toBe(0);
});

test('a deletion rolled back forgets nothing', function () {
    $user = loggedInSoftDeletingUser();

    DB::beginTransaction();
    $user->forceDelete();
    DB::rollBack();

    expect(keptSessions())->toBe(1);
});
