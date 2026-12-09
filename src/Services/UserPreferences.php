<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Lir\Kit\Models\UserPreference;
use Throwable;

/**
 * Pilihan pribadi selain bahasa (lihat Locales): tema, sidebar terbuka atau tidak, animasi dikurangi, susunan kartu per
 * halaman, dan perusahaan terakhir. Tabel yang belum punya kolom ini tidak mengingat apa pun.
 */
class UserPreferences
{
    public const APPEARANCES = ['light', 'dark', 'system'];

    /** Lebar kartu di susunan halaman (lihat dashboard-grid.tsx). */
    public const LAYOUT_SIZES = ['xs', 'sm', 'md', 'lg', 'full'];

    /** Batas jumlah halaman bersusunan per orang, agar kolomnya tidak membengkak. */
    public const MAX_LAYOUTS = 30;

    /**
     * @return array{appearance: ?string, sidebar_open: ?bool, reduce_motion: ?bool, layouts: array<string, list<array{id: string, size?: string, hidden?: bool}>>, tenant_id: ?int}
     */
    public function of(Authenticatable $user): array
    {
        try {
            $row = UserPreference::query()->where('user_id', (string) $user->getAuthIdentifier())->first()?->getAttributes() ?? [];
        } catch (Throwable) {
            // Sudah diperbarui tapi belum migrasi: semua halaman harus tetap jalan.
            $row = [];
        }

        return [
            'appearance' => in_array($row['appearance'] ?? null, self::APPEARANCES, true) ? $row['appearance'] : null,
            'sidebar_open' => isset($row['sidebar_open']) ? (bool) $row['sidebar_open'] : null,
            'reduce_motion' => isset($row['reduce_motion']) ? (bool) $row['reduce_motion'] : null,
            'layouts' => $this->layoutsFrom($row['layouts'] ?? null),
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
        ];
    }

    /**
     * Menyimpan susunan kartu satu halaman; null mengembalikan halaman itu ke susunan bawaannya.
     *
     * @param  list<array{id: string, size?: string, hidden?: bool}>|null  $items
     */
    public function saveLayout(Authenticatable $user, string $key, ?array $items): void
    {
        $layouts = $this->of($user)['layouts'];
        unset($layouts[$key]);

        if ($items !== null) {
            // Yang terakhir diubah ditaruh di akhir: bila batas terlampaui, yang paling lama tidak disentuh yang dilepas.
            $layouts[$key] = $items;
            $layouts = array_slice($layouts, -self::MAX_LAYOUTS, null, true);
        }

        $this->save($user, ['layouts' => $layouts === [] ? null : json_encode($layouts, JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * Isi kolom layouts yang terbaca; isian rusak diabaikan.
     *
     * @return array<string, list<array{id: string, size?: string, hidden?: bool}>>
     */
    private function layoutsFrom(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return is_array($decoded) ? array_filter($decoded, fn (mixed $items, mixed $key): bool => is_string($key) && is_array($items), ARRAY_FILTER_USE_BOTH) : [];
    }

    /**
     * Menyimpan pilihan yang diberikan dan membiarkan yang lain.
     *
     * @param  array{appearance?: string, sidebar_open?: bool, reduce_motion?: bool, layouts?: ?string, tenant_id?: int}  $choices
     */
    public function save(Authenticatable $user, array $choices): void
    {
        if ($choices === []) {
            return;
        }

        try {
            UserPreference::query()->updateOrCreate(['user_id' => (string) $user->getAuthIdentifier()], $choices);
        } catch (Throwable $e) {
            // Pilihan yang gagal disimpan tidak boleh mengganggu yang sedang dikerjakan orangnya.
            report($e);
        }
    }
}
