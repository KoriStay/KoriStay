<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The workspace's own domain, one row per host: the domain itself and its www version. They belong to the
     * workspace instead of the website, because a domain can be connected before anyone saves the website.
     */
    public function up(): void
    {
        Schema::create('website_domains', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Lowercase and in punycode.
            $table->string('host', 253);
            $table->boolean('www');
            // Shown in DNS by whoever controls the domain. Both hosts share it.
            $table->string('token', 64);
            $table->enum('status', ['pending', 'dns_verified', 'ssl_pending', 'active', 'failing', 'disabled'])->default('pending');
            $table->string('failure', 20)->nullable();
            // Guests on the other hosts are sent here. Without one, the subdomain is the main address.
            $table->boolean('is_primary')->default(false);
            // The scheduler looks at a pending host until then.
            $table->timestampTz('checks_until')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();

            // One domain per workspace.
            $table->unique(['tenant_id', 'www']);
        });

        // Anyone can type any domain, so a host only belongs to a workspace once DNS proved it, and until it fails.
        DB::statement("CREATE UNIQUE INDEX website_domains_host_claimed ON website_domains (host) WHERE status NOT IN ('pending', 'failing')");
        DB::statement('CREATE UNIQUE INDEX website_domains_one_primary ON website_domains (tenant_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('website_domains');
    }
};
