<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The channel manager: its connection, which unit is which room there, and the reservations it sends.
     */
    public function up(): void
    {
        Schema::create('channel_connections', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('provider', 50);
            $table->string('external_id');
            $table->enum('status', ['pending', 'active', 'failing', 'disabled'])->default('pending');
            $table->timestampTz('connected_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['provider', 'external_id']);
        });

        Schema::create('channel_unit_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('connection_id');
            $table->foreignId('unit_id');
            $table->string('external_room_id');
            $table->string('external_rate_id');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('channel_connections')->cascadeOnDelete();
            $table->index(['tenant_id', 'connection_id']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['tenant_id', 'unit_id']);
            $table->unique(['connection_id', 'external_room_id', 'external_rate_id'], 'channel_unit_mappings_room_rate_unique');
        });

        Schema::create('channel_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('connection_id');
            // Null while the reservation clashes and staff still have to decide.
            $table->foreignId('booking_id')->nullable()->unique();
            $table->string('external_id');
            $table->string('channel', 50);
            $table->enum('payment_model', ['ota_collect', 'hotel_collect']);
            $table->boolean('is_conflict')->default(false);
            $table->jsonb('payload');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'connection_id'])->references(['tenant_id', 'id'])->on('channel_connections')->restrictOnDelete();
            $table->index(['tenant_id', 'connection_id']);
            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
            $table->unique(['connection_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_reservations');
        Schema::dropIfExists('channel_unit_mappings');
        Schema::dropIfExists('channel_connections');
    }
};
