<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One website per workspace: a draft that staff edit, and the versions they published. The newest version is
     * the one guests see.
     */
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            // Checked against contracts/website/sections.json. Access rights are never stored here.
            $table->jsonb('draft');
            // Raised by every change to the draft, so two editors cannot overwrite each other unnoticed.
            $table->unsignedInteger('draft_revision');
            // The number of the version last copied into the draft, kept until the draft is published or discarded.
            $table->unsignedInteger('draft_restored_from')->nullable();
            $table->foreignId('draft_updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('draft_updated_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('website_versions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('website_id');
            $table->unsignedInteger('number');
            $table->unsignedSmallInteger('schema_version');
            $table->jsonb('content');
            $table->unsignedInteger('restored_from')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at');

            $table->unique(['tenant_id', 'id']);
            $table->unique(['website_id', 'number']);
            $table->foreign(['tenant_id', 'website_id'])->references(['tenant_id', 'id'])->on('websites')->restrictOnDelete();
        });

        // Photos in the draft and in each version. A photo in use cannot be deleted, and the photos of the newest
        // version are public.
        Schema::create('website_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('website_id');
            // Null for the draft.
            $table->foreignId('website_version_id')->nullable();
            $table->foreignId('media_id');

            $table->foreign(['tenant_id', 'website_id'])->references(['tenant_id', 'id'])->on('websites')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'website_version_id'])->references(['tenant_id', 'id'])->on('website_versions')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'media_id'])->references(['tenant_id', 'id'])->on('media')->restrictOnDelete();
            $table->index(['website_id', 'website_version_id']);
            $table->index(['website_version_id']);
            $table->index(['tenant_id', 'media_id']);
        });

        // Published versions never change. Restoring one copies it into the draft.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION koristay_reject_version_change() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Published website versions cannot be changed';
                END;
                $$;
                CREATE TRIGGER website_versions_unchanged BEFORE UPDATE ON website_versions
                FOR EACH STATEMENT EXECUTE FUNCTION koristay_reject_version_change();
                SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER website_versions_unchanged BEFORE UPDATE ON website_versions BEGIN SELECT RAISE(ABORT,'Published website versions cannot be changed'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('website_media');
        Schema::dropIfExists('website_versions');
        Schema::dropIfExists('websites');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS koristay_reject_version_change()');
        }
    }
};
