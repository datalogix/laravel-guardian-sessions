<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Plugins\DashboardPlugin;
use Datalogix\GuardianSessions\SessionsPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(DashboardPlugin::make())->plugin(SessionsPlugin::make())]);
});

test('the page is listed among the core ones', function () {
    $pages = Guardian::getAuthenticatedPages();

    expect(array_column($pages, 'page'))->toBe(['dashboard', 'active-sessions']);
    expect($pages[1]['url'])->toBe(url('/account/sessions'));
    expect($pages[1]['url'])->toBe(SessionsPlugin::get()->getActiveSessionsUrl());
    expect(array_column($pages, 'isDangerous'))->toBe([false, false]);
});

test('the page is removed from the list', function () {
    $fortress = Guardian::getDefaultFortress()->withoutAuthenticatedPage('active-sessions');

    expect(array_column($fortress->getAuthenticatedPages(), 'page'))->toBe(['dashboard']);
    expect($fortress->isAuthenticatedPage('active-sessions'))->toBeFalse();
    expect($fortress->usesAuthenticatedLayout('active-sessions'))->toBeTrue();
});

test('the label is translated', function () {
    app()->setLocale('pt_BR');

    expect(Guardian::getAuthenticatedPages()[1]['label'])->toBe('Sessões ativas');
});

test('the page gets the logged in layout once logged in', function () {
    $fortress = Guardian::getDefaultFortress()->authenticatedLayout('layouts.app');

    expect($fortress->getLayoutForPage('active-sessions'))->toBe('layouts.app');
    expect($fortress->getLayoutForPage('active-sessions', isAuthenticated: false))->not->toBe('layouts.app');
});
