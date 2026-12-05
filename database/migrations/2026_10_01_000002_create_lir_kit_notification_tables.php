<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The notices behind the bell. Kept apart from Laravel's own `notifications` table, which an application may use
 * for something of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.notifications', 'lir_notifications'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('user_id', 40);
            $table->string('type', 40)->default('info');
            $table->string('title');
            $table->text('message')->nullable();
            $table->json('params')->nullable();
            $table->string('url', 500)->nullable();
            // Set for reminders, so the same one is not given twice.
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
