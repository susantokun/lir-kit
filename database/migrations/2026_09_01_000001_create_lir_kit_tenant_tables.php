<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.tenants', 'lir_tenants'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // user_id is a string so it fits integer and uuid keys alike.
        Schema::create(config('lir-kit.tables.tenant_user', 'lir_tenant_user'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained(config('lir-kit.tables.tenants', 'lir_tenants'))->cascadeOnDelete();
            $table->string('user_id', 40);
            $table->string('level', 10)->default('member');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.tenant_user', 'lir_tenant_user'));
        Schema::dropIfExists(config('lir-kit.tables.tenants', 'lir_tenants'));
    }
};
