<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Job titles belong to a company ('0' = the application, as before). A code is unique within its company.
 */
return new class extends Migration
{
    public function up(): void
    {
        $name = config('lir-kit.tables.positions', 'lir_positions');

        if (Schema::hasColumn($name, 'tenant_id')) {
            return;
        }

        // Looked up by column: a renamed table keeps the index name it was created with.
        $unique = collect(Schema::getIndexes($name))->first(fn (array $index) => $index['unique'] && $index['columns'] === ['code']);

        Schema::table($name, function (Blueprint $table) use ($unique) {
            if ($unique !== null) {
                $table->dropUnique($unique['name']);
            }

            $table->string('tenant_id', 40)->default('0')->after('id');
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        $name = config('lir-kit.tables.positions', 'lir_positions');

        Schema::table($name, function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'code']);
            $table->dropColumn('tenant_id');
            $table->unique('code');
        });
    }
};
