<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff notes on a booking, and guest emails in one spelling so a guest's stays can be found by address.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->text('internal_note')->nullable();
            $table->index(['tenant_id', 'guest_email']);
        });

        DB::table('bookings')->whereRaw('guest_email <> lower(guest_email)')->update(['guest_email' => DB::raw('lower(guest_email)')]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'guest_email']);
            $table->dropColumn('internal_note');
        });
    }
};
