<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per unit and booking site, for both directions: the address KoriStay reads, and the token in the address
     * that site reads. The nights an event closes are in unit_occupancies, which is why this comes first.
     */
    public function up(): void
    {
        Schema::create('calendar_feeds', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->enum('channel', ['airbnb', 'booking_com', 'agoda', 'vrbo', 'other']);
            // Encrypted, because anyone with the address can read the calendar. Null while only the other site reads ours.
            $table->text('url')->nullable();
            $table->string('token', 64)->unique();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->enum('last_error', ['unreachable', 'not_found', 'invalid', 'incomplete'])->nullable();
            // When the other site last read our calendar.
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
            $table->index('checked_at');
        });
        DB::statement("CREATE UNIQUE INDEX calendar_feeds_one_per_channel ON calendar_feeds (unit_id, channel) WHERE channel <> 'other'");

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('calendar_feed_id');
            $table->string('uid');
            $table->date('starts_on');
            // Exclusive, like check_out.
            $table->date('ends_on');
            // Shares nights with a booking of ours and may be another guest.
            $table->boolean('is_conflict')->default(false);
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'calendar_feed_id'])->references(['tenant_id', 'id'])->on('calendar_feeds')->cascadeOnDelete();
            $table->index(['tenant_id', 'calendar_feed_id']);
            $table->unique(['calendar_feed_id', 'uid']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE calendar_events ADD CONSTRAINT calendar_events_dates_check CHECK (ends_on > starts_on)');
        DB::statement('ALTER TABLE calendar_events ADD CONSTRAINT calendar_events_handled_check CHECK (is_conflict OR handled_at IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('calendar_feeds');
    }
};
