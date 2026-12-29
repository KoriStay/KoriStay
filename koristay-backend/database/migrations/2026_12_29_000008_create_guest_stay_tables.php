<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a stay needs besides the booking: extra charges, everyone who stays, and the form they fill in before arrival.
     */
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->unsignedBigInteger('price');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('booking_charges', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id');
            $table->foreignId('service_id')->nullable();
            $table->enum('kind', ['charge', 'deposit'])->default('charge');
            $table->string('description');
            $table->unsignedSmallInteger('quantity')->default(1);
            // The whole line, in the currency of the booking.
            $table->unsignedBigInteger('amount');
            // The day of the stay it belongs to.
            $table->date('charged_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
            $table->foreign(['tenant_id', 'service_id'])->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
            $table->index(['tenant_id', 'service_id']);
        });

        Schema::create('booking_guests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id');
            $table->string('name');
            $table->char('nationality', 2)->nullable();
            // Encrypted. The photo is on the private disk.
            $table->text('passport_number')->nullable();
            $table->string('passport_path')->nullable();
            // When staff reported the arrival and departure to immigration (APOA).
            $table->timestampTz('apoa_in_at')->nullable();
            $table->timestampTz('apoa_out_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->index(['tenant_id', 'booking_id']);
        });

        Schema::create('online_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->unique();
            $table->string('token_hash', 64)->unique();
            $table->string('arrival_method', 50)->nullable();
            $table->string('flight_number', 20)->nullable();
            $table->timestampTz('arrives_at')->nullable();
            $table->text('requests')->nullable();
            $table->timestampTz('rules_accepted_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->index(['tenant_id', 'booking_id']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE services ADD CONSTRAINT services_price_check CHECK (price >= 0)');
        DB::statement('ALTER TABLE booking_charges ADD CONSTRAINT booking_charges_values_check CHECK (quantity > 0 AND amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('online_checkins');
        Schema::dropIfExists('booking_guests');
        Schema::dropIfExists('booking_charges');
        Schema::dropIfExists('services');
    }
};
