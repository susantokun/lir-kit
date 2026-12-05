<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API tokens for outside applications, the webhooks the application calls, and what became of each call. The tables
 * are made even while both parts are off, so switching one on later needs no migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.api_tokens', 'lir_api_tokens'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('tenant_id', 40)->default('0')->index();
            // The token acts as this account and never beyond what it may do.
            $table->string('user_id', 40)->index();
            $table->string('name', 80);
            // Looked up by the hash; the encrypted copy is only for reading the token again on the screen.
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
            $table->string('tenant_id', 40)->default('0')->index();
            $table->string('url', 500);
            // Encrypted: needed in the clear to sign each call.
            $table->text('secret');
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->string('created_by', 40)->nullable();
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
