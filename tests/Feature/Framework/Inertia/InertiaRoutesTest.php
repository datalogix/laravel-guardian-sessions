<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\GuardianSessions\Framework\Inertia\Controllers\ActiveSessionsController;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class InertiaRoutesTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->plugin(SessionsPlugin::make())];
    }

    public function test_the_page_registers_all_of_its_endpoints(): void
    {
        foreach (array_keys(ActiveSessionsController::endpoints()) as $endpoint) {
            $this->assertNotNull(
                Route::getRoutes()->getByName("auth.account.sessions.{$endpoint}"),
                "auth.account.sessions.{$endpoint} is not registered"
            );
        }

        $destroy = Route::getRoutes()->getByName('auth.account.sessions.destroy');

        $this->assertSame(['session' => '[0-9]+'], $destroy->wheres);
        $this->assertSame(['DELETE'], $destroy->methods());
    }

    public function test_endpoints_keep_the_page_middleware(): void
    {
        $page = Route::getRoutes()->getByName('auth.account.sessions');
        $destroyOthers = Route::getRoutes()->getByName('auth.account.sessions.destroy-others');

        $this->assertSame($page->middleware(), $destroyOthers->middleware());
    }

    public function test_the_page_component_is_named_after_the_prefix_and_the_page(): void
    {
        $this->assertSame('Guardian/ActiveSessions', InertiaAdapter::component('active-sessions', Fortress::make()->inertia()));
    }
}
