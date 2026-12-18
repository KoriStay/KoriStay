<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Photos for villa websites and units. A photo uploaded for a unit belongs to that unit's property, so staff
     * limited to other properties cannot see it.
     */
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['processing', 'ready', 'failed'])->default('processing');
            $table->string('mime', 50);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            // Widths of the WebP copies, and their size together.
            $table->jsonb('variants')->nullable();
            $table->unsignedBigInteger('bytes')->default(0);
            // Copied to the public disk while a unit or a published website uses it.
            $table->boolean('is_public')->default(false);
            $table->string('alt_id', 150);
            $table->string('alt_en', 150)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->restrictOnDelete();
            $table->index(['tenant_id', 'property_id']);
        });

        Schema::create('unit_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->foreignId('media_id');
            $table->unsignedSmallInteger('position');

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            // A photo in use cannot be deleted from under a unit.
            $table->foreign(['tenant_id', 'media_id'])->references(['tenant_id', 'id'])->on('media')->restrictOnDelete();
            $table->unique(['unit_id', 'position']);
            $table->unique(['unit_id', 'media_id']);
            $table->index(['tenant_id', 'media_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_photos');
        Schema::dropIfExists('media');
    }
};
