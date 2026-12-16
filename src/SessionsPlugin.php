<?php

namespace Datalogix\GuardianSessions;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\GuardianSessions\Features\ActiveSessionsFeature;
use Datalogix\GuardianSessions\Framework\Inertia\Controllers\ActiveSessionsController;
use Datalogix\GuardianSessions\Framework\Livewire\Pages\ActiveSessions;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Support\Auth\SessionLifetime;
use Datalogix\GuardianSessions\Support\Prunables\SessionsPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Where users are logged in, to log the other sessions out, for a fortress: one instance each, made with
 * `SessionsPlugin::make(...)`.
 */
class SessionsPlugin extends AbstractPlugin
{
    protected int|false $absoluteLifetimeDays = false;

    public function getId(): string
    {
        return 'sessions';
    }

    /**
     * While its page is on.
     */
    public function isEnabled(): bool
    {
        return $this->getActiveSessionsFeature()->isEnabled();
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, ['active-sessions' => ActiveSessions::class]);
        Guardian::registerPages(Framework::Inertia, ['active-sessions' => ActiveSessionsController::class]);

        $fortress->feature(ActiveSessionsFeature::class);
        $this->getActiveSessionsFeature()->configure();

        $enabled = fn (): bool => $this->isEnabled();

        $fortress
            ->authenticatedPage('active-sessions', 'Active sessions', order: 40)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_001100_create_authenticated_sessions_table.php', $enabled)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_001101_add_browser_hash_column_to_authenticated_sessions_table.php', $enabled)
            ->prunable('sessions', SessionsPrunable::class, $enabled)
            ->sessionCheck('active-sessions', fn (Model $user, Fortress $fortress) => app(AuthenticatedSessions::class)->check($fortress, $user), $enabled)
            ->sessionCheck('absolute-lifetime', fn (Model $user, Fortress $fortress) => app(SessionLifetime::class)->check($fortress, $user), fn (): bool => $this->getAbsoluteLifetimeDays() !== false)
            ->afterLogin('sessions', function (LoginAttempt $login): void {
                if ($this->getAbsoluteLifetimeDays() !== false) {
                    app(SessionLifetime::class)->start($this->fortress, $login->user);
                }
            })
            ->logoutWarning('active-sessions', fn (): ?string => $enabled() && ! app(AuthenticatedSessions::class)->isAvailable()
                ? 'Sessions are not tracked yet (their table is not migrated): the ones open last until they expire.'
                : null);
    }

    public function validate(Fortress $fortress): void
    {
        if ($this->getActiveSessionsFeature()->isEnabled()) {
            $fortress->ensurePasswordConfirmation('activeSessions');
        }
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. Sessions are checked by Guardian's
     * AuthenticateSession middleware: add it to your own routes. `absoluteLifetimeDays` logs a browser out
     * that many days after its user logged in, even one kept by "remember me".
     *
     * @param  string|Closure|array<int, string>|false|null  $activeSessionsRouteAction
     * @param  list<string>|null  $activeSessionsAliases
     */
    public function configure(
        ?bool $activeSessions = null,
        string|Closure|array|false|null $activeSessionsRouteAction = null,
        ?string $activeSessionsRouteSlug = null,
        ?string $activeSessionsRouteName = null,
        string|Closure|null $activeSessionsResponse = null,
        BackedEnum|string|null $activeSessionsLayout = null,
        ?array $activeSessionsAliases = null,
        int|false|null $absoluteLifetimeDays = null,
    ): static {
        $this->configureFeature($this->getActiveSessionsFeature(), $activeSessions, $activeSessionsRouteAction, $activeSessionsRouteSlug, $activeSessionsRouteName, $activeSessionsResponse, null, $activeSessionsLayout, $activeSessionsAliases);

        if ($absoluteLifetimeDays !== null) {
            $this->absoluteLifetimeDays = $absoluteLifetimeDays !== false && $absoluteLifetimeDays > 0 ? $absoluteLifetimeDays : false;
        }

        return $this;
    }

    public function getActiveSessionsFeature(): ActiveSessionsFeature
    {
        return $this->fortress->getFeature(ActiveSessionsFeature::class);
    }

    public function getActiveSessionsUrl(): ?string
    {
        return $this->getActiveSessionsFeature()->getUrl();
    }

    public function getAbsoluteLifetimeDays(): int|false
    {
        return $this->absoluteLifetimeDays;
    }
}
