<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat job antrean dan tugas terjadwal untuk halaman Antrean & Jadwal. Hanya disimpan beberapa hari
 * (config 'lir-kit.monitor.keep_days'), lalu dibersihkan otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('lir-kit.tables.job_runs', 'lir_job_runs'), function (Blueprint $table) {
            $table->id();
            // job atau task (tugas terjadwal).
            $table->string('kind', 8);
            // UUID job, atau sidik tugas terjadwal (ekspresi + perintah).
            $table->string('key', 64);
            $table->string('name');
            $table->string('connection', 64)->nullable();
            $table->string('queue', 128)->nullable();
            // running, done, failed, released, atau skipped.
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->text('exception')->nullable();
            $table->timestamp('started_at', 3);
            $table->timestamp('finished_at', 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->index(['kind', 'started_at']);
            $table->index(['kind', 'key', 'started_at']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('lir-kit.tables.job_runs', 'lir_job_runs'));
    }
};
