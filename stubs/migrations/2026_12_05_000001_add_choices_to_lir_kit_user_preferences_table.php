<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For applications that made the preferences table before 0.20: theme, sidebar and the company worked in last.
 */
return new class extends Migration
{
    public function up(): void
    {
        $name = config('lir-kit.tables.preferences', 'lir_user_preferences');

        $columns = [
            'appearance' => fn (Blueprint $table) => $table->string('appearance', 10)->nullable(),
            'sidebar_open' => fn (Blueprint $table) => $table->boolean('sidebar_open')->nullable(),
            'tenant_id' => fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id')->nullable(),
        ];

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn($name, $column)) {
                Schema::table($name, function (Blueprint $table) use ($add) {
                    $add($table);
                });
            }
        }
    }

    public function down(): void
    {
        // Left in place on purpose: these are people's own choices.
    }
};
