<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_members', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('is_owner')->default(false);
            $table->enum('status', ['active', 'suspended', 'removed'])->default('active');
            $table->enum('property_access', ['selected', 'all'])->default('selected');
            $table->timestampTz('joined_at')->useCurrent();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['user_id', 'status']);
        });
        DB::statement('CREATE UNIQUE INDEX tenant_single_owner ON tenant_members (tenant_id) WHERE is_owner = true');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tenant_members ADD CONSTRAINT active_owner_check CHECK (NOT is_owner OR (status = 'active' AND property_access = 'all'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_members');
    }
};
