<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a workspace may use, and the last day it may do so. Without a date the plan does not end by itself.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->enum('plan', ['starter', 'professional', 'business'])->default('starter');
            $table->boolean('is_trial')->default(true);
            $table->date('plan_ends_on')->nullable();
        });

        // Workspaces from before plans existed keep what they have until a plan is chosen for them.
        DB::table('tenants')->update(['plan' => 'business', 'is_trial' => false]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['plan', 'is_trial', 'plan_ends_on']);
        });
    }
};
