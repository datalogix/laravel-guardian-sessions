<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class AboutCommandTest extends TestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->basic()->default()->plugin(SessionsPlugin::make()),
            Fortress::make()->admin(),
        ];
    }

    public function test_about_lists_the_page_when_it_is_on(): void
    {
        Artisan::call('about', ['--only' => 'guardian', '--json' => true]);
        $about = json_decode(Artisan::output(), true)['guardian'];

        $this->assertStringContainsString('active-sessions', $about['fortress_default_features']);
        $this->assertStringNotContainsString('active-sessions', $about['fortress_admin_features']);
        $this->assertSame('scheduled daily', $about['pruning']);
    }
}
