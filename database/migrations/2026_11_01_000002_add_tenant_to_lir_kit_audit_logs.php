<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company an audit entry happened in, so a company reads only its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        $name = config('lir-kit.tables.audit_logs', 'lir_audit_logs');

        if (! Schema::hasColumn($name, 'tenant_id')) {
            Schema::table($name, fn (Blueprint $table) => $table->string('tenant_id', 40)->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::table(config('lir-kit.tables.audit_logs', 'lir_audit_logs'), function (Blueprint $table) {
            $table->dropIndex(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};
