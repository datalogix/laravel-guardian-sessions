## Laravel Guardian Sessions

`datalogix/laravel-guardian-sessions` lists where the users of a Guardian fortress are logged in, at `/account/sessions`, and logs the other sessions out.

- Add it per fortress with `->plugin(SessionsPlugin::make())` and run `php artisan migrate` (the `guardian_authenticated_sessions` table).
- Logged-out sessions end on their next request through Guardian's `AuthenticateSession`: give the application's own logged-in routes Guardian's `getAuthenticatedMiddleware()`.
- The fortress needs `passwordConfirmation()` (every preset has it).
- `absoluteLifetimeDays` logs a browser out that many days after its login, "remember me" included.
- Locations need `IpLocation::useCloudflare()` or `IpLocation::using()` of Guardian. The page URL is `SessionsPlugin::get()->getActiveSessionsUrl()`; its options are prefixed `activeSessions*`.

@verbatim
```php
use Datalogix\GuardianSessions\SessionsPlugin;

Fortress::make()->product()->default()->plugin(SessionsPlugin::make(absoluteLifetimeDays: 30));
```
@endverbatim
