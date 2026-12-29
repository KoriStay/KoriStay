<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Online payments go to the villa's own gateway account. KoriStay only records them and the share it takes.
     */
    public function up(): void
    {
        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            // Free until this many days before check-in. After that the guest gets this percentage back.
            $table->unsignedSmallInteger('free_until_days');
            $table->unsignedSmallInteger('refund_percent');
            $table->text('text_id');
            $table->text('text_en')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('provider', 50);
            $table->string('external_id');
            $table->enum('status', ['pending', 'verified', 'rejected', 'disabled'])->default('pending');
            // Cards cost the villa the most, so it turns them on itself.
            $table->boolean('card_enabled')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['provider', 'external_id']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->foreignId('payment_id')->nullable();
            $table->string('external_id');
            $table->jsonb('payload');
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();

            $table->foreign(['tenant_id', 'account_id'])->references(['tenant_id', 'id'])->on('payment_accounts')->restrictOnDelete();
            $table->index(['tenant_id', 'account_id']);
            $table->foreign(['tenant_id', 'payment_id'])->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
            $table->index(['tenant_id', 'payment_id']);
            // Gateways send the same notice again until it is answered.
            $table->unique(['account_id', 'external_id']);
        });

        Schema::create('platform_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id');
            $table->enum('kind', ['free_plan', 'marketplace']);
            $table->decimal('rate', 5, 2);
            // What the rate applies to: the payment without hotel tax.
            $table->unsignedBigInteger('base_amount');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'payment_id'])->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
            $table->index(['tenant_id', 'payment_id']);
            $table->unique(['payment_id', 'kind']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE cancellation_policies ADD CONSTRAINT cancellation_policies_values_check CHECK (free_until_days >= 0 AND refund_percent BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE platform_fees ADD CONSTRAINT platform_fees_values_check CHECK (rate BETWEEN 0 AND 100 AND base_amount >= 0 AND amount >= 0 AND refunded_amount BETWEEN 0 AND amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_fees');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('cancellation_policies');
    }
};
