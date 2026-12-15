<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Logout;
use Datalogix\Guardian\Fortress;
use Illuminate\Support\Facades\Auth;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [Fortress::make()->basic(), Fortress::make()->admin()->guard('admin')]);
});

test('logging out forgets the remember me of every fortress of this browser', function () {
    $recaller = Auth::guard('admin')->getRecallerName();
    $this->app['request']->cookies->set($recaller, '1|token|hash');
    $this->actingAs($this->createUser());

    app(Logout::class)();

    expect(app('cookie')->queued($recaller)?->isCleared() ?? false)->toBeTrue();
});
