<?php

namespace Datalogix\GuardianSessions\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianSessions\Actions\SignOutSessions;
use Datalogix\GuardianSessions\SessionsPlugin;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class ActiveSessionsController extends PageController
{
    protected static function page(): string
    {
        return 'active-sessions';
    }

    public static function endpoints(): array
    {
        return [
            'destroy-others' => ['delete', '', 'signOutOthers'],
            'destroy' => ['delete', '/{session}', 'signOut', ['session' => '[0-9]+']],
        ];
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $feature = SessionsPlugin::get()->getActiveSessionsFeature();
        $sessions = $user instanceof Model ? app(AuthenticatedSessions::class)->list(Guardian::getCurrentOrDefaultFortress(), $user) : [];

        return [
            'sessions' => array_map(fn (array $session) => [
                ...$session,
                'signOutUrl' => $feature->getEndpointUrl('destroy', ['session' => $session['id']]),
            ], $sessions),
        ];
    }

    public function signOutOthers(Request $request)
    {
        return $this->signOutSessions($request);
    }

    public function signOut(Request $request, int $session)
    {
        return $this->signOutSessions($request, $session);
    }

    protected function signOutSessions(Request $request, ?int $id = null)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        try {
            $count = app(SignOutSessions::class)($user, $id);
        } catch (PasswordConfirmationException $exception) {
            $url = Guardian::passwordConfirmationUrl() ?? throw $exception;

            Session::put('url.intended', SessionsPlugin::get()->activeSessionsUrl());

            return Redirector::redirect($url);
        }

        if ($count === 0) {
            return back();
        }

        return $this->respond(app(SessionsPlugin::get()->getActiveSessionsFeature()->getResponse()), $request);
    }
}
