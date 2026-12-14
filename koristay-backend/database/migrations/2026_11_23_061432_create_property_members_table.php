<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_member_id');
            $table->foreignId('property_id');
            $table->timestampsTz();
            $table->unique(['tenant_member_id', 'property_id']);
            $table->foreign(['tenant_id', 'tenant_member_id'])->references(['tenant_id', 'id'])->on('tenant_members')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
            $table->index(['tenant_id', 'property_id']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('property_members');
    }
};
