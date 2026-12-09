<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Support\UserKey;

/**
 * Pemberitahuan di balik ikon lonceng. Terpisah dari tabel `notifications` milik Laravel, yang mungkin dipakai aplikasi
 * untuk keperluannya sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.notifications', 'lir_notifications'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            UserKey::column($table, 'user_id');
            $table->string('type', 40)->default('info');
            $table->string('title');
            $table->text('message')->nullable();
            $table->json('params')->nullable();
            $table->string('url', 500)->nullable();
            // Diisi untuk pengingat, agar pengingat yang sama tidak dikirim dua kali.
            $table->string('dedupe', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->unique(['user_id', 'dedupe']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.notifications', 'lir_notifications'));
    }
};
