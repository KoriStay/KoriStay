<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff who may only look at something ask the owner to change it here.
     */
    public function up(): void
    {
        Schema::create('change_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->enum('area', ['price', 'unit', 'amenity', 'message', 'website']);
            $table->nullableMorphs('subject');
            $table->text('body');
            $table->enum('status', ['open', 'done', 'rejected', 'cancelled'])->default('open');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reply')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'status']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE change_requests ADD CONSTRAINT change_requests_reply_check CHECK (status <> \'rejected\' OR reply IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('change_requests');
    }
};
