<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What KoriStay charges for marketplace bookings, and the guests it sent to a villa.
     */
    public function up(): void
    {
        Schema::create('commission_rates', function (Blueprint $table) {
            $table->id();
            // Null is the general rate. A workspace's own rate goes first.
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('percent', 5, 2);
            $table->text('reason')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'starts_at']);
        });

        Schema::create('marketplace_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('clicked_at');
            $table->timestampTz('expires_at');

            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE commission_rates ADD CONSTRAINT commission_rates_values_check CHECK (percent BETWEEN 0 AND 100 AND (ends_at IS NULL OR ends_at > starts_at))');
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_referrals');
        Schema::dropIfExists('commission_rates');
    }
};
