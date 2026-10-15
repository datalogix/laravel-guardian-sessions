<?php

namespace Datalogix\GuardianSessions\Support\Prunables;

use Datalogix\Guardian\Contracts\Prunable;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;

class SessionsPrunable implements Prunable
{
    public function prune(array $fortresses, ?int $days = null): int
    {
        return app(AuthenticatedSessions::class)->prune();
    }

    public function describe(int $count): string
    {
        return "{$count} session(s)";
    }
}
