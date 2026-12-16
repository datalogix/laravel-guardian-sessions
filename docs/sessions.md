# Active sessions

> Active sessions for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): where users are logged in, and logging the other sessions out.

## Installation

```bash
composer require datalogix/laravel-guardian-sessions
php artisan migrate
```

The table comes with the page: with `activeSessions: false`, it isn't migrated. Updating from v0.1, `php artisan migrate` adds its `browser_hash` column.

```php
use Datalogix\GuardianSessions\SessionsPlugin;

Fortress::make()->product()->default()->plugin(SessionsPlugin::make());
```

- The page needs `passwordConfirmation()`, which every preset has: without it, `validate()` throws a `PasswordConfirmationConfigurationException`.
- Sessions are checked by Guardian's `AuthenticateSession` middleware (see [sessions](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#sessions)): give it to your own logged-in routes, see [routes of the application](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#routes-of-the-application).

## Active sessions

Users see each session with its browser, IP address and last activity, and log the others out after confirming the password.

- Fortresses on the same guard share the logged-in user: the page lists the sessions of its fortress, but logging one out, or all the others, ends them in every fortress of the guard, even those the browser had not opened yet, and the browser that did it stays logged in to all of them, like after changing the password. Sessions started before v0.2 are logged out only in the fortress they are listed in.
- Logging out **all** the others also ends the "remember me" of every other browser.
- Logging out **one** that used "remember me" ends that of the other browsers too, as they share the token: those log in again once their session ends.
- A session idle for longer than `session.lifetime` leaves the list, unless it used "remember me".
- A session is only marked active on the routes with the middleware: one used only on other routes looks idle, and is logged out once `guardian:prune` deletes it.
- Changing or resetting the password, [revoking the access of the other browsers](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#revoking-the-access-of-the-other-browsers) and [logging a user out everywhere](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#logging-a-user-out-everywhere) log the sessions out too.
- The data export of a user includes its sessions (`sessions`), and they go with the user (see [deleted users](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#deleted-users)).

The location is shown once you set up [`IpLocation`](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#helpers).

## Maximum lifetime

To ask for the login again after some days, even with "remember me":

```php
SessionsPlugin::make(absoluteLifetimeDays: 30)
```

It counts for each browser since its user logged in, kept in the `guardian_{id}_lifetime` cookie, signed for the user and the fortress. A browser brought back by "remember me" without that cookie, or with one of another user or fortress, is logged out. Cookies from before v0.2 count as missing: a browser remembered then logs in again once its session ends. Like the active sessions, it is checked by the `AuthenticateSession` middleware, so only on the routes that have it.

It works even with the page off: `SessionsPlugin::make(activeSessions: false, absoluteLifetimeDays: 30)`.

## Options

| Option                 | Default |                                                                                                             |
| ---------------------- | ------- | ----------------------------------------------------------------------------------------------------------- |
| `activeSessions`       | `true`  | Turns the page on or off. `false` also stops tracking the sessions and skips the migration of their table   |
| `absoluteLifetimeDays` | `false` | Days until a browser is logged out (see [maximum lifetime](#maximum-lifetime)); `false` or `0` for no limit |

The page also takes the `activeSessions*` [options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page), but `activeSessionsMaxAttempts`.

## Pages

| Key               | Path               | Route name              | Livewire component | Inertia page              |
| ----------------- | ------------------ | ----------------------- | ------------------ | ------------------------- |
| `active-sessions` | `account/sessions` | `auth.account.sessions` | `ActiveSessions`   | `Guardian/ActiveSessions` |

It lists the sessions of the user, to log the others out (see [active sessions](#active-sessions)). It is among the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user) as "Active sessions", at order 40. Its URL is `SessionsPlugin::get()->getActiveSessionsUrl()`.

## Account events

| Value                 | Case                                      | Security event | Details |
| --------------------- | ----------------------------------------- | -------------- | ------- |
| `sessions_logged_out` | `SessionsAccountEvent::SessionsLoggedOut` | No             | `count` |

Recorded when the user logs other sessions out from the page; [logging a user out everywhere](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#logging-a-user-out-everywhere) records the `LoggedOutEverywhere` of Guardian instead. It is kept by default, like the other [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events), and is not one of the [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events).

## Configuration

| Key (`guardian-sessions`)        | Default                           |                                                                                    |
| -------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------- |
| `prune.remembered_sessions_days` | `400`                             | Idle days a remembered session is kept (`GUARDIAN_PRUNE_REMEMBERED_SESSIONS_DAYS`) |
| `tables.authenticated_sessions`  | `guardian_authenticated_sessions` | Change it only before migrating, as the rollback reads it                          |

`guardian:prune` deletes the sessions logged out, those idle for longer than twice `session.lifetime`, and the remembered ones idle for longer than `prune.remembered_sessions_days` (`--days=sessions=N` once).

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-sessions-config` and `guardian-sessions-lang`.
