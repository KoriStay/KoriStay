<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KoriStay's standard amenities, which guests can filter by, and the ones a villa adds itself.
     */
    public function up(): void
    {
        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Null for a standard amenity.
            $table->foreignId('tenant_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('name_id', 100);
            $table->string('name_en', 100)->nullable();
            $table->boolean('is_filter')->default(false);
            $table->timestampsTz();
        });

        Schema::create('property_amenities', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id');
            // May be a standard amenity without a workspace, so the database cannot compare workspaces here.
            $table->foreignId('amenity_id')->index()->constrained()->cascadeOnDelete();
            $table->boolean('show_on_home')->default(false);

            $table->primary(['property_id', 'amenity_id']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
            $table->index(['tenant_id', 'property_id']);
        });

        Schema::create('unit_amenities', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            // May be a standard amenity without a workspace, so the database cannot compare workspaces here.
            $table->foreignId('amenity_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['unit_id', 'amenity_id']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_filter_check CHECK (NOT is_filter OR tenant_id IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_amenities');
        Schema::dropIfExists('property_amenities');
        Schema::dropIfExists('amenities');
    }
};
