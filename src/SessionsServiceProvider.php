<?php

namespace Datalogix\GuardianSessions;

use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Events\SignedIn;
use Datalogix\Guardian\Events\SigningOut;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianPluginKit\Events\CollectingUserData;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class SessionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/guardian-sessions.php', 'guardian-sessions');

        $this->app->scoped(AuthenticatedSessions::class);

        $this->callAfterResolving(EventTypes::class, fn (EventTypes $types) => $types->addAccountEvents(SessionsAccountEvent::class));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/guardian-sessions.php' => config_path('guardian-sessions.php'),
        ], 'guardian-sessions-config');

        // The tags of Guardian: publishing its migrations, views or pages publishes those of the plugin too.
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'guardian-migrations');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'guardian');
        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/guardian'),
        ], 'guardian-views');

        $pages = $this->app->resourcePath('js/pages/'.InertiaAdapter::DEFAULT_PREFIX);
        $this->publishes([__DIR__.'/../resources/js/vue' => $pages], 'guardian-inertia-vue');
        $this->publishes([__DIR__.'/../resources/js/react' => $pages], 'guardian-inertia-react');

        // Like Guardian's: its own folder, as the files of both would have the same names.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/guardian-sessions'));
        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/guardian-sessions'),
        ], 'guardian-sessions-lang');
        Guardian::registerPageLines(__DIR__.'/../resources/lines.json');

        // Rolling back finds it even once no fortress uses the plugin; the fortresses that do load it otherwise.
        if ((config('guardian.migrations') ?? true) && $this->app->runningConsoleCommand('migrate:rollback', 'migrate:reset', 'migrate:status')) {
            $this->loadMigrationsFrom([__DIR__.'/../database/migrations/2026_01_01_000005_create_authenticated_sessions_table.php']);
        }

        // Kept while any fortress may have kept some: the table outlives the page.
        Event::listen(ForgettingUserData::class, fn (ForgettingUserData $event) => $event->secretsOnly || app(AuthenticatedSessions::class)->forget($event->user));
        Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->add('sessions', app(AuthenticatedSessions::class)->listEverywhere($event->user)));

        $this->app->booted(function () {
            if (collect(Guardian::getFortresses())->some(fn (Fortress $fortress) => SessionsPlugin::enabledFor($fortress))) {
                $this->trackSessions();
            }
        });
    }

    protected function trackSessions(): void
    {
        // When each browser signed in, any way, even outside Guardian: a session without a token, signed in
        // before the user was signed out everywhere, must not start a new one.
        Event::listen(Login::class, fn (Login $event) => app(AuthenticatedSessions::class)->markSignedIn($event->guard));

        Event::listen(SignedIn::class, function (SignedIn $event) {
            if (SessionsPlugin::enabledFor($event->fortress) && $event->signIn->user instanceof Model) {
                app(AuthenticatedSessions::class)->start($event->fortress, $event->signIn->user, $event->signIn->remember);
            }
        });

        Event::listen(SigningOut::class, fn () => app(AuthenticatedSessions::class)->endEverywhere());

        Event::listen(RevokingAccess::class, fn (RevokingAccess $event) => $event->everywhere
            ? $event->addSessions(app(AuthenticatedSessions::class)->revokeEverywhere($event->user))
            : app(AuthenticatedSessions::class)->revokeOthersEverywhere($event->user));
    }
}
