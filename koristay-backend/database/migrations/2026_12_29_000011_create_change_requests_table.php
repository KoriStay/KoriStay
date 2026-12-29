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
            $table->enum('area', ['price', 'unit', 'amenity', 'housekeeping', 'website']);
            $table->foreignId('unit_id')->nullable();
            // Both days are included, like those of a rate.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('body', 2000);
            $table->enum('status', ['open', 'done', 'rejected', 'cancelled'])->default('open');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reply', 1000)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
            $table->index(['tenant_id', 'status']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE change_requests ADD CONSTRAINT change_requests_dates_check CHECK ((starts_on IS NULL) = (ends_on IS NULL) AND (ends_on IS NULL OR ends_on >= starts_on))');
        DB::statement('ALTER TABLE change_requests ADD CONSTRAINT change_requests_closed_check CHECK ((status = \'open\') = (closed_at IS NULL))');
        DB::statement('ALTER TABLE change_requests ADD CONSTRAINT change_requests_reply_check CHECK (status <> \'rejected\' OR reply IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('change_requests');
    }
};
