<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Messages the villa sends by itself, and what was sent to whom.
     */
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('trigger', 50);
            $table->enum('channel', ['whatsapp', 'email']);
            $table->text('body_id');
            $table->text('body_en')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'trigger', 'channel']);
        });

        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id');
            $table->foreignId('booking_id');
            $table->enum('locale', ['id', 'en']);
            $table->enum('status', ['queued', 'sent', 'failed'])->default('queued');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'template_id'])->references(['tenant_id', 'id'])->on('message_templates')->restrictOnDelete();
            $table->index(['tenant_id', 'template_id']);
            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->index(['tenant_id', 'booking_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
        Schema::dropIfExists('message_templates');
    }
};
