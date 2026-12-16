<?php

use Datalogix\GuardianSessions\Support\Auth\AuthenticatedSessions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return app(AuthenticatedSessions::class)->connectionName();
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(AuthenticatedSessions::class)->table();

        if ($schema->hasColumn($tableName, 'browser_hash')) {
            return;
        }

        // The browser of each row: logging a session out ends it in every fortress of its guard. Null for those
        // already there, logged out one by one.
        $schema->table($tableName, fn (Blueprint $table) => $table->string('browser_hash', 64)->nullable());
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $tableName = app(AuthenticatedSessions::class)->table();

        if ($schema->hasColumn($tableName, 'browser_hash')) {
            $schema->table($tableName, fn (Blueprint $table) => $table->dropColumn('browser_hash'));
        }
    }
};
