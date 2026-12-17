<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prices that differ from the unit's base price, minimum stays, and the price of every night kept on the
     * booking so later price changes leave it alone.
     */
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->unsignedBigInteger('weekend_price')->nullable();
            $table->unsignedSmallInteger('min_nights')->default(1);
        });

        Schema::create('unit_rates', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->enum('kind', ['season', 'special']);
            $table->string('name', 100);
            // Both dates are nights the rate applies to.
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('weekend_price')->nullable();
            $table->unsignedSmallInteger('min_nights')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['unit_id', 'starts_on', 'ends_on']);
            $table->index(['tenant_id', 'unit_id']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->jsonb('nightly_rates')->nullable();
        });
        // Bookings made before this spread their total evenly, with the remainder on the first night.
        DB::table('bookings')->whereNull('nightly_rates')->orderBy('id')->chunkById(500, function ($bookings) {
            foreach ($bookings as $booking) {
                $from = new DateTimeImmutable(substr((string) $booking->check_in, 0, 10));
                $nights = max((int) $from->diff(new DateTimeImmutable(substr((string) $booking->check_out, 0, 10)))->days, 1);
                $each = intdiv((int) $booking->total_price, $nights);
                $rates = [];
                for ($night = 0; $night < $nights; $night++) {
                    $rates[] = ['date' => $from->modify("+{$night} days")->format('Y-m-d'), 'price' => $each + ($night === 0 ? (int) $booking->total_price - $each * $nights : 0)];
                }
                DB::table('bookings')->where('id', $booking->id)->update(['nightly_rates' => json_encode($rates)]);
            }
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE units ADD CONSTRAINT units_min_nights_check CHECK (min_nights BETWEEN 1 AND 365)');
        DB::statement('ALTER TABLE unit_rates ADD CONSTRAINT unit_rates_dates_check CHECK (ends_on >= starts_on)');
        DB::statement('ALTER TABLE unit_rates ADD CONSTRAINT unit_rates_min_nights_check CHECK (min_nights IS NULL OR min_nights BETWEEN 1 AND 365)');
        // Two seasons, or two special dates, never claim the same night of a unit. A special date may sit inside a season.
        DB::statement(<<<'SQL'
            ALTER TABLE unit_rates ADD CONSTRAINT unit_rates_no_overlap
            EXCLUDE USING gist (unit_id WITH =, kind WITH =, daterange(starts_on, ends_on, '[]') WITH &&)
            SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE units DROP CONSTRAINT units_min_nights_check');
        }
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('nightly_rates');
        });
        Schema::dropIfExists('unit_rates');
        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['weekend_price', 'min_nights']);
        });
    }
};
