<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the application adds to the users table: sign-in name, phone number, status, profile photo and two-factor
 * authentication (Fortify). Columns that are already there are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'username' => fn (Blueprint $table) => $table->string('username', 40)->nullable()->unique(),
            'phone' => fn (Blueprint $table) => $table->string('phone', 30)->nullable(),
            'status' => fn (Blueprint $table) => $table->string('status', 20)->default('active'),
            'avatar_path' => fn (Blueprint $table) => $table->string('avatar_path')->nullable(),
            'two_factor_secret' => fn (Blueprint $table) => $table->text('two_factor_secret')->nullable(),
            'two_factor_recovery_codes' => fn (Blueprint $table) => $table->text('two_factor_recovery_codes')->nullable(),
            'two_factor_confirmed_at' => fn (Blueprint $table) => $table->timestamp('two_factor_confirmed_at')->nullable(),
        ];

        $missing = array_filter($columns, fn (string $column) => ! Schema::hasColumn('users', $column), ARRAY_FILTER_USE_KEY);

        Schema::table('users', function (Blueprint $table) use ($missing) {
            foreach ($missing as $add) {
                $add($table);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'phone', 'status', 'avatar_path', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
