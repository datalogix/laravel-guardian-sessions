<?php

namespace Datalogix\GuardianSessions\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianSessions\SessionsPlugin;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;

/**
 * How long a browser stays logged in since its user logged in, "remember me" or not. The time goes in the
 * session and in a cookie of its own, encrypted like the others, so logging back in with "remember me"
 * keeps it.
 */
class SessionLifetime
{
    public function start(Fortress $fortress): void
    {
        $now = now()->getTimestamp();

        Session::put($this->sessionKey($fortress), $now);
        Cookie::queue($this->cookieName($fortress), (string) $now, (int) SessionsPlugin::for($fortress)->getAbsoluteLifetimeDays() * 1440);
    }

    /**
     * Whether this browser may stay logged in. Logged in before the limit, it starts now; logged back in by
     * "remember me" without the cookie, like with a cookie taken elsewhere, it may not.
     */
    public function check(Fortress $fortress): bool
    {
        $days = SessionsPlugin::for($fortress)->getAbsoluteLifetimeDays();

        if ($days === false) {
            return true;
        }

        $since = Session::get($this->sessionKey($fortress)) ?? request()->cookie($this->cookieName($fortress));

        if (! is_numeric($since)) {
            if ($fortress->auth()->viaRemember()) {
                return $this->expire($fortress);
            }

            $this->start($fortress);

            return true;
        }

        if ((int) $since + $days * 86400 <= now()->getTimestamp()) {
            return $this->expire($fortress);
        }

        Session::put($this->sessionKey($fortress), (int) $since);

        return true;
    }

    protected function expire(Fortress $fortress): bool
    {
        Cookie::queue(Cookie::forget($this->cookieName($fortress)));

        return false;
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
