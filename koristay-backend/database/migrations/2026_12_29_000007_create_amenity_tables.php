<?php

use App\Support\AmenityCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KoriStay's standard amenities, which guests will filter by on the marketplace, and the ones a villa adds itself.
     */
    public function up(): void
    {
        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Null for a standard amenity.
            $table->foreignId('tenant_id')->nullable()->index()->constrained()->restrictOnDelete();
            // Only standard amenities have one. See AmenityCatalog.
            $table->string('key', 50)->nullable()->unique();
            // Shared by the whole property, or of one unit.
            $table->enum('level', ['property', 'unit']);
            $table->string('name_id', 50);
            $table->string('name_en', 50)->nullable();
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

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE amenities ADD CONSTRAINT amenities_key_check CHECK ((key IS NULL) = (tenant_id IS NOT NULL))');
        }

        AmenityCatalog::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_amenities');
        Schema::dropIfExists('property_amenities');
        Schema::dropIfExists('amenities');
    }
};
