<?php

namespace Datalogix\GuardianSessions\Enums;

use Datalogix\Guardian\Contracts\AccountEventType;
use Datalogix\Guardian\Enums\Concerns\HasAccountEventDefaults;

enum SessionsAccountEvent: string implements AccountEventType
{
    use HasAccountEventDefaults;

    case SessionsLoggedOut = 'sessions_logged_out';

    public function describe(array $details = []): string
    {
        $count = $details['count'] ?? null;

        return match (true) {
            ! is_int($count) => __('Other sessions were logged out'),
            $count === 1 => __('Another session was logged out'),
            default => __(':count other sessions were logged out', ['count' => $count]),
        };
    }
}
