<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Support\UserKey;

return new class extends Migration
{
    public function up(): void
    {
        // user_id setipe dengan users.id (bigint, uuid, atau ulid), lihat UserKey.
        Schema::create(config('lir-kit.tables.preferences', 'lir_user_preferences'), function (Blueprint $table) {
            $table->id();
            UserKey::column($table, 'user_id')->unique();
            $table->string('locale', 10)->nullable();
            $table->string('appearance', 10)->nullable();
            $table->boolean('sidebar_open')->nullable();
            // Null = ikut pengaturan perangkat; true = animasi selalu dikurangi untuk orang ini.
            $table->boolean('reduce_motion')->nullable();
            // Susunan kartu per halaman (mis. dashboard): {"dashboard": [{"id": "...", "size": "md", "hidden": true}]}.
            $table->json('layouts')->nullable();
            // Perusahaan terakhir yang dibuka, dibuka lagi saat masuk berikutnya.
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.preferences', 'lir_user_preferences'));
    }
};
