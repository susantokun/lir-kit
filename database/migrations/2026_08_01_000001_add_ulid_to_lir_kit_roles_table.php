<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('lir-kit.tables.roles', 'lir_roles');

        if (! Schema::hasColumn($table, 'ulid')) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->ulid('ulid')->nullable()->after('id')->unique());
        }

        foreach (DB::table($table)->whereNull('ulid')->select('id')->lazyById() as $role) {
            DB::table($table)->where('id', $role->id)->update(['ulid' => strtolower((string) Str::ulid())]);
        }
    }

    public function down(): void
    {
        Schema::table(config('lir-kit.tables.roles', 'lir_roles'), function (Blueprint $blueprint) {
            $blueprint->dropUnique(['ulid']);
            $blueprint->dropColumn('ulid');
        });
    }
};
