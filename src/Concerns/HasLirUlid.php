<?php

namespace Lir\Kit\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * For the User model: fills the `ulid` column of a new account and uses it in route model binding, so URLs carry it
 * instead of the numeric id. The primary key stays the numeric id.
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
