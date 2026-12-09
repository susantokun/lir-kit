<?php

namespace Lir\Kit\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Titik temu kit dengan aplikasi. Bind implementasi sendiri untuk menyesuaikan masuk dengan kode dengan aturan
 * aplikasi (akun nonaktif, single sign-on, satu sesi per orang, jejak audit). Implementasi bawaan tidak melakukan
 * hal khusus, jadi kit langsung jalan.
 */
interface LoginHooks
{
    /**
     * Apakah orang ini boleh dikirimi kode (akun nonaktif, atau yang wajib SSO, tidak boleh).
     */
    public function canReceiveCode(Authenticatable $user): bool;

    /**
     * Sesi lain orang ini yang masih aktif, atau null. Dikembalikan sebagai ['ip', 'device', 'location', 'last_activity']
     * agar halaman login bisa menawarkan pengambilalihan.
     *
     * @return array<string, mixed>|null
     */
    public function sessionConflict(Authenticatable $user): ?array;

    /**
     * Apakah setelah kode orang ini masih harus lolos faktor kedua (aplikasi authenticator).
     */
    public function requiresSecondFactor(Authenticatable $user): bool;

    /**
     * Dipanggil setelah kode diterima dan tepat sebelum orangnya masuk (akhiri sesi lain di sini).
     */
    public function signedIn(Authenticatable $user): void;

    /**
     * Kejadian masuk untuk riwayat login: 'berhasil', 'gagal', ...
     */
    public function recordLogin(string $event, ?Authenticatable $user, ?string $identifier, ?string $detail): void;

    /**
     * Entri jejak audit: apa yang berubah dan siapa pelakunya.
     */
    public function audit(string $action, ?Authenticatable $actor, mixed $before = null, mixed $after = null): void;
}
