<?php

namespace Datalogix\GuardianSessions\Actions;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Session\RememberedBrowser;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\Exceptions\SessionsPasswordConfirmationException;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One other session of the user, or all of them when no id is given.
 */
class LogoutSessions
{
    public function __construct(
        protected AuthenticatedSessions $sessions,
    ) {}

    /**
     * @param  Model&Authenticatable  $user
     */
    public function __invoke(Model $user, ?int $id = null): int
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw SessionsPasswordConfirmationException::requiredForLoggingOutSessions();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();
        $remembered = $id !== null && $this->sessions->isRemembered($fortress, $user, $id);

        $count = $id === null
            ? $this->sessions->revokeOthers($fortress, $user)
            : (int) $this->sessions->revoke($fortress, $user, $id);

        if ($count === 0) {
            return 0;
        }

        $fortress->recordAccountEvent($user, SessionsAccountEvent::SessionsLoggedOut, ['count' => $count]);

        // A "remember me" cookie would log a logged-out browser back in once its session expires. The token
        // is shared by every browser: rotating it for one remembered session logs the other remembered ones out too.
        if ($id === null || $remembered) {
            // A guard without a provider has no remember token to rotate.
            if (($provider = $fortress->findUserProvider()) instanceof UserProvider) {
                $provider->updateRememberToken($user, Str::random(60));
                RememberedBrowser::keep($user, $fortress);
            }
        }

        return $count;
    }
}
