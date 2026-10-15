# Laravel Guardian Sessions

> Active sessions for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): where users are signed in, and signing the other sessions out.

## Installation

```bash
composer require datalogix/laravel-guardian-sessions
```

Add the plugin to each fortress that tracks its sessions, and run the migrations:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianSessions\SessionsPlugin;

Guardian::registerFortress(Fortress::make()->basic()->default()->plugin(SessionsPlugin::make()));
```

```bash
php artisan migrate
```

Its options are the named arguments of `make()`. `SessionsPlugin::get()` is the plugin of the current fortress, and `SessionsPlugin::for($fortress)` the one of a given fortress. `configure()` changes its options later, with the same arguments: only those passed change.

## Active sessions

A page listing where signed-in users are signed in, to sign the other sessions out, at `/account/sessions` (`SessionsPlugin::get()->activeSessionsUrl()`). It adds the `authenticated_sessions` table, and is listed among the [pages of a signed-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-signed-in-user) (`Guardian::getSignedInPages()`).

Signing sessions out asks for the password to be confirmed first, so the fortress needs `passwordConfirmation()`, which every preset has. Signing out all the other sessions also ends the "remember me" of every other browser, as a signed-out browser would otherwise sign back in with it; signing out a single one ends it only when that session signed in with it, as the token is shared by every browser of the user: the other remembered browsers then sign in again too. The other sessions never include the ones of this browser in other fortresses. Changing or resetting the password signs the other sessions out too, and so does a change of a session fingerprint of Guardian, or anything a plugin revokes access for.

A session signed out from the page ends on its next request through Guardian's `AuthenticateSession` middleware: the routes of the fortress have it, add it to your own authenticated routes with `getAuthenticateSessionMiddleware()`:

```php
Route::middleware(['auth', Guardian::getAuthenticateSessionMiddleware()])->group(...);
```

A session the table doesn't know yet, signed in before the plugin or by a fortress without it, starts a row on its next request, unless the user's sessions were signed out since it signed in: then it ends too. The table is pruned every day by `guardian:prune`: signed-out sessions and those idle for longer than twice `session.lifetime`. Like the account activity, it keeps the first 500 characters of each browser's user agent.

Signing a user out everywhere (`Guardian::signOutEverywhere($user)` or `guardian:sign-out`) ends its sessions on their next request, and counts them. `guardian:sign-out` warns when the table isn't migrated yet.

The data export of a user gets its sessions (`sessions`), and deleting a user deletes them.

Signing other sessions out is recorded (`SessionsAccountEvent::SessionsSignedOut`, told with `AccountEventRecorded`), kept in the account activity when the activity plugin is installed.

## Page

| Key | Livewire component | Inertia page |
| --- | --- | --- |
| `active-sessions` | `ActiveSessions` | `Guardian/ActiveSessions` |

Its route, response, limit and layout are `routeAction`, `routeSlug`, `routeName`, `response`, `maxAttempts` and `layout`.

The plugin publishes with the tags of Guardian, so publishing those of Guardian brings its files too: `guardian-views` (Livewire views), `guardian-inertia-vue` and `guardian-inertia-react` (Inertia pages) and `guardian-migrations`. Its config and translations have tags of their own:

```bash
php artisan vendor:publish --tag=guardian-sessions-config
php artisan vendor:publish --tag=guardian-sessions-lang
```

The table is `guardian-sessions.table`, on the connection of Guardian's tables (`guardian.database_connection`). Don't rename it after migrating: the rollback reads this name. The translations go to `lang/vendor/guardian-sessions`. It ships a Brazilian Portuguese one.

## Testing

```bash
composer test
```

During development, the core is installed from `../laravel-guardian` through a path repository.
