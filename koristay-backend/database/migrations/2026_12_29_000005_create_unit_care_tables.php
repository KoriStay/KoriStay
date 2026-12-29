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
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at');

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });

        Schema::create('maintenance_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->foreignId('media_id')->nullable();
            $table->text('description');
            $table->boolean('affects_guest')->default(false);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
            $table->foreign(['tenant_id', 'media_id'])->references(['tenant_id', 'id'])->on('media')->restrictOnDelete();
            $table->index(['tenant_id', 'media_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_reports');
        Schema::dropIfExists('housekeeping_statuses');
    }
};
