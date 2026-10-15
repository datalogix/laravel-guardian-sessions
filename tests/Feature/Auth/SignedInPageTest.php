<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;

class SignedInPageTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->passwordUpdate()->plugin(SessionsPlugin::make())];
    }

    protected function withSignedInLayout(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())->signedInLayout('guardian::app-layout')];
    }

    public function test_the_page_is_listed_among_the_core_ones(): void
    {
        $pages = Guardian::getSignedInPages();

        $this->assertSame(['update-password', 'active-sessions'], array_column($pages, 'page'));
        $this->assertSame(url('/account/sessions'), $pages[1]['url']);
        $this->assertSame(SessionsPlugin::get()->activeSessionsUrl(), $pages[1]['url']);
        $this->assertSame([false, false], array_column($pages, 'danger'));
    }

    public function test_the_page_is_removed_from_the_list(): void
    {
        $fortress = Guardian::getDefaultFortress()->withoutSignedInPage('active-sessions');

        $this->assertSame(['update-password'], array_column($fortress->getSignedInPages(), 'page'));
        $this->assertFalse($fortress->isSignedInPage('active-sessions'));
        $this->assertTrue($fortress->usesSignedInLayout('active-sessions'));
    }

    public function test_the_label_is_translated(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('Sessões ativas', Guardian::getSignedInPages()[1]['label']);
    }

    public function test_the_page_gets_the_signed_in_layout_once_signed_in(): void
    {
        $fortress = Guardian::getDefaultFortress()->signedInLayout('layouts.app');

        $this->assertSame('layouts.app', $fortress->getLayoutForPage('active-sessions'));
        $this->assertNotSame('layouts.app', $fortress->getLayoutForPage('active-sessions', signedIn: false));
    }

    #[WithFortresses('withSignedInLayout')]
    public function test_the_page_renders_in_the_signed_in_layout(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/account/sessions')->assertOk()->assertSee('app signed-in layout');
    }
}
