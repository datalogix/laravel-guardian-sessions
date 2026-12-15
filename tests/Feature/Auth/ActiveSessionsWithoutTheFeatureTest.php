<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Fortress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()]);
});

test('without the feature no session is kept', function () {
    $user = $this->createUser(['password' => Hash::make('secret123')]);

    app(Login::class)(['identifier' => $user->email, 'password' => 'secret123']);

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});
