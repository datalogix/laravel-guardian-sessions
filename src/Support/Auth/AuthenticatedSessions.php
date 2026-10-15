<?php

namespace Datalogix\GuardianSessions\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\RequestOrigin;
use Datalogix\GuardianPluginKit\Support\AuthenticatableType;
use Datalogix\GuardianPluginKit\Support\Concerns\ForgetsUsers;
use Datalogix\GuardianPluginKit\Support\DeviceName;
use Datalogix\GuardianPluginKit\Support\HumanTime;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * Where each user is signed in. A row per session, found by a token the session keeps:
 * the session id changes, and the session store may not be the database.
 */
class AuthenticatedSessions
{
    use ForgetsUsers;

    public const TOUCH_INTERVAL = 60;

    public const SESSION_KEY_PREFIX = 'guardian_session_';

    public const SIGNED_IN_AT_KEY_PREFIX = 'guardian_signed_in_at_';

    /**
     * The tables found, by connection: once there, they stay, so each request needn't ask the schema.
     *
     * @var array<string, true>
     */
    protected static array $available = [];

    public function table(): string
    {
        return config('guardian-sessions.table') ?? 'authenticated_sessions';
    }

    public function connectionName(): ?string
    {
        return config('guardian.database_connection');
    }

    protected function query(): Builder
    {
        return DB::connection($this->connectionName())->table($this->table());
    }

    /**
     * Remembered once found, for the process: a missing table is looked for again, as a migration may create it.
     */
    public function isAvailable(): bool
    {
        $key = $this->connectionName().'|'.$this->table();

        if (isset(static::$available[$key])) {
            return true;
        }

        if (! Schema::connection($this->connectionName())->hasTable($this->table())) {
            return false;
        }

        return static::$available[$key] = true;
    }

    public static function flushState(): void
    {
        static::$available = [];
    }

    public function start(Fortress $fortress, Model $user, bool $remembered = false): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        $token = Str::random(40);
        $now = now();

        $this->query()->insert([
            'fortress_id' => $fortress->getId(),
            'auth_guard' => $fortress->getGuard(),
            'authenticatable_type' => AuthenticatableType::of($user),
            'authenticatable_id' => (string) $user->getAuthIdentifier(),
            'token_hash' => hash('sha256', $token),
            'ip_address' => RequestOrigin::ip(),
            'user_agent' => RequestOrigin::userAgent(),
            'remembered' => $remembered,
            'last_active_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Session::put($this->sessionKey($fortress), $token);
    }

    /**
     * False once the session was signed out from elsewhere. A session without a token, signed in
     * before the feature, by a "remember me" cookie or by a fortress without it, is started here,
     * unless the user's sessions were signed out since: it would have had a row to revoke.
     */
    public function check(Fortress $fortress, Model $user): bool
    {
        if (! $this->isAvailable()) {
            return true;
        }

        $token = Session::get($this->sessionKey($fortress));

        if (! is_string($token)) {
            if ($this->wasRevokedSinceSignIn($fortress, $user)) {
                return false;
            }

            $guard = Guardian::auth();
            $this->start($fortress, $user, method_exists($guard, 'viaRemember') && $guard->viaRemember());

            return true;
        }

        $row = $this->scopeForUser($fortress, $user)->where('token_hash', hash('sha256', $token))->first(['id', 'last_active_at', 'revoked_at']);

        if ($row === null || $row->revoked_at !== null) {
            return false;
        }

        if ($row->last_active_at === null || now()->subSeconds(static::TOUCH_INTERVAL)->greaterThan($row->last_active_at)) {
            $this->query()->where('id', $row->id)->update([
                'ip_address' => RequestOrigin::ip(),
                'user_agent' => RequestOrigin::userAgent(),
                'last_active_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return true;
    }

    public function end(Fortress $fortress): void
    {
        $token = Session::pull($this->sessionKey($fortress));

        if (is_string($token) && $this->isAvailable()) {
            $this->query()->where('token_hash', hash('sha256', $token))->delete();
        }
    }

    /**
     * Every fortress this session is signed in to: invalidating it signs all of them out.
     */
    public function endEverywhere(): void
    {
        foreach (Guardian::getFortresses() as $fortress) {
            $this->end($fortress);
        }
    }

    /**
     * @return array<int, array{id: int, device: ?string, ip_address: ?string, last_active_at: ?string, last_active: ?array{ago: string, at: string}, current: bool}>
     */
    public function list(Fortress $fortress, Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $current = $this->currentTokenHash($fortress);

        return $this->active($this->scopeForUser($fortress, $user))
            ->orderByDesc('last_active_at')
            ->get(['id', 'token_hash', 'ip_address', 'user_agent', 'last_active_at'])
            ->map(fn (object $row) => [
                'id' => (int) $row->id,
                'device' => DeviceName::fromUserAgent($row->user_agent),
                'ip_address' => $row->ip_address,
                'last_active_at' => $row->last_active_at,
                'last_active' => HumanTime::describe($row->last_active_at),
                'current' => $current !== null && hash_equals($row->token_hash, $current),
            ])
            ->all();
    }

    /**
     * Those still active in every fortress, for the export of the data of the user.
     *
     * @return array<int, array{fortress_id: string, device: ?string, ip_address: ?string, last_active_at: ?string}>
     */
    public function listEverywhere(Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->active($this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', (string) $user->getAuthIdentifier()))
            ->orderByDesc('last_active_at')
            ->get(['fortress_id', 'ip_address', 'user_agent', 'last_active_at'])
            ->map(fn (object $row) => [
                'fortress_id' => $row->fortress_id,
                'device' => DeviceName::fromUserAgent($row->user_agent, translated: false),
                'ip_address' => $row->ip_address,
                'last_active_at' => $row->last_active_at,
            ])
            ->all();
    }

    /**
     * Whether that other session was signed in with "remember me", whose cookie would sign it back in.
     */
    public function isRemembered(Fortress $fortress, Model $user, int $id): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        return (bool) $this->withoutCurrent($this->scopeForUser($fortress, $user)->where('id', $id))->value('remembered');
    }

    public function revoke(Fortress $fortress, Model $user, int $id): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        return $this->withoutCurrent($this->scopeForUser($fortress, $user)->where('id', $id))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]) > 0;
    }

    public function revokeOthers(Fortress $fortress, Model $user): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        $this->markRevoked($user);

        return $this->withoutCurrent($this->scopeForUser($fortress, $user))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Every session of the user, in every fortress: they end on their next request.
     */
    public function revokeEverywhere(Model $user): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        $this->markRevoked($user);

        return $this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', (string) $user->getAuthIdentifier())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * In every fortress, but the session of this request: after the password changes.
     */
    public function revokeOthersEverywhere(Model $user): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        $this->markRevoked($user);

        return $this->withoutCurrent($this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', (string) $user->getAuthIdentifier()))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * When this browser signed in to the guard, whichever way: Laravel's `Login` event.
     */
    public function markSignedIn(string $guard): void
    {
        Session::put(static::SIGNED_IN_AT_KEY_PREFIX.$guard, now()->getTimestamp());
    }

    /**
     * Kept while a session without a token may still be idle: longer, it has expired anyway.
     */
    protected function markRevoked(Model $user): void
    {
        $this->cache()->put($this->revokedKey($user), now()->getTimestamp(), now()->addMinutes((int) config('session.lifetime', 120)));
    }

    protected function wasRevokedSinceSignIn(Fortress $fortress, Model $user): bool
    {
        $revokedAt = $this->cache()->get($this->revokedKey($user));

        if (! is_int($revokedAt)) {
            return false;
        }

        $signedInAt = Session::get(static::SIGNED_IN_AT_KEY_PREFIX.$fortress->getGuard());

        return ! is_int($signedInAt) || $signedInAt <= $revokedAt;
    }

    protected function revokedKey(Model $user): string
    {
        return 'guardian:sessions-revoked:'.AuthenticatableType::of($user).':'.$user->getAuthIdentifier();
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }

    public function prune(): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        // Twice the lifetime: a row is touched only on the routes with the middleware, so a session still
        // in use elsewhere may look idle, and one without its row is taken as signed out.
        return $this->query()
            ->where(fn ($query) => $query
                ->whereNotNull('revoked_at')
                ->orWhere('last_active_at', '<', now()->subMinutes(2 * (int) config('session.lifetime', 120))))
            ->delete();
    }

    protected function active(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('last_active_at', '>=', $this->idleCutoff());
    }

    protected function idleCutoff(): mixed
    {
        return now()->subMinutes((int) config('session.lifetime', 120));
    }

    /**
     * This browser keeps one token per fortress it is signed in to: none of them is another session.
     */
    protected function withoutCurrent(Builder $query): Builder
    {
        $current = $this->currentTokenHashes();

        return $current === [] ? $query : $query->whereNotIn('token_hash', $current);
    }

    /**
     * @return array<int, string>
     */
    protected function currentTokenHashes(): array
    {
        return collect(Session::all())
            ->filter(fn (mixed $token, string|int $key) => str_starts_with((string) $key, static::SESSION_KEY_PREFIX) && is_string($token))
            ->map(fn (string $token) => hash('sha256', $token))
            ->values()
            ->all();
    }

    protected function currentTokenHash(Fortress $fortress): ?string
    {
        $token = Session::get($this->sessionKey($fortress));

        return is_string($token) ? hash('sha256', $token) : null;
    }

    protected function scopeForUser(Fortress $fortress, Model $user): Builder
    {
        return $this->query()
            ->where('fortress_id', $fortress->getId())
            ->where('auth_guard', $fortress->getGuard())
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', (string) $user->getAuthIdentifier());
    }

    protected function sessionKey(Fortress $fortress): string
    {
        return static::SESSION_KEY_PREFIX.$fortress->getId();
    }
}
