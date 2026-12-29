<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a workspace pays KoriStay. Guest money never passes through these tables.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->enum('plan', ['starter', 'professional', 'business']);
            $table->enum('status', ['active', 'past_due', 'cancelled', 'ended'])->default('active');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id');
            $table->string('number', 50)->unique();
            $table->unsignedBigInteger('amount');
            $table->char('currency_code', 3)->default('IDR');
            $table->enum('status', ['open', 'paid', 'void'])->default('open');
            $table->date('due_on');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'subscription_id'])->references(['tenant_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->index(['tenant_id', 'subscription_id']);
            $table->index(['status', 'due_on']);
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id');
            $table->string('method', 50);
            $table->string('external_id')->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->timestampTz('paid_at');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'invoice_id'])->references(['tenant_id', 'id'])->on('subscription_invoices')->restrictOnDelete();
            $table->index(['tenant_id', 'invoice_id']);
        });

        Schema::create('tenant_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index()->constrained()->restrictOnDelete();
            $table->enum('status', ['submitted', 'approved', 'rejected'])->default('submitted');
            $table->text('note')->nullable();
            $table->timestampTz('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
        });

        // A workspace has one running subscription, and one request waiting for KoriStay.
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_running ON subscriptions (tenant_id) WHERE status IN ('active', 'past_due')");
        DB::statement("CREATE UNIQUE INDEX tenant_verifications_one_waiting ON tenant_verifications (tenant_id) WHERE status = 'submitted'");

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        DB::statement('ALTER TABLE subscription_invoices ADD CONSTRAINT subscription_invoices_amount_check CHECK (amount >= 0)');
        DB::statement('ALTER TABLE subscription_payments ADD CONSTRAINT subscription_payments_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_verifications');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
    }
};
