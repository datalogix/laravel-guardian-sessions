<?php

namespace Datalogix\GuardianSessions;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Events\LoggedIn;
use Datalogix\Guardian\Events\LoggingOut;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class SessionsServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-sessions', dirname(__DIR__));

        $this->app->scoped(AuthenticatedSessions::class);

        Guardian::registerAccountEvents(SessionsAccountEvent::class);
    }

    public function boot(): void
    {
        // Kept while any fortress may have kept some: the table outlives the page.
        Event::listen(ForgettingUserData::class, fn (ForgettingUserData $event): bool => $event->secretsOnly || app(AuthenticatedSessions::class)->forget($event->user));
        Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->addSection('sessions', app(AuthenticatedSessions::class)->listEverywhere($event->user)));

        $this->app->booted(function (): void {
            if (SessionsPlugin::enabledAnywhere()) {
                $this->trackSessions();
            }
        });
    }

    protected function trackSessions(): void
    {
        // When each browser logged in, any way, even outside Guardian: a session without a token, logged in
        // before the user was logged out everywhere, must not start a new one.
        Event::listen(Login::class, fn (Login $event) => app(AuthenticatedSessions::class)->markLoggedIn($event->guard));

        Event::listen(LoggedIn::class, function (LoggedIn $event): void {
            if (SessionsPlugin::enabledFor($event->fortress) && $event->user instanceof Model) {
                app(AuthenticatedSessions::class)->start($event->fortress, $event->user, $event->login->remember);
            }
        });

        Event::listen(LoggingOut::class, fn () => app(AuthenticatedSessions::class)->endEverywhere());

        Event::listen(RevokingAccess::class, fn (RevokingAccess $event) => $event->everywhere
            ? $event->addLoggedOutSessions(app(AuthenticatedSessions::class)->revokeEverywhere($event->user))
            : app(AuthenticatedSessions::class)->revokeOthersEverywhere($event->user));
    }
}
