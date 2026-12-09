<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Penggantian email sendiri: menunggu konfirmasi email baru (verified_at kosong), atau sudah diterapkan dan masih bisa
 * dibatalkan dari email lama sampai revert_until.
 *
 * @property int $id
 * @property string $user_id
 * @property string $email
 * @property string $old_email
 * @property string|null $verify_token
 * @property Carbon $expires_at
 * @property Carbon|null $verified_at
 * @property string|null $revert_token
 * @property Carbon|null $revert_until
 */
class EmailChange extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.email_changes', 'lir_email_changes');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'string',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'revert_until' => 'datetime',
        ];
    }

    /**
     * Menghapus yang tidak bisa dipakai lagi, agar alamat lama dan baru tidak tersimpan selamanya: permintaan yang
     * kedaluwarsa sebelum dikonfirmasi, dan penggantian yang masa pembatalannya sudah lewat.
     */
    public static function prune(): int
    {
        return self::query()
            ->where(fn ($query) => $query->whereNull('verified_at')->where('expires_at', '<', now()))
            ->orWhere(fn ($query) => $query->whereNotNull('verified_at')
                ->where(fn ($until) => $until->whereNull('revert_until')->orWhere('revert_until', '<', now())))
            ->delete();
    }

    /** Semua penggantian milik satu pengguna, saat akunnya dihapus. */
    public static function forgetUser(int|string $userId): void
    {
        self::query()->where('user_id', (string) $userId)->delete();
    }
}
