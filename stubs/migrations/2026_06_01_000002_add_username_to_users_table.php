<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();
        $column = config('lir-kit.username.column', 'username');

        if (! Schema::hasColumn($table, $column)) {
            // Nullable: existing accounts have no username until someone gives them one.
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column, 40)->nullable()->unique());
        }
    }

    public function down(): void
    {
        // Left in place on purpose: the column may have existed before, and it holds people's sign-in names.
    }
};
