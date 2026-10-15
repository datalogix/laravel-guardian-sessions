<?php

namespace Datalogix\GuardianSessions\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianSessions\Actions\SignOutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class ActiveSessions extends Page
{
    public function signOut(?int $id = null)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        try {
            $count = app(SignOutSessions::class)($user, $id);
        } catch (PasswordConfirmationException $exception) {
            $url = Guardian::passwordConfirmationUrl() ?? throw $exception;

            Session::put('url.intended', SessionsPlugin::get()->activeSessionsUrl());

            return Redirector::redirect($url);
        }

        if ($count > 0) {
            return app(SessionsPlugin::get()->getActiveSessionsFeature()->getResponse());
        }
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();

        return [
            'sessions' => $user instanceof Model ? app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user) : [],
        ];
    }
}
