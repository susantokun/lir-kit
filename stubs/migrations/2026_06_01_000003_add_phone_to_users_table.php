<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();
        $column = config('lir-kit.phone.column', 'phone');

        if (! Schema::hasColumn($table, $column)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string($column, 30)->nullable());
        }
    }

    public function down(): void
    {
        // Sengaja dibiarkan: kolomnya mungkin sudah ada sebelumnya, dan berisi nomor orang.
    }
};
