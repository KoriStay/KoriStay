<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * One row per date range in which a unit cannot be sold: a holding booking, a manual block or
     * nights that an event in another calendar closes. Availability is decided here for every source.
     */
    public function up(): void
    {
        Schema::create('unit_occupancies', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->foreignId('booking_id')->nullable()->unique();
            // Not unique: an event around a booking closes the nights before and after it.
            $table->foreignId('calendar_event_id')->nullable();
            $table->enum('kind', ['booking', 'block', 'external']);
            $table->enum('reason', ['maintenance', 'owner_use', 'other'])->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'calendar_event_id'])->references(['tenant_id', 'id'])->on('calendar_events')->cascadeOnDelete();
            $table->index(['unit_id', 'starts_on', 'ends_on']);
            $table->index(['tenant_id', 'unit_id']);
            $table->index(['tenant_id', 'calendar_event_id']);
            $table->unique(['tenant_id', 'id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE unit_occupancies ADD CONSTRAINT unit_occupancies_ends_after_start CHECK (ends_on > starts_on)');
            DB::statement("ALTER TABLE unit_occupancies ADD CONSTRAINT unit_occupancies_booking_kind CHECK ((kind = 'booking') = (booking_id IS NOT NULL))");
            DB::statement("ALTER TABLE unit_occupancies ADD CONSTRAINT unit_occupancies_external_kind CHECK ((kind = 'external') = (calendar_event_id IS NOT NULL))");
            // ends_on is exclusive, like check_out: a stay may start on the day another range ends.
            DB::statement(<<<'SQL'
                ALTER TABLE unit_occupancies ADD CONSTRAINT unit_occupancies_no_overlap
                EXCLUDE USING gist (unit_id WITH =, daterange(starts_on, ends_on, '[)') WITH &&)
                SQL);
        }

        $now = now();
        DB::table('bookings')->whereIn('status', ['pending', 'confirmed', 'checked_in'])->orderBy('id')
            ->chunkById(500, function ($bookings) use ($now) {
                DB::table('unit_occupancies')->insert($bookings->map(fn ($booking) => [
                    'ulid' => (string) Str::ulid(), 'tenant_id' => $booking->tenant_id, 'unit_id' => $booking->unit_id,
                    'booking_id' => $booking->id, 'kind' => 'booking',
                    'starts_on' => $booking->check_in, 'ends_on' => $booking->check_out,
                    'created_at' => $now, 'updated_at' => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_occupancies');
    }
};
