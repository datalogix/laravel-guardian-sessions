<?php

namespace Datalogix\GuardianSessions\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\ForgetsUsers;
use Datalogix\Guardian\Support\Database\HasTable;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\HumanTime;
use Datalogix\Guardian\Support\Requests\DeviceName;
use Datalogix\Guardian\Support\Requests\IpLocation;
use Datalogix\Guardian\Support\Requests\RequestOrigin;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use stdClass;

/**
 * Where each user is logged in. A row per session and fortress, found by a token the session keeps: the
 * session id changes, and the session store may not be the database. The rows of one browser share its
 * `browser_hash`, as the fortresses of a guard share its login.
 */
class AuthenticatedSessions
{
    use ForgetsUsers, HasTable;

    public const TOUCH_INTERVAL = 60;

    public function table(): string
    {
        return config('guardian-sessions.tables.authenticated_sessions') ?? 'guardian_authenticated_sessions';
    }

    public function start(Fortress $fortress, Model $user, bool $remembered = false): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        $token = Str::random(40);
        $now = now();
        $ip = RequestOrigin::ip();
        $userAgent = RequestOrigin::userAgent();
        $location = IpLocation::current();

        $this->query()->insert([
            'fortress_id' => $fortress->getId(),
            'auth_guard' => $fortress->getGuard(),
            'authenticatable_type' => AuthenticatableType::of($user),
            'authenticatable_id' => UserAttributes::keyOf($user),
            'token_hash' => hash('sha256', $token),
            'browser_hash' => hash('sha256', $this->browserToken($fortress->getGuard())),
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'location' => $location,
            'last_ip_address' => $ip,
            'last_user_agent' => $userAgent,
            'last_location' => $location,
            'remembered' => $remembered,
            'last_active_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Session::put($this->sessionKey($fortress), $token);
    }

    /**
     * False once the session was logged out from elsewhere. A session without a token, logged in
     * before the feature, by a "remember me" cookie or by a fortress without it, is started here,
     * unless its browser was logged out since in another fortress of the guard, or the user's sessions
     * were from another browser: it would have had a row to revoke.
     */
    public function check(Fortress $fortress, Model $user): bool
    {
        if (! $this->isAvailable()) {
            return true;
        }

        $token = Session::get($this->sessionKey($fortress));

        if (! is_string($token)) {
            if ($this->wasRevokedSinceLogin($fortress, $user)) {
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

        // The login's origin stays: a session taken elsewhere would otherwise rewrite it to its own.
        if ($row->last_active_at === null || now()->subSeconds(static::TOUCH_INTERVAL)->greaterThan($row->last_active_at)) {
            $this->query()->where('id', $row->id)->update([
                'last_ip_address' => RequestOrigin::ip(),
                'last_user_agent' => RequestOrigin::userAgent(),
                'last_location' => IpLocation::current(),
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
     * Every fortress this session is logged in to: invalidating it logs all of them out.
     */
    public function endEverywhere(): void
    {
        foreach (Guardian::getFortresses() as $fortress) {
            $this->end($fortress);
        }
    }

    /**
     * Where each session logged in from, and where it was last active from.
     *
     * @return array<int, array{id: int, device: ?string, ip_address: ?string, location: ?string, last_device: ?string, last_ip_address: ?string, last_location: ?string, remembered: bool, created_at: ?string, logged_in: ?array{ago: string, at: string}, last_active_at: ?string, last_active: ?array{ago: string, at: string}, current: bool}>
     */
    public function list(Fortress $fortress, Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $current = $this->currentTokenHash($fortress);

        return $this->active($this->scopeForUser($fortress, $user))
            ->latest('last_active_at')
            ->get(['id', 'token_hash', 'ip_address', 'user_agent', 'location', 'last_ip_address', 'last_user_agent', 'last_location', 'remembered', 'created_at', 'last_active_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'device' => DeviceName::fromUserAgent($row->user_agent),
                'ip_address' => $row->ip_address,
                'location' => $row->location,
                'last_device' => DeviceName::fromUserAgent($row->last_user_agent),
                'last_ip_address' => $row->last_ip_address,
                'last_location' => $row->last_location,
                'remembered' => (bool) $row->remembered,
                'created_at' => $row->created_at,
                'logged_in' => app(HumanTime::class)->describe($row->created_at),
                'last_active_at' => $row->last_active_at,
                'last_active' => app(HumanTime::class)->describe($row->last_active_at),
                'current' => $current !== null && hash_equals($row->token_hash, $current),
            ])
            ->all();
    }

    /**
     * Those still active in every fortress, for the export of the data of the user.
     *
     * @return array<int, array{fortress_id: string, device: ?string, ip_address: ?string, location: ?string, last_device: ?string, last_ip_address: ?string, last_location: ?string, remembered: bool, created_at: ?string, last_active_at: ?string}>
     */
    public function listEverywhere(Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->active($this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user)))
            ->latest('last_active_at')
            ->get(['fortress_id', 'ip_address', 'user_agent', 'location', 'last_ip_address', 'last_user_agent', 'last_location', 'remembered', 'created_at', 'last_active_at'])
            ->map(fn (object $row): array => [
                'fortress_id' => $row->fortress_id,
                'device' => DeviceName::storableFromUserAgent($row->user_agent),
                'ip_address' => $row->ip_address,
                'location' => $row->location,
                'last_device' => DeviceName::storableFromUserAgent($row->last_user_agent),
                'last_ip_address' => $row->last_ip_address,
                'last_location' => $row->last_location,
                'remembered' => (bool) $row->remembered,
                'created_at' => $row->created_at,
                'last_active_at' => $row->last_active_at,
            ])
            ->all();
    }

    /**
     * Whether that other session was logged in with "remember me", whose cookie would log it back in.
     */
    public function isRemembered(Fortress $fortress, Model $user, int $id): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        // Its rows in the other fortresses of the guard count: the cookie is the guard's.
        return $this->ofSameBrowser($fortress, $user, $id)?->where('remembered', true)->exists() ?? false;
    }

    /**
     * That other session in every fortress of the guard: it is logged in to all of them.
     */
    public function revoke(Fortress $fortress, Model $user, int $id): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        return ($this->ofSameBrowser($fortress, $user, $id)?->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]) ?? 0) > 0;
    }

    /**
     * In every fortress of the guard, even one the page doesn't list them in: those are logged in to all of
     * them. Counts the browsers, not their rows.
     */
    public function revokeOthers(Fortress $fortress, Model $user): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        $this->markRevoked($user);

        $query = $this->withoutCurrent($this->scopeForGuard($fortress, $user))->whereNull('revoked_at');
        $count = (clone $query)->get(['token_hash', 'browser_hash'])->unique(fn (object $row): string => $row->browser_hash ?? $row->token_hash)->count();

        $query->update(['revoked_at' => now(), 'updated_at' => now()]);

        return $count;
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
            ->where('authenticatable_id', UserAttributes::keyOf($user))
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
            ->where('authenticatable_id', UserAttributes::keyOf($user)))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * When this browser logged in to the guard, whichever way: Laravel's `Login` event.
     */
    public function markLoggedIn(string $guard): void
    {
        Session::put(static::loggedInAtKey($guard), now()->getTimestamp());
    }

    /**
     * Kept while a session without a token may still be idle: longer, it has expired anyway.
     */
    protected function markRevoked(Model $user): void
    {
        $this->cache()->put($this->revokedKey($user), now()->getTimestamp(), now()->addMinutes((int) config('session.lifetime', 120)));
    }

    /**
     * Whether this session, without a token in the fortress, was logged out since it logged in: its browser in
     * another fortress of the guard, or every session of the user from another browser.
     */
    protected function wasRevokedSinceLogin(Fortress $fortress, Model $user): bool
    {
        $loggedInAt = Session::get(static::loggedInAtKey($fortress->getGuard()));
        $loggedInAt = is_int($loggedInAt) ? $loggedInAt : null;
        $rows = $this->ofThisBrowser($fortress, $user);

        // The browser that logged the others out kept its rows: it stays logged in to the other fortresses of the guard.
        if ($rows->contains(fn (object $row): bool => $row->revoked_at === null)) {
            return false;
        }

        // Logged out alone, from another fortress of the guard: a later login counts, even one starting no row.
        $lastRevokedAt = $rows->max('revoked_at');

        if ($lastRevokedAt !== null && ($loggedInAt === null || $loggedInAt <= Date::parse($lastRevokedAt)->getTimestamp())) {
            return true;
        }

        $revokedAt = $this->cache()->get($this->revokedKey($user));

        return is_int($revokedAt) && ($loggedInAt === null || $loggedInAt <= $revokedAt);
    }

    /**
     * The rows of the user this browser has in the fortresses of the guard, logged out or not.
     *
     * @return Collection<int, stdClass>
     */
    protected function ofThisBrowser(Fortress $fortress, Model $user): Collection
    {
        $token = Session::get($this->browserTokenKey($fortress->getGuard()));

        return is_string($token)
            ? $this->scopeForGuard($fortress, $user)->where('browser_hash', hash('sha256', $token))->get(['revoked_at'])
            : new Collection;
    }

    protected function revokedKey(Model $user): string
    {
        return 'guardian:sessions-revoked:'.AuthenticatableType::of($user).':'.UserAttributes::keyOf($user);
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }

    /**
     * Those logged out, those idle for longer than twice `session.lifetime`, and the remembered ones idle
     * for longer than `$rememberedDays`.
     */
    public function prune(int $rememberedDays): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        // Twice the lifetime: a row is touched only on the routes with the middleware, so a session still
        // in use elsewhere may look idle, and one without its row is taken as logged out.
        return $this->query()
            ->where(fn ($query) => $query
                ->whereNotNull('revoked_at')
                ->orWhere(fn ($query) => $query
                    ->where('remembered', false)
                    ->where('last_active_at', '<', now()->subMinutes(2 * (int) config('session.lifetime', 120))))
                ->orWhere(fn ($query) => $query
                    ->where('remembered', true)
                    ->where('last_active_at', '<', now()->subDays($rememberedDays))))
            ->delete();
    }

    /**
     * A remembered browser stays listed once idle: its "remember me" cookie can still log it back in.
     */
    protected function active(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(fn ($query) => $query
            ->where('remembered', true)
            ->orWhere('last_active_at', '>=', $this->idleCutoff()));
    }

    protected function idleCutoff(): mixed
    {
        return now()->subMinutes((int) config('session.lifetime', 120));
    }

    /**
     * This browser keeps one token per fortress it is logged in to: none of them is another session.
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
        return collect(Guardian::getFortresses())
            ->map(fn (Fortress $fortress): ?string => $this->currentTokenHash($fortress))
            ->filter()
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
        return $this->scopeForGuard($fortress, $user)->where('fortress_id', $fortress->getId());
    }

    /**
     * Every fortress of the guard of this one: logged in to one, a browser is logged in to all of them.
     */
    protected function scopeForGuard(Fortress $fortress, Model $user): Builder
    {
        return $this->query()
            ->where('auth_guard', $fortress->getGuard())
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user));
    }

    /**
     * The rows of the browser of that other session of the fortress, in every fortress of the guard; null when
     * there is no such session. A row from before `browser_hash` only has itself.
     */
    protected function ofSameBrowser(Fortress $fortress, Model $user, int $id): ?Builder
    {
        $row = $this->withoutCurrent($this->scopeForUser($fortress, $user)->where('id', $id))->first(['id', 'browser_hash']);

        if ($row === null) {
            return null;
        }

        $query = $this->withoutCurrent($this->scopeForGuard($fortress, $user));

        return $row->browser_hash === null ? $query->where('id', $row->id) : $query->where('browser_hash', $row->browser_hash);
    }

    /**
     * Shared by the fortresses of the guard in this browser, kept until its session is invalidated: the tokens
     * are one per fortress.
     */
    protected function browserToken(string $guard): string
    {
        $key = $this->browserTokenKey($guard);
        $token = Session::get($key);

        if (! is_string($token)) {
            Session::put($key, $token = Str::random(40));
        }

        return $token;
    }

    protected function browserTokenKey(string $guard): string
    {
        return "guardian.guard.{$guard}.browser-token";
    }

    protected function sessionKey(Fortress $fortress): string
    {
        return $fortress->sessionKey('session-token');
    }

    /**
     * Per guard, not per fortress: Laravel's `Login` event only knows the guard, and a login through any
     * fortress on it, or outside Guardian, logs this session in to all of them.
     */
    protected static function loggedInAtKey(string $guard): string
    {
        return "guardian.guard.{$guard}.logged-in-at";
    }
}
