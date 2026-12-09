<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Support\TenantKey;
use Lir\Kit\Support\UserKey;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.roles', 'lir_roles'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->nullable()->unique();
            TenantKey::column($table);
            $table->string('key', 60);
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
        });

        Schema::create(config('lir-kit.tables.role_permissions', 'lir_role_permissions'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained(config('lir-kit.tables.roles', 'lir_roles'))->cascadeOnDelete();
            $table->string('permission', 100);

            $table->unique(['role_id', 'permission']);
        });

        // user_id setipe dengan users.id (bigint, uuid, atau ulid), lihat UserKey.
        Schema::create(config('lir-kit.tables.role_user', 'lir_role_user'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained(config('lir-kit.tables.roles', 'lir_roles'))->cascadeOnDelete();
            UserKey::column($table, 'user_id');

            $table->unique(['role_id', 'user_id']);
            $table->index('user_id');
        });

        // Superadmin menjadi peran pertama (id 1). Aplikasi dengan tenant_resolver membuat perannya sendiri.
        if (config('lir-kit.tenant_resolver') === null) {
            DB::table(config('lir-kit.tables.roles', 'lir_roles'))->insert([
                'ulid' => strtolower((string) Str::ulid()),
                'tenant_id' => TenantKey::type() === TenantKey::INT ? 0 : '0',
                'key' => 'superadmin',
                'name' => __('Superadmin'),
                'description' => __('Memegang semua hak akses.'),
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.role_user', 'lir_role_user'));
        Schema::dropIfExists(config('lir-kit.tables.role_permissions', 'lir_role_permissions'));
        Schema::dropIfExists(config('lir-kit.tables.roles', 'lir_roles'));
    }
};
