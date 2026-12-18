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
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->string('slug', 100)->unique();
            // The villa website's address under the platform domain. Custom domains live in website_domains.
            $table->string('subdomain', 63)->unique();
            $table->jsonb('theme_config')->nullable();

            $table->string('logo', 2048)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->char('currency_code', 3)->default('IDR');
            $table->string('timezone', 64)->default('Asia/Makassar');
            $table->string('locale', 10)->default('en');
            $table->enum('status', ['pending_activation', 'active', 'suspended'])->default('pending_activation');
            $table->jsonb('settings')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
