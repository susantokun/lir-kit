<?php

namespace Lir\Kit\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cara kit menampilkan dan mengubah pengguna aplikasi di layar Pengguna. Implementasi bawaan memakai model Eloquent di
 * config 'lir-kit.user_model' (kolom name, email, dan opsional status). Bind milik sendiri bila pengguna disimpan di
 * tempat lain atau butuh aturan tambahan.
 */
interface UserDirectory
{
    /**
     * Pengguna yang ditampilkan, sebelum pencarian dan paging.
     *
     * @return Builder<Model>
     */
    public function query(): Builder;

    public function find(int|string $id): ?Model;

    /**
     * Membuat akun (name, email, password, dan status bila didukung).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Model;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Model $user, array $attributes): Model;

    public function delete(Model $user): void;

    /**
     * Apakah akun punya status aktif/nonaktif yang boleh diubah layar ini.
     */
    public function supportsStatus(): bool;

    /** Nama tabel pengguna, untuk pemeriksaan unik. */
    public function table(): string;
}
