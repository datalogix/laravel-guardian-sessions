<?php

namespace Datalogix\GuardianSessions\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianSessions\Http\Responses\ActiveSessionsResponse;

class ActiveSessionsFeature extends Feature
{
    protected function defaultRouteAction()
    {
        return $this->resolveComponent('active-sessions');
    }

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

    protected function defaultMaxAttempts(): int|false
    {
        return 10;
    }

    public function usesSignedInLayout(): bool
    {
        return true;
    }

    protected function pageName(): string
    {
        return 'active-sessions';
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), $this->fortress->getAuthenticatedRouteMiddleware());
    }
}
