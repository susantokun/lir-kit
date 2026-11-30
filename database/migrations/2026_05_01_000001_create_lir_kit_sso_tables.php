<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which account at the identity provider belongs to which user. The hash keeps the unique index short.
        Schema::create(config('lir-kit.tables.sso_identities', 'lir_sso_identities'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 40)->index();
            $table->string('issuer', 255);
            $table->string('subject', 255);
            $table->char('identity_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.sso_identities', 'lir_sso_identities'));
    }
};
