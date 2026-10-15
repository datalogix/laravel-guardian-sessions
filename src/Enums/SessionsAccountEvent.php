<?php

namespace Datalogix\GuardianSessions\Enums;

use Datalogix\Guardian\Contracts\AccountEventType;

enum SessionsAccountEvent: string implements AccountEventType
{
    case SessionsSignedOut = 'sessions_signed_out';

    public function isKeptByDefault(): bool
    {
        return true;
    }

    public function isFailure(): bool
    {
        return false;
    }

    public function describe(array $details = []): string
    {
        return __('Other sessions were signed out');
    }
}
