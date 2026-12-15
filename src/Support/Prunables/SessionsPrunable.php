<?php

namespace Datalogix\GuardianSessions\Support\Prunables;

use Datalogix\Guardian\Contracts\Prunable;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;

class SessionsPrunable implements Prunable
{
    public function prune(array $fortresses, ?int $days = null): int
    {
        return app(AuthenticatedSessions::class)->prune($days ?? (int) (config('guardian-sessions.prune.remembered_sessions_days') ?? 400));
    }

    public function describeCount(int $count): string
    {
        return "{$count} session(s)";
    }
}
