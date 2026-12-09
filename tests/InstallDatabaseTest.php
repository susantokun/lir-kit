<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;

afterEach(function () {
    // RefreshDatabase membatalkan transaksinya di koneksi bawaan, yang diganti tes di bawah.
    config(['database.default' => 'testing']);
    (new Filesystem)->deleteDirectory(sys_get_temp_dir().'/lir-kit-install-db');
});

/**
 * Menjadikan koneksi bawaan SQLite yang berkasnya belum ada, lalu path berkas itu.
 */
function missingSqliteDatabase(): string
{
    $path = sys_get_temp_dir().'/lir-kit-install-db/'.uniqid().'/database.sqlite';

    config([
        'database.connections.belum_ada' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true],
        'database.default' => 'belum_ada',
    ]);

    return $path;
}

it('stops before changing anything when the database is missing and nobody can be asked', function (array $options) {
    Process::fake();
    $path = missingSqliteDatabase();

    $this->artisan('lir-kit:install', $options + ['--no-interaction' => true])
        ->expectsOutputToContain('belum ada di koneksi belum_ada')
        ->expectsOutputToContain('Pemasangan dihentikan sebelum mengubah apa pun')
        ->assertFailed();

    expect($path)->not->toBeFile();
    Process::assertNothingRan();
})->with([
    'fresh' => [['--fresh' => true]],
    'existing project' => [['--all' => true]],
]);

it('does not create the database when the answer is no', function () {
    Process::fake();
    $path = missingSqliteDatabase();

    $this->artisan('lir-kit:install', ['--fresh' => true])
        ->expectsConfirmation('Buat database itu sekarang?', 'no')
        ->expectsOutputToContain('Pemasangan dibatalkan')
        ->assertFailed();

    expect($path)->not->toBeFile();
    Process::assertNothingRan();
});

it('creates the missing database when the answer is yes', function () {
    Process::fake();
    $path = missingSqliteDatabase();

    // Skeleton tes bukan aplikasi polos, jadi --fresh berhenti sesudah database dibuat.
    $this->artisan('lir-kit:install', ['--fresh' => true])
        ->expectsConfirmation('Buat database itu sekarang?', 'yes')
        ->expectsOutputToContain('dibuat')
        ->assertFailed();

    expect($path)->toBeFile();
    Process::assertNothingRan();
});

it('stops with the connection error when the database server cannot be reached', function () {
    Process::fake();
    config([
        'database.connections.server_mati' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'lir', 'username' => 'root', 'password' => ''],
        'database.default' => 'server_mati',
    ]);

    $this->artisan('lir-kit:install', ['--fresh' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Tidak bisa terhubung ke database (koneksi server_mati)')
        ->assertFailed();

    Process::assertNothingRan();
});

it('skips the database check when the migrations are not run', function () {
    missingSqliteDatabase();

    $this->artisan('lir-kit:install', ['--only' => 'pelangi', '--no-migrate' => true, '--no-interaction' => true])
        ->doesntExpectOutputToContain('belum ada di koneksi')
        ->expectsOutputToContain('Bagian tidak dikenal')
        ->assertFailed();
});

it('creates the missing database without asking with --create-database', function () {
    Process::fake();
    $path = missingSqliteDatabase();

    $this->artisan('lir-kit:install', ['--fresh' => true, '--create-database' => true, '--no-interaction' => true])
        ->expectsOutputToContain('dibuat')
        ->assertFailed();

    expect($path)->toBeFile();
    Process::assertNothingRan();
});
