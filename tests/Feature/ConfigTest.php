<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Support\Facades\Cache;

test('the security counters use the configured cache store', function () {
    config([
        'cache.stores.guardian' => ['driver' => 'array'],
        'guardian.cache_store' => 'guardian',
    ]);

    $user = $this->createUser();
    app(AuthenticatedSessions::class)->revokeEverywhere($user);
    $key = 'guardian:sessions-revoked:'.AuthenticatableType::of($user).':'.$user->getKey();

    expect(Cache::store('guardian')->get($key))->not->toBeNull();
    expect(Cache::store()->get($key))->toBeNull();
});
