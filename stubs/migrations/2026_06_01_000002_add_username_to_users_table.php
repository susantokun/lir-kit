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
            // Nullable: akun yang sudah ada belum punya username sampai ada yang memberinya.
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column, 40)->nullable()->unique());
        }
    }

    public function down(): void
    {
        // Sengaja dibiarkan: kolomnya mungkin sudah ada sebelumnya, dan berisi nama masuk orang.
    }
};
