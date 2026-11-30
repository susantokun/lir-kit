<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who is signed in where. Kept by the kit, so it works with every session driver.
        Schema::create(config('lir-kit.tables.user_sessions', 'lir_user_sessions'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 40);
            $table->char('token_hash', 64)->unique();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('device', 120)->nullable();
            $table->string('location', 150)->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason', 20)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
        });

        Schema::create(config('lir-kit.tables.login_history', 'lir_login_history'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 40)->nullable();
            $table->string('identifier', 255)->nullable();
            $table->string('event', 20);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('device', 120)->nullable();
            $table->string('location', 150)->nullable();
            $table->string('detail', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.login_history', 'lir_login_history'));
        Schema::dropIfExists(config('lir-kit.tables.user_sessions', 'lir_user_sessions'));
    }
};
