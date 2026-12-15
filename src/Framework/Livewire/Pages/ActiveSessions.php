<?php

namespace Datalogix\GuardianSessions\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Eloquent\Model;

class ActiveSessions extends Page
{
    /**
     * @return mixed
     */
    public function logout(?int $id = null)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        try {
            $count = app(LogoutSessions::class)($user, $id);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, SessionsPlugin::get()->getActiveSessionsUrl());
        }

        if ($count > 0) {
            return SessionsPlugin::get()->getActiveSessionsFeature()->makeResponse();
        }
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();

        $sessions = $user instanceof Model ? app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user) : [];

        // As the devices component reads them.
        return [
            'sessions' => array_map(fn (array $session): array => [
                ...$session,
                'name' => $session['device'],
                'logged_in_at' => $session['created_at'],
            ], $sessions),
        ];
    }
}
