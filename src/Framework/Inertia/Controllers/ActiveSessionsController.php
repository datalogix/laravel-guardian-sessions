<?php

namespace Datalogix\GuardianSessions\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\Actions\LogoutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActiveSessionsController extends PageController
{
    protected static function page(): string
    {
        return 'active-sessions';
    }

    public static function endpoints(): array
    {
        return [
            'destroy-others' => ['delete', '', 'logoutOthers'],
            'destroy' => ['delete', '/{session}', 'logout', ['session' => '[0-9]+']],
        ];
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $feature = SessionsPlugin::get()->getActiveSessionsFeature();
        $sessions = $user instanceof Model ? app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user) : [];

        return [
            'sessions' => array_map(fn (array $session): array => [
                ...$session,
                'logoutUrl' => $feature->getEndpointUrl('destroy', ['session' => $session['id']]),
            ], $sessions),
        ];
    }

    /**
     * @return mixed
     */
    public function logoutOthers(Request $request)
    {
        return $this->logoutSessions($request);
    }

    /**
     * @return mixed
     */
    public function logout(Request $request, int $session)
    {
        return $this->logoutSessions($request, $session);
    }

    /**
     * @return mixed
     */
    protected function logoutSessions(Request $request, ?int $id = null)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        try {
            $count = app(LogoutSessions::class)($user, $id);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, SessionsPlugin::get()->getActiveSessionsUrl());
        }

        if ($count === 0) {
            return back();
        }

        return $this->respond(SessionsPlugin::get()->getActiveSessionsFeature()->makeResponse(), $request);
    }
}
