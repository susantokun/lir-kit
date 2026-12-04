<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A new application's users table: the photo column is called `avatar`, and the columns read in a sensible order with
 * `created_at` and `updated_at` last (column order only exists on MySQL and MariaDB).
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();

        if (Schema::hasColumn($table, 'avatar_path') && ! Schema::hasColumn($table, 'avatar')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('avatar_path', 'avatar'));
        }

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasColumn($table, 'phone')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('phone', 30)->nullable()->after('email')->change());
        }

        if (Schema::hasColumn($table, 'remember_token')) {
            $last = collect(Schema::getColumnListing($table))->reject(fn (string $column) => in_array($column, ['remember_token', 'created_at', 'updated_at'], true))->last();

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('remember_token', 100)->nullable()->after($last)->change());
        }

        foreach (['created_at', 'updated_at'] as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            $last = collect(Schema::getColumnListing($table))->reject(fn (string $name) => $name === $column)->last();

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp($column)->nullable()->after($last)->change());
        }
    }

    public function down(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();

        if (Schema::hasColumn($table, 'avatar') && ! Schema::hasColumn($table, 'avatar_path')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('avatar', 'avatar_path'));
        }
    }
};
