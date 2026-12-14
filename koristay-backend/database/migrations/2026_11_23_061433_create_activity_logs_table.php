<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->nullable();
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event', 100);
            $table->nullableMorphs('subject');
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'property_id', 'created_at']);
            $table->index(['created_at', 'id']);
            $table->index(['user_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE activity_logs ADD CONSTRAINT activity_property_tenant_check CHECK (property_id IS NULL OR tenant_id IS NOT NULL)');
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION koristay_reject_audit_change() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Activity logs are append-only';
                END;
                $$;
                CREATE TRIGGER activity_logs_append_only BEFORE UPDATE OR DELETE OR TRUNCATE ON activity_logs
                FOR EACH STATEMENT EXECUTE FUNCTION koristay_reject_audit_change();
                SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::statement("CREATE TRIGGER activity_logs_no_{$operation} BEFORE {$operation} ON activity_logs BEGIN SELECT RAISE(ABORT,'Activity logs are append-only'); END");
            }
            DB::statement("CREATE TRIGGER activity_logs_property_context BEFORE INSERT ON activity_logs WHEN NEW.property_id IS NOT NULL AND NEW.tenant_id IS NULL BEGIN SELECT RAISE(ABORT,'Tenant required for property'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS koristay_reject_audit_change()');
        }
    }
};
