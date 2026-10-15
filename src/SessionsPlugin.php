<?php

namespace Datalogix\GuardianSessions;

use BackedEnum;
use Closure;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPluginKit\AbstractPlugin;
use Datalogix\GuardianPluginKit\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\GuardianSessions\Features\ActiveSessionsFeature;
use Datalogix\GuardianSessions\Framework\Inertia\Controllers\ActiveSessionsController;
use Datalogix\GuardianSessions\Framework\Livewire\Pages\ActiveSessions;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Support\Prunables\SessionsPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Where users are signed in, to sign the other sessions out, for a fortress: one instance each, made with
 * `SessionsPlugin::make(...)`.
 */
class SessionsPlugin extends AbstractPlugin
{
    protected Fortress $fortress;

    /**
     * @var array<string, mixed>
     */
    protected array $options;

    /**
     * Takes what `configure()` takes.
     */
    public function __construct(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
    ) {
        $this->options = array_filter(get_defined_vars(), fn ($value) => $value !== null);
    }

    public function getId(): string
    {
        return 'sessions';
    }

    public static function for(Fortress $fortress): static
    {
        return $fortress->getPlugin(static::class);
    }

    /**
     * Whether the fortress has the plugin, with its page on.
     */
    public static function enabledFor(Fortress $fortress): bool
    {
        return $fortress->hasPlugin(static::class) && static::for($fortress)->getActiveSessionsFeature()->hasFeature();
    }

    public function register(Fortress $fortress): void
    {
        $this->fortress = $fortress;

        Guardian::registerPages(Framework::Livewire, ['active-sessions' => ActiveSessions::class]);
        Guardian::registerPages(Framework::Inertia, ['active-sessions' => ActiveSessionsController::class]);

        $fortress->feature(ActiveSessionsFeature::class);

        $this->configure(...$this->options);

        $enabled = fn () => $this->getActiveSessionsFeature()->hasFeature();

        $fortress
            ->signedInPage('active-sessions', 'Active sessions', order: 40)
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_000005_create_authenticated_sessions_table.php', $enabled)
            ->prunable('sessions', SessionsPrunable::class, $enabled)
            ->sessionCheck('active-sessions', fn (Model $user, Fortress $fortress) => app(AuthenticatedSessions::class)->check($fortress, $user), $enabled)
            ->signOutWarning('active-sessions', fn () => $enabled() && ! app(AuthenticatedSessions::class)->isAvailable()
                ? 'Sessions are not tracked yet (their table is not migrated): the ones open last until they expire.'
                : null);
    }

    public function validate(Fortress $fortress): void
    {
        if ($this->getActiveSessionsFeature()->hasFeature() && ! $fortress->getPasswordConfirmationFeature()->hasFeature()) {
            throw PasswordConfirmationConfigurationException::missing($fortress->getId(), 'activeSessions');
        }
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. Sessions are checked by Guardian's
     * AuthenticateSession middleware: add it to your own routes.
     */
    public function configure(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
    ): static {
        $this->getActiveSessionsFeature()->configure($routeAction, $routeSlug, $routeName, $response, $maxAttempts, $layout);

        return $this;
    }

    public function getFortress(): Fortress
    {
        return $this->fortress;
    }

    public function getActiveSessionsFeature(): ActiveSessionsFeature
    {
        return $this->fortress->getFeature(ActiveSessionsFeature::class);
    }

    public function activeSessionsUrl(): ?string
    {
        return $this->getActiveSessionsFeature()->getUrl();
    }
}
