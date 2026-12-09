<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Support\UserKey;

return new class extends Migration
{
    public function up(): void
    {
        // Akun di penyedia identitas milik pengguna mana. Hash menjaga indeks unik tetap pendek.
        Schema::create(config('lir-kit.tables.sso_identities', 'lir_sso_identities'), function (Blueprint $table) {
            $table->id();
            UserKey::column($table, 'user_id')->index();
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
