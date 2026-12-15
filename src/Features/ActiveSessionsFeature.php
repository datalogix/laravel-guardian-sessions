<?php

namespace Datalogix\GuardianSessions\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianSessions\Http\Responses\ActiveSessionsResponse;

class ActiveSessionsFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'account/sessions';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.sessions';
    }

    protected function defaultResponse(): string
    {
        return ActiveSessionsResponse::class;
    }

    // No route or action of the page reads a limit: logging the other sessions out asks for the password instead.
    protected function defaultMaxAttempts(): int|false
    {
        return false;
    }

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'active-sessions';
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), $this->fortress->getAuthenticatedMiddleware());
    }
}
