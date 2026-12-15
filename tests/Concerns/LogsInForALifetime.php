<?php

namespace Datalogix\GuardianSessions\Tests\Concerns;

use Datalogix\Guardian\Actions\Login;
use Illuminate\Support\Facades\Hash;

trait LogsInForALifetime
{
    protected function login(bool $remember = false): void
    {
        $user = $this->createUser(['password' => Hash::make('secret123')]);

        app(Login::class)(['identifier' => $user->email, 'password' => 'secret123', 'remember' => $remember], $remember);
    }

    /**
     * Another request of the same browser after its session ended: only its cookies are left.
     */
    protected function sessionEnded(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
    }
}
