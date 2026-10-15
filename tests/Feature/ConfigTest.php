<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\GuardianPluginKit\Support\AuthenticatableType;
use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Cache;

class ConfigTest extends TestCase
{
    public function test_the_security_counters_use_the_configured_cache_store(): void
    {
        config([
            'cache.stores.guardian' => ['driver' => 'array'],
            'guardian.cache_store' => 'guardian',
        ]);

        $user = $this->createUser();
        app(AuthenticatedSessions::class)->revokeEverywhere($user);
        $key = 'guardian:sessions-revoked:'.AuthenticatableType::of($user).':'.$user->getKey();

        $this->assertNotNull(Cache::store('guardian')->get($key));
        $this->assertNull(Cache::store()->get($key));
    }
}
