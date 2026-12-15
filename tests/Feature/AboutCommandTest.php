<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Support\Facades\Artisan;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->default()->plugin(SessionsPlugin::make()),
        Fortress::make()->admin(),
    ]);
});

test('about lists the page when it is on', function () {
    Artisan::call('about', ['--only' => 'guardian', '--json' => true]);
    $about = json_decode(Artisan::output(), true)['guardian'];

    expect($about['fortress_default_features'])->toContain('active-sessions');
    expect($about['fortress_admin_features'])->not->toContain('active-sessions');
    expect($about['pruning'])->toBe('scheduled daily');
});
