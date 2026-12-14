<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_invitations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('email');
            $table->enum('type', ['owner', 'staff']);
            $table->foreignId('role_id')->nullable();
            $table->foreign(['tenant_id', 'role_id'])->references(['tenant_id', 'id'])->on('roles')->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'role_id']);
            $table->index(['invited_by']);
        });
        DB::statement("CREATE UNIQUE INDEX tenant_open_owner_invitation ON tenant_invitations (tenant_id) WHERE type = 'owner' AND accepted_at IS NULL AND revoked_at IS NULL");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tenant_invitations ADD CONSTRAINT invitation_role_check CHECK ((type = 'owner') = (role_id IS NULL)), ADD CONSTRAINT invitation_state_check CHECK (accepted_at IS NULL OR revoked_at IS NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_invitations');
    }
};
