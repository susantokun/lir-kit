<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // user_id is a string so it fits integer and uuid keys alike.
        Schema::create(config('lir-kit.tables.preferences', 'lir_user_preferences'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 40)->unique();
            $table->string('locale', 10)->nullable();
            $table->string('appearance', 10)->nullable();
            $table->boolean('sidebar_open')->nullable();
            // The company worked in last, opened again at the next sign-in.
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.preferences', 'lir_user_preferences'));
    }
};
