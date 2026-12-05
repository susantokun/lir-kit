<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The proof of payment that may come with a request to extend a subscription.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('lir-kit.tables.subscription_renewals', 'lir_subscription_renewals'), function (Blueprint $table) {
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(config('lir-kit.tables.subscription_renewals', 'lir_subscription_renewals'), function (Blueprint $table) {
            $table->dropColumn(['proof_path', 'proof_name']);
        });
    }
};
