<?php

namespace Datalogix\GuardianSessions\Actions;

use Datalogix\Guardian\Exceptions\UnsupportedAuthGuardException;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\RememberedBrowser;
use Datalogix\GuardianSessions\Enums\SessionsAccountEvent;
use Datalogix\GuardianSessions\Exceptions\SessionsPasswordConfirmationException;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One other session of the user, or all of them when no id is given.
 */
class SignOutSessions
{
    public function __construct(
        protected AuthenticatedSessions $sessions,
    ) {}

    public function __invoke(Model $user, ?int $id = null): int
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw SessionsPasswordConfirmationException::requiredForSigningOutSessions();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();
        $remembered = $id !== null && $this->sessions->isRemembered($fortress, $user, $id);

        $count = $id === null
            ? $this->sessions->revokeOthers($fortress, $user)
            : (int) $this->sessions->revoke($fortress, $user, $id);

        if ($count === 0) {
            return 0;
        }

        $fortress->recordAccountEvent($user, SessionsAccountEvent::SessionsSignedOut, ['count' => $count]);

        // A "remember me" cookie would sign a signed-out browser back in once its session expires. The token
        // is shared by every browser: rotating it for one remembered session signs the other remembered ones out too.
        if ($id === null || $remembered) {
            try {
                Guardian::authProvider()->updateRememberToken($user, Str::random(60));
                RememberedBrowser::keep($user);
            } catch (UnsupportedAuthGuardException) {
                // A guard without a provider has no remember token to rotate.
            }
        }

        return $count;
    }
}
