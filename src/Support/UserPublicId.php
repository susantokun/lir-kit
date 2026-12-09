<?php

namespace Lir\Kit\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Contracts\UserDirectory;

/**
 * Id pengguna seperti dikenal browser: kolom `ulid` bila config 'lir-kit.ulid.enabled' menyala dan kolomnya ada,
 * selain itu primary key. Database tetap menghubungkan baris lewat primary key.
 */
class UserPublicId
{
    private ?bool $enabled = null;

    public function __construct(private UserDirectory $users) {}

    public function column(): string
    {
        return (string) config('lir-kit.ulid.column', 'ulid');
    }

    public function enabled(): bool
    {
        return $this->enabled ??= filter_var(config('lir-kit.ulid.enabled', true), FILTER_VALIDATE_BOOL)
            && Schema::connection($this->users->query()->getModel()->getConnectionName())->hasColumn($this->users->table(), $this->column());
    }

    public function generate(): string
    {
        return strtolower((string) Str::ulid());
    }

    /**
     * Akun yang belum punya ulid tetap dikenal lewat primary key.
     */
    public function of(Model $user): string
    {
        return (string) (($this->enabled() ? $user->getAttribute($this->column()) : null) ?: $user->getKey());
    }

    /**
     * Primary key di balik id yang dikirim browser; null bila tidak ada yang memilikinya. Dengan ulid menyala, primary
     * key akun yang punya ulid tidak diterima.
     */
    public function keyFor(string $id): ?string
    {
        if (! $this->enabled()) {
            return $id;
        }

        $query = $this->users->query();
        $key = $query->getModel()->getKeyName();
        $user = $query->where(function ($where) use ($id, $key) {
            $where->where($this->column(), $id);

            // Hanya angka: MySQL membaca "1abc" sebagai 1.
            if (ctype_digit($id)) {
                $where->orWhere(fn ($without) => $without->whereNull($this->column())->where($key, $id));
            }
        })->first();

        return $user === null ? null : (string) $user->getKey();
    }
}
