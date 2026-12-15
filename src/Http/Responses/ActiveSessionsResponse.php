<?php

namespace Datalogix\GuardianSessions\Http\Responses;

use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\Guardian\Support\Status;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Contracts\Support\Responsable;

class ActiveSessionsResponse implements Responsable
{
    public function toResponse($request)
    {
        Status::flash('The sessions were logged out.', 'success');

        return Redirector::redirect(SessionsPlugin::get()->getActiveSessionsUrl());
    }
}
