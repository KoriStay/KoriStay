<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a villa is: the regency decides its tax and time zone, the area is the name guests search for.
     * KoriStay manages both, so neither belongs to a workspace.
     */
    public function up(): void
    {
        Schema::create('regencies', function (Blueprint $table) {
            $table->id();
            $table->string('province', 100);
            $table->string('name', 100);
            $table->string('timezone', 64);
            // Hotel tax in percent.
            $table->decimal('pbjt_rate', 5, 2);
            $table->timestampsTz();

            $table->unique(['province', 'name']);
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Only prefills new villas. Changing it leaves existing villas alone.
            $table->foreignId('regency_id')->index()->constrained()->restrictOnDelete();
            $table->string('province', 100);
            $table->string('name', 100);
            $table->string('slug', 150)->unique();
            $table->text('intro_id')->nullable();
            $table->text('intro_en')->nullable();
            $table->boolean('auto_faq')->default(true);
            $table->timestampsTz();
        });

        Schema::create('area_slugs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->index()->constrained()->cascadeOnDelete();
            // An address the area had before it was renamed. It redirects to the current one.
            $table->string('slug', 150)->unique();
            $table->timestampsTz();
        });

        Schema::create('area_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            // Both hold the text per language: {"id": "...", "en": "..."}.
            $table->jsonb('question');
            $table->jsonb('answer');
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();

            $table->unique(['area_id', 'position']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE regencies ADD CONSTRAINT regencies_pbjt_rate_check CHECK (pbjt_rate BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('area_faqs');
        Schema::dropIfExists('area_slugs');
        Schema::dropIfExists('areas');
        Schema::dropIfExists('regencies');
    }
};
