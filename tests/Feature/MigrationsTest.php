<?php

namespace Datalogix\GuardianSessions\Tests\Feature;

use Datalogix\Guardian\Exceptions\TableConfigurationException;
use Illuminate\Support\Facades\Schema;

function sessionsMigration(): object
{
    return require test()->packageMigrationPaths()[0];
}

test('rolling back removes the table and nothing else', function () {
    expect(Schema::hasTable('guardian_authenticated_sessions'))->toBeTrue();

    sessionsMigration()->down();

    expect(Schema::hasTable('guardian_authenticated_sessions'))->toBeFalse();
    expect(Schema::hasTable('users'))->toBeTrue();
});

it('runs again after a rollback', function () {
    sessionsMigration()->down();
    sessionsMigration()->up();

    expect(Schema::hasTable('guardian_authenticated_sessions'))->toBeTrue();
});

test('running it twice changes nothing', function () {
    sessionsMigration()->up();

    expect(Schema::hasTable('guardian_authenticated_sessions'))->toBeTrue();
});

test('a table of the application with the same name is not taken over', function () {
    Schema::drop('guardian_authenticated_sessions');
    Schema::create('guardian_authenticated_sessions', fn ($blueprint) => $blueprint->id());

    expect(fn () => sessionsMigration()->up())
        ->toThrow(TableConfigurationException::class, '[guardian_authenticated_sessions] table already exists but is missing the columns [fortress_id]');
});

test('the user keys are kept as strings for uuids and ulids', function () {
    expect(['varchar', 'string', 'text'])->toContain(Schema::getColumnType('guardian_authenticated_sessions', 'authenticatable_id'));
});

test('the browser of each session is added to a table of an earlier version and rolled back', function () {
    $browserMigration = require test()->packageMigrationPaths()[1];

    $browserMigration->down();
    expect(Schema::hasColumn('guardian_authenticated_sessions', 'browser_hash'))->toBeFalse();

    $browserMigration->down();
    $browserMigration->up();
    $browserMigration->up();
    expect(Schema::hasColumn('guardian_authenticated_sessions', 'browser_hash'))->toBeTrue();
});
