<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cleaning and repairs. A unit is cleaned regardless of the status of its booking.
     */
    public function up(): void
    {
        Schema::create('housekeeping_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->unique();
            $table->enum('status', ['ready', 'clean', 'cleaning', 'dirty'])->default('ready');
            // Null when the check-in of a guest changed it.
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('cleaned_at')->nullable();
            $table->timestampTz('updated_at');

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });

        Schema::create('maintenance_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->string('description', 1000);
            // Not in media, because those photos can end up on the website.
            $table->string('photo_path')->nullable();
            $table->string('photo_mime', 100)->nullable();
            $table->boolean('affects_guest')->default(false);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_reports');
        Schema::dropIfExists('housekeeping_statuses');
    }
};
