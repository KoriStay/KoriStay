<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Calendars of other booking sites that KoriStay reads, and the dates found in them. A date that clashes with a
     * booking is kept and flagged, but only a free one gets a row in unit_occupancies.
     */
    public function up(): void
    {
        Schema::create('calendar_feeds', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->string('channel', 50);
            // Encrypted, because anyone with the address can read the calendar.
            $table->text('url');
            $table->timestampTz('last_synced_at')->nullable();
            $table->string('last_error')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
            $table->index('last_synced_at');
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('calendar_feed_id');
            // Null for a clash. Reading the calendar again brings back an event whose range was removed.
            $table->foreignId('occupancy_id')->nullable()->unique();
            $table->string('uid');
            $table->date('starts_on');
            // Exclusive, like check_out.
            $table->date('ends_on');
            $table->boolean('is_conflict')->default(false);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'calendar_feed_id'])->references(['tenant_id', 'id'])->on('calendar_feeds')->cascadeOnDelete();
            $table->index(['tenant_id', 'calendar_feed_id']);
            $table->foreign(['tenant_id', 'occupancy_id'])->references(['tenant_id', 'id'])->on('unit_occupancies')->cascadeOnDelete();
            $table->index(['tenant_id', 'occupancy_id']);
            $table->unique(['calendar_feed_id', 'uid']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE calendar_events ADD CONSTRAINT calendar_events_dates_check CHECK (ends_on > starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('calendar_feeds');
    }
};
