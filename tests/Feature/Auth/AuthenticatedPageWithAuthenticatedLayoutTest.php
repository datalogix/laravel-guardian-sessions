<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())->authenticatedLayout('guardian-tests::app.authenticated')]);
});

test('the page renders in the logged in layout', function () {
    $this->actingAs($this->createUser());

    $this->get('/account/sessions')->assertOk()->assertSee('app authenticated layout');
});
