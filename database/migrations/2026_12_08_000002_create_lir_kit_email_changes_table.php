<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Support\UserKey;

return new class extends Migration
{
    public function up(): void
    {
        // Penggantian email sendiri. Sebelum dikonfirmasi email baru: verify_token berlaku sampai expires_at. Sesudahnya
        // (verified_at terisi): email lama bisa membatalkan lewat revert_token sampai revert_until. Hanya hash token yang disimpan.
        Schema::create(config('lir-kit.tables.email_changes', 'lir_email_changes'), function (Blueprint $table) {
            $table->id();
            UserKey::column($table, 'user_id')->index();
            $table->string('email');
            $table->string('old_email');
            $table->string('verify_token', 64)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->string('revert_token', 64)->nullable()->unique();
            $table->timestamp('revert_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.email_changes', 'lir_email_changes'));
    }
};
