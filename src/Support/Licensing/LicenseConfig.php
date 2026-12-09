<?php

namespace Lir\Kit\Support\Licensing;

/**
 * Pengaturan lisensi (config 'lir-kit.license'), masing-masing dengan default agar proyek dengan config lama tetap
 * jalan. Tidak ada yang menyala secara bawaan: tanpa server, tanpa kunci, tanpa penegakan.
 */
final class LicenseConfig
{
    public static function serverUrl(): string
    {
        return rtrim((string) config('lir-kit.license.server_url', ''), '/');
    }

    public static function publicKey(): string
    {
        return trim((string) config('lir-kit.license.public_key', ''));
    }

    public static function path(): string
    {
        return rtrim((string) config('lir-kit.license.path', storage_path('app/private/lir-license')), '/\\');
    }

    public static function timeout(): int
    {
        return max(1, (int) config('lir-kit.license.timeout', 10));
    }

    /**
     * Apakah lisensi yang hilang atau kedaluwarsa benar-benar membatasi aplikasi (mode hanya-baca, kuota pengguna, modul).
     */
    public static function enforced(): bool
    {
        return (bool) config('lir-kit.license.enforce', false);
    }

    /**
     * Apakah kit menjadwalkan pemeriksaan harian sendiri.
     */
    public static function autoCheck(): bool
    {
        return filter_var(config('lir-kit.license.auto_check', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * Apakah ada public key untuk memverifikasi berkas lisensi; tanpa itu halaman Lisensi hanya menjelaskan cara memasang.
     */
    public static function configured(): bool
    {
        return self::publicKey() !== '';
    }
}
