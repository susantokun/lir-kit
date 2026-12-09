<?php

namespace Lir\Kit\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * Untuk model User: mengisi kolom `ulid` akun baru dan memakainya di route model binding, agar URL memuatnya alih-alih
 * id angka. Primary key tetap id angka.
 */
trait HasLirUlid
{
    use HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return [config('lir-kit.ulid.column', 'ulid')];
    }

    public function getRouteKeyName(): string
    {
        return config('lir-kit.ulid.column', 'ulid');
    }
}
