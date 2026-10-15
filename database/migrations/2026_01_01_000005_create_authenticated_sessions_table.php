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

        if ($schema->hasTable($tableName)) {
            $expected = [
                'fortress_id', 'auth_guard', 'authenticatable_type', 'authenticatable_id',
                'token_hash', 'ip_address', 'user_agent', 'remembered', 'last_active_at', 'revoked_at',
            ];

            if (! $schema->hasColumns($tableName, $expected)) {
                throw new RuntimeException(
                    "A [{$tableName}] table already exists but is missing columns Guardian expects. ".
                    'Rename or drop the pre-existing table so this migration can create its own.'
                );
            }

            return;
        }

        $schema->create($tableName, function (Blueprint $table) {
            $table->id();
            $table->string('fortress_id', 20);
            $table->string('auth_guard', 20);
            // A string: the keys of the user may be UUIDs or ULIDs, not only integers.
            $table->string('authenticatable_type');
            $table->string('authenticatable_id', 64);
            $table->index(['authenticatable_type', 'authenticatable_id'], 'guardian_sessions_authenticatable_idx');
            $table->string('token_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            // Signed in with "remember me": signing it out must also end the cookie, or it signs back in.
            $table->boolean('remembered')->default(false);
            $table->timestamp('last_active_at')->nullable()->index();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(app(AuthenticatedSessions::class)->table());
    }
};
