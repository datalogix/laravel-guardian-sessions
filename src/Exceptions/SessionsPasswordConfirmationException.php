<?php

namespace Datalogix\GuardianSessions\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class SessionsPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForLoggingOutSessions(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before logging out your other sessions.')],
        ]);
    }
}
