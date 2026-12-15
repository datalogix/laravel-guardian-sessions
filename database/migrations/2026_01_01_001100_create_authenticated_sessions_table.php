<?php

use Datalogix\Guardian\Support\Database\GuardianTables;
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

        if (GuardianTables::isAlreadyCreated($schema, $tableName, [
            'fortress_id', 'auth_guard', 'authenticatable_type', 'authenticatable_id',
            'token_hash', 'ip_address', 'user_agent', 'location', 'last_ip_address', 'last_user_agent', 'last_location',
            'remembered', 'last_active_at', 'revoked_at',
        ])) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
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
            $table->string('location', 120)->nullable();
            // Apart from where it logged in: a session taken elsewhere must not rewrite that.
            $table->string('last_ip_address', 45)->nullable();
            $table->text('last_user_agent')->nullable();
            $table->string('last_location', 120)->nullable();
            // Logged in with "remember me": logging it out must also end the cookie, or it logs back in.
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
