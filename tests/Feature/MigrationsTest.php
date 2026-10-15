<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\GuardianSessions\Tests\TestCase;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class MigrationsTest extends TestCase
{
    protected function migration(): object
    {
        return require $this->packageMigrationPaths()[0];
    }

    public function test_rolling_back_removes_the_table_and_nothing_else(): void
    {
        $this->assertTrue(Schema::hasTable('authenticated_sessions'));

        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('authenticated_sessions'));
        $this->assertTrue(Schema::hasTable('users'));
    }

    public function test_it_runs_again_after_a_rollback(): void
    {
        $this->migration()->down();
        $this->migration()->up();

        $this->assertTrue(Schema::hasTable('authenticated_sessions'));
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $this->migration()->up();

        $this->assertTrue(Schema::hasTable('authenticated_sessions'));
    }

    public function test_a_table_of_the_application_with_the_same_name_is_not_taken_over(): void
    {
        Schema::drop('authenticated_sessions');
        Schema::create('authenticated_sessions', fn ($blueprint) => $blueprint->id());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('[authenticated_sessions] table already exists but is missing columns Guardian expects.');

        $this->migration()->up();
    }

    public function test_the_user_keys_are_kept_as_strings_for_uuids_and_ulids(): void
    {
        $this->assertContains(Schema::getColumnType('authenticated_sessions', 'authenticatable_id'), ['varchar', 'string', 'text']);
    }
}
