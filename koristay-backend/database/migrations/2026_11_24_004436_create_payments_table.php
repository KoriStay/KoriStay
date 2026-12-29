<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id');
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('gateway');
            $table->string('external_id')->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->string('status')->default('unpaid');
            $table->jsonb('raw_payload')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
            $table->unique(['tenant_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
