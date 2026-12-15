# Active sessions

Active sessions for Laravel Guardian: where users are logged in, and logging the other sessions out.

## Installation

```bash
composer require datalogix/laravel-guardian-sessions
php artisan migrate
```

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(SessionsPlugin::make()));
```

The fortress needs `passwordConfirmation()`, which every preset has.

Sessions logged out end on their next request **through Guardian's middleware**. Add it to your own logged-in routes:

```php
Route::middleware(['web', ...Guardian::getAuthenticatedMiddleware()])->group(...);
```

## Active sessions

At `/account/sessions`, users see each session with its browser, IP address and last activity, and log the others out after confirming the password.

- Logging out **all** the others also ends the "remember me" of every other browser.
- Logging out **one** that used "remember me" ends that of the other browsers too, as they share the token: those log in again once their session ends.
- A session idle for longer than `session.lifetime` leaves the list, unless it used "remember me".
- Changing or resetting the password, [revoking the access of the other browsers](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#revoking-the-access-of-the-other-browsers) and [logging a user out everywhere](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#logging-a-user-out-everywhere) log the sessions out too.
- The data export of a user includes its sessions (`sessions`), and deleting the user deletes them. A soft deleted user keeps them.

The location is shown once you set up [`IpLocation`](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#helpers).

## Maximum lifetime

To ask for the login again after some days, even with "remember me":

```php
SessionsPlugin::make(absoluteLifetimeDays: 30)
```

It counts for each browser since its user logged in, kept in the `guardian_{id}_lifetime` cookie. A browser brought back by "remember me" without that cookie is logged out.

It works even with the page off: `SessionsPlugin::make(activeSessions: false, absoluteLifetimeDays: 30)`.

## Options

| Option                 | Default | Description                                        |
| ---------------------- | ------- | -------------------------------------------------- |
| `activeSessions`       | `true`  | The page. `false` also stops tracking the sessions |
| `absoluteLifetimeDays` | `false` | Days until a browser is logged out                 |

The page also takes `activeSessionsRouteSlug`, `activeSessionsLayout`...: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). It has no `MaxAttempts`.

| Config (`guardian-sessions`)     | Default                           | Description                                                                        |
| -------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------- |
| `prune.remembered_sessions_days` | `400`                             | Idle days a remembered session is kept (`GUARDIAN_PRUNE_REMEMBERED_SESSIONS_DAYS`) |
| `tables.authenticated_sessions`  | `guardian_authenticated_sessions` | Change it only before migrating, as the rollback reads it                          |

`guardian:prune` deletes the sessions logged out, those idle for longer than twice `session.lifetime`, and the remembered ones after the days above (`--days=sessions=N`).

## Pages

| Key               | Livewire component | Inertia page              |
| ----------------- | ------------------ | ------------------------- |
| `active-sessions` | `ActiveSessions`   | `Guardian/ActiveSessions` |

Its URL is `SessionsPlugin::get()->getActiveSessionsUrl()`.

## Account events

| Event                                     | Value                 | When                                                   |
| ----------------------------------------- | --------------------- | ------------------------------------------------------ |
| `SessionsAccountEvent::SessionsLoggedOut` | `sessions_logged_out` | Other sessions were logged out, `count` in its details |

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): `guardian-sessions-config` and `guardian-sessions-lang`
