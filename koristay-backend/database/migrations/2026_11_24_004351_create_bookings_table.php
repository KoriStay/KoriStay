<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->string('booking_code')->unique();
            $table->string('guest_name');
            $table->string('guest_email');
            $table->string('guest_phone')->nullable();
            $table->enum('locale', ['id', 'en'])->default('id');
            $table->unsignedSmallInteger('guests');
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedBigInteger('total_price');
            $table->string('status')->default('pending');
            $table->string('source')->default('villa_web');
            $table->timestamp('expires_at')->nullable();
            // Why the guest left while money was still open.
            $table->string('unsettled_reason', 500)->nullable();
            // Copies from the day of booking, so later changes to the policy or the rate leave it alone.
            $table->jsonb('cancellation_policy')->nullable();
            $table->decimal('commission_rate', 5, 2)->nullable();
            // The guest's own account, if they have one.
            $table->foreignId('guest_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['status', 'expires_at']);

            $table->index(['unit_id', 'check_in', 'check_out', 'status']);
            $table->foreign(['tenant_id', 'unit_id'])->references(['tenant_id', 'id'])->on('units')->restrictOnDelete();
            $table->index(['tenant_id', 'unit_id']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_check_out_after_check_in CHECK (check_out > check_in)');

        DB::statement(<<<'SQL'
            ALTER TABLE bookings ADD CONSTRAINT bookings_unit_dates_no_overlap
            EXCLUDE USING gist (unit_id WITH =, daterange(check_in, check_out, '[)') WITH &&)
            WHERE (status IN ('pending', 'confirmed', 'checked_in'))
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
