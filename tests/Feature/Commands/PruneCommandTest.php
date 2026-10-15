<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Plugins\RecordingPrunable;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PruneCommandTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->plugin(SessionsPlugin::make())->prunable('plans', RecordingPrunable::class)];
    }

    public function test_it_prunes_the_sessions_with_the_rest(): void
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $user = $this->createUser();

        app(AuthenticatedSessions::class)->start($fortress, $user);
        DB::table('authenticated_sessions')->update(['revoked_at' => now()]);
        $this->travel(91)->days();

        $this->artisan('guardian:prune')
            ->expectsOutput('Pruned 1 session(s) and 3 plan(s).')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('authenticated_sessions')->count());
    }

    public function test_the_sessions_are_named_among_what_can_be_pruned(): void
    {
        $this->artisan('guardian:prune', ['--days' => ['events=5']])
            ->expectsOutput('There is nothing named [events] to prune: use one of sessions, plans.')
            ->assertFailed();
    }
}
