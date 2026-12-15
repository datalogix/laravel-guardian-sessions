<?php

namespace Datalogix\GuardianSessions\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\Prunables\RecordingPrunable;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(SessionsPlugin::make())->prunable('plans', RecordingPrunable::class)]);
});

it('prunes the sessions with the rest', function () {
    $fortress = Guardian::getCurrentOrDefaultFortress();
    $user = $this->createUser();

    app(AuthenticatedSessions::class)->start($fortress, $user);
    DB::table('guardian_authenticated_sessions')->update(['revoked_at' => now()]);
    $this->travel(91)->days();

    $this->artisan('guardian:prune')
        ->expectsOutput('Pruned 1 session(s) and 3 plan(s).')
        ->assertSuccessful();

    expect(DB::table('guardian_authenticated_sessions')->count())->toBe(0);
});

test('the sessions are named among what can be pruned', function () {
    $this->artisan('guardian:prune', ['--days' => ['events=5']])
        ->expectsOutput('There is nothing named [events] to prune: use one of sessions, plans.')
        ->assertFailed();
});
