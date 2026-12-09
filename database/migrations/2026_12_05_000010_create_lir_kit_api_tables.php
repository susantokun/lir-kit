<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Support\TenantKey;
use Lir\Kit\Support\UserKey;

/**
 * Token API untuk aplikasi luar, webhook yang dipanggil aplikasi, dan hasil tiap panggilan. Tabel tetap dibuat
 * walau keduanya mati, agar menyalakannya nanti tidak perlu migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.api_tokens', 'lir_api_tokens'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantKey::column($table)->index();
            // Token bertindak sebagai akun ini dan tidak pernah melebihi haknya.
            UserKey::column($table, 'user_id')->index();
            $table->string('name', 80);
            // Dicari lewat hash; salinan terenkripsi hanya untuk menampilkan token lagi di layar.
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->string('prefix', 16);
            $table->json('abilities');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        $webhooks = config('lir-kit.tables.webhooks', 'lir_webhooks');

        Schema::create($webhooks, function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            TenantKey::column($table)->index();
            $table->string('url', 500);
            // Terenkripsi: dibutuhkan dalam bentuk asli untuk menandatangani tiap panggilan.
            $table->text('secret');
            $table->json('events');
            $table->boolean('is_active')->default(true);
            UserKey::column($table, 'created_by')->nullable();
            $table->timestamps();
        });

        Schema::create(config('lir-kit.tables.webhook_deliveries', 'lir_webhook_deliveries'), function (Blueprint $table) use ($webhooks) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('webhook_id')->constrained($webhooks)->cascadeOnDelete();
            $table->string('event', 80);
            $table->longText('payload');
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.webhook_deliveries', 'lir_webhook_deliveries'));
        Schema::dropIfExists(config('lir-kit.tables.webhooks', 'lir_webhooks'));
        Schema::dropIfExists(config('lir-kit.tables.api_tokens', 'lir_api_tokens'));
    }
};
