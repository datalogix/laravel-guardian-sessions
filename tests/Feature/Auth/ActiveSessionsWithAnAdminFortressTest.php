<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [
        Fortress::make()->basic(),
        Fortress::make()->admin()->guard('admin')->plugin(SessionsPlugin::make()),
    ]);
});

test('the routes of the application check the sessions of the fortress they name', function () {
    Route::middleware(['web', 'auth:admin', Guardian::getFortress('admin')->getAuthenticateSessionMiddleware()])
        ->get('/admin-dashboard', fn () => 'ok');
    $this->actingAs($this->createUser(), 'admin');

    $this->get('/admin-dashboard')->assertOk();
    expect(DB::table('guardian_authenticated_sessions')->pluck('fortress_id')->all())->toBe(['admin']);

    DB::table('guardian_authenticated_sessions')->update(['revoked_at' => now()]);

    $this->get('/admin-dashboard')->assertRedirect();
    $this->assertGuest('admin');
});
