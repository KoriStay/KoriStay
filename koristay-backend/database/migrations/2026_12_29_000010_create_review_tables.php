<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One review per booking. The row is made with the link the guest gets, and filled in when they send it.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->unique();
            $table->foreignId('unit_id');
            $table->string('token_hash', 64)->unique();
            $table->unsignedSmallInteger('rating')->nullable();
            $table->jsonb('aspects')->nullable();
            $table->text('body')->nullable();
            // Shown instead of body while contact details in it are covered.
            $table->text('masked_body')->nullable();
            // Only the villa reads it.
            $table->text('private_note')->nullable();
            $table->string('display_name', 100)->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->text('reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });

        Schema::create('review_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('review_id');
            $table->string('reason', 100);
            $table->enum('status', ['open', 'decided', 'withdrawn'])->default('open');
            $table->enum('decision', ['keep', 'mask', 'hide'])->nullable();
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'review_id'])->references(['tenant_id', 'id'])->on('reviews')->restrictOnDelete();
            $table->index(['tenant_id', 'review_id']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("CREATE UNIQUE INDEX review_reports_one_open ON review_reports (review_id) WHERE status = 'open'");

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating IS NULL OR rating BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_submitted_check CHECK (submitted_at IS NULL OR (rating IS NOT NULL AND body IS NOT NULL AND display_name IS NOT NULL))');
        DB::statement('ALTER TABLE review_reports ADD CONSTRAINT review_reports_decided_check CHECK ((status = \'decided\') = (decision IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reports');
        Schema::dropIfExists('reviews');
    }
};
