<?php

namespace Datalogix\GuardianSessions\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;

/**
 * How long a browser stays logged in since its user logged in, "remember me" or not. The time goes in the
 * session and in a cookie of its own, so logging back in with "remember me" keeps it. Both are signed for
 * the user and the fortress: the cookie of another account counts as missing.
 */
class SessionLifetime
{
    public function start(Fortress $fortress, Authenticatable|Model $user): void
    {
        $value = $this->sign($fortress, $user, now()->getTimestamp());

        Session::put($this->sessionKey($fortress), $value);
        Cookie::queue($this->cookieName($fortress), $value, (int) SessionsPlugin::for($fortress)->getAbsoluteLifetimeDays() * 1440);
    }

    /**
     * Whether this browser may stay logged in. Logged in before the limit, it starts now; logged back in by
     * "remember me" without the cookie, like with a cookie taken elsewhere or of another user, it may not.
     */
    public function check(Fortress $fortress, Authenticatable|Model $user): bool
    {
        $days = SessionsPlugin::for($fortress)->getAbsoluteLifetimeDays();

        if ($days === false) {
            return true;
        }

        $since = $this->since($fortress, $user, Session::get($this->sessionKey($fortress)))
            ?? $this->since($fortress, $user, request()->cookie($this->cookieName($fortress)));

        if ($since === null) {
            if ($fortress->auth()->viaRemember()) {
                return $this->expire($fortress);
            }

            $this->start($fortress, $user);

            return true;
        }

        if ($since + $days * 86400 <= now()->getTimestamp()) {
            return $this->expire($fortress);
        }

        Session::put($this->sessionKey($fortress), $this->sign($fortress, $user, $since));

        return true;
    }

    protected function expire(Fortress $fortress): bool
    {
        Cookie::queue(Cookie::forget($this->cookieName($fortress)));

        return false;
    }

    /**
     * `{timestamp}|{hmac}`: the HMAC of the user and the fortress, so the cookie of another account, or of
     * another fortress, isn't taken for this one.
     */
    protected function sign(Fortress $fortress, Authenticatable|Model $user, int $timestamp): string
    {
        return $timestamp.'|'.KeyedHash::make($this->payload($fortress, $user, $timestamp));
    }

    /**
     * The time a value signed for this user and fortress holds; null for anything else.
     */
    protected function since(Fortress $fortress, Authenticatable|Model $user, mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^(\d{1,12})\|([0-9a-f]{64})$/', $value, $matches) !== 1) {
            return null;
        }

        return KeyedHash::check($this->payload($fortress, $user, (int) $matches[1]), $matches[2]) ? (int) $matches[1] : null;
    }

    protected function payload(Fortress $fortress, Authenticatable|Model $user, int $timestamp): string
    {
        return implode('|', ['guardian-sessions-lifetime', $fortress->getId(), AuthenticatableType::of($user), UserAttributes::keyOf($user), $timestamp]);
    }

    /**
     * Not `AuthenticatedSessions::loggedInAtKey()`: keyed by guard, it is set again by every login,
     * "remember me" too, which would start the lifetime over.
     */
    protected function sessionKey(Fortress $fortress): string
    {
        return $fortress->sessionKey('lifetime-started-at');
    }

    protected function cookieName(Fortress $fortress): string
    {
        return "guardian_{$fortress->getId()}_lifetime";
    }
}
