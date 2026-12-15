<?php

namespace Datalogix\GuardianSessions\Tests\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\DB;

trait ForgetsSessions
{
    protected function loggedIn($user): void
    {
        app(AuthenticatedSessions::class)->start(Guardian::getCurrentOrDefaultFortress(), $user);
    }

    protected function sessionsOf($user): int
    {
        return DB::table('guardian_authenticated_sessions')->where('authenticatable_id', (string) $user->getKey())->count();
    }
}
