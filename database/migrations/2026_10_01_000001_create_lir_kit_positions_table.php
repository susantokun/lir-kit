<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Job titles (jabatan) offered on a person's profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.positions', 'lir_positions'), function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 60)->nullable()->unique();
            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->unsignedSmallInteger('level')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.positions', 'lir_positions'));
    }
};
