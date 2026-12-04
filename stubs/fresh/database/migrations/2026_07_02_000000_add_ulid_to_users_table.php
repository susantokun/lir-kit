<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The public id of a user: what the browser sees instead of the numeric id. Placed after `id`, with the username
 * after it (column order only exists on MySQL and MariaDB). Accounts that are already there get one too.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();
        $column = config('lir-kit.ulid.column', 'ulid');
        $username = config('lir-kit.username.column', 'username');

        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->ulid($column)->nullable()->after('id')->unique());
        }

        foreach (DB::table($table)->whereNull($column)->select('id')->lazyById() as $user) {
            DB::table($table)->where('id', $user->id)->update([$column => strtolower((string) Str::ulid())]);
        }

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) && Schema::hasColumn($table, $username)) {
            $length = collect(Schema::getColumns($table))->firstWhere('name', $username)['type'] ?? '';
            $length = (int) preg_replace('/\D/', '', $length) ?: 40;

            // The unique index stays; only the position changes.
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($username, $length)->nullable()->after($column)->change());
        }
    }

    public function down(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();
        $column = config('lir-kit.ulid.column', 'ulid');

        Schema::table($table, function (Blueprint $blueprint) use ($column) {
            $blueprint->dropUnique([$column]);
            $blueprint->dropColumn($column);
        });
    }
};
