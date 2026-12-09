<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil seseorang: foto, tanggal lahir, jenis kelamin, biografi singkat, serta alasan dan batas waktu akun dimatikan.
 * Kolom yang sudah ada dibiarkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = (new (config('lir-kit.user_model')))->getTable();

        $columns = [
            'status' => fn (Blueprint $blueprint) => $blueprint->string('status', 20)->default('active'),
            'suspended_until' => fn (Blueprint $blueprint) => $blueprint->timestamp('suspended_until')->nullable(),
            'status_reason' => fn (Blueprint $blueprint) => $blueprint->string('status_reason')->nullable(),
            'avatar' => fn (Blueprint $blueprint) => $blueprint->string('avatar')->nullable(),
            'birthday' => fn (Blueprint $blueprint) => $blueprint->date('birthday')->nullable(),
            'gender' => fn (Blueprint $blueprint) => $blueprint->string('gender', 10)->nullable(),
            'biodata' => fn (Blueprint $blueprint) => $blueprint->text('biodata')->nullable(),
        ];

        // Aplikasi yang sudah menyimpan foto di `avatar_path` tetap memakainya.
        if (Schema::hasColumn($table, 'avatar_path')) {
            unset($columns['avatar']);
        }

        $previous = Schema::hasColumn($table, 'email') ? 'email' : 'id';

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, function (Blueprint $blueprint) use ($add, $previous) {
                    $add($blueprint)->after($previous);
                });
            }

            $previous = $column;
        }
    }

    public function down(): void
    {
        // Sengaja dibiarkan: sebagian kolom ini mungkin sudah ada sebelumnya, dan berisi data orang.
    }
};
