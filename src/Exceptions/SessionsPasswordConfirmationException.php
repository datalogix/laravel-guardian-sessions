<?php

namespace Datalogix\GuardianSessions\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class SessionsPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForSigningOutSessions(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before signing out your other sessions.')],
        ]);
    }
}
