<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Amounts get the currency they were charged in, payments can be recorded by staff, and guests can
     * hand in a transfer proof. On Postgres statuses are checked and times carry their zone.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->char('currency_code', 3)->default('IDR');
        });
        DB::statement('UPDATE bookings SET currency_code = (SELECT currency_code FROM tenants WHERE tenants.id = bookings.tenant_id)');

        Schema::create('transfer_proofs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id');
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->enum('status', ['submitted', 'accepted', 'rejected'])->default('submitted');
            $table->enum('reject_reason', ['funds_not_received', 'amount_mismatch', 'unreadable', 'other'])->nullable();
            $table->string('reject_message', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'booking_id'])->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->index(['tenant_id', 'booking_id']);
            $table->index(['status', 'created_at']);
        });
        // A booking has one proof waiting for staff at a time.
        DB::statement("CREATE UNIQUE INDEX transfer_proofs_one_waiting ON transfer_proofs (booking_id) WHERE status = 'submitted'");

        Schema::table('payments', function (Blueprint $table) {
            $table->ulid('ulid')->nullable()->unique();
            $table->enum('kind', ['payment', 'refund'])->default('payment');
            $table->enum('method', ['cash', 'bank_transfer', 'gateway', 'deposit'])->default('gateway');
            $table->char('currency_code', 3)->default('IDR');
            $table->timestampTz('paid_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('transfer_proof_id')->nullable()->constrained('transfer_proofs')->nullOnDelete();
        });
        DB::table('payments')->whereNull('ulid')->orderBy('id')->each(
            fn ($payment) => DB::table('payments')->where('id', $payment->id)->update(['ulid' => (string) Str::ulid()])
        );
        DB::statement('UPDATE payments SET currency_code = (SELECT currency_code FROM bookings WHERE bookings.id = payments.booking_id)');

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE payments ALTER COLUMN ulid SET NOT NULL');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ('pending', 'confirmed', 'checked_in', 'completed', 'cancelled'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_source_check CHECK (source IN ('villa_web', 'marketplace', 'erp_manual'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('unpaid', 'expired', 'paid', 'refunded'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE transfer_proofs ADD CONSTRAINT transfer_proofs_rejection CHECK ((status = 'rejected') = (reject_reason IS NOT NULL))");
        // Sessions run in UTC, so the stored values are read as UTC.
        foreach (['bookings' => ['expires_at', 'created_at', 'updated_at'], 'payments' => ['created_at', 'updated_at']] as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} TYPE timestamptz USING {$column} AT TIME ZONE 'UTC'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['bookings' => ['expires_at', 'created_at', 'updated_at'], 'payments' => ['created_at', 'updated_at']] as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} TYPE timestamp USING {$column} AT TIME ZONE 'UTC'");
                }
            }
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_amount_positive');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_status_check');
            DB::statement('ALTER TABLE bookings DROP CONSTRAINT bookings_source_check');
            DB::statement('ALTER TABLE bookings DROP CONSTRAINT bookings_status_check');
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_proof_id');
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropUnique(['ulid']);
            $table->dropColumn(['ulid', 'kind', 'method', 'currency_code', 'paid_at', 'note']);
        });
        Schema::dropIfExists('transfer_proofs');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('currency_code');
        });
    }
};
