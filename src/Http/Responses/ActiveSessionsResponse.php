<?php

namespace Datalogix\GuardianSessions\Http\Responses;

use Datalogix\Guardian\Response\Notifier;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Contracts\Support\Responsable;

class ActiveSessionsResponse implements Responsable
{
    public function toResponse($request)
    {
        Notifier::notify('The sessions were signed out.', 'success');

        return Redirector::redirect(SessionsPlugin::get()->activeSessionsUrl());
    }
}
