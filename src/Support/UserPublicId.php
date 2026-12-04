<?php

namespace Lir\Kit\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Lir\Kit\Contracts\UserDirectory;

/**
 * The id of a user as the browser knows it: the `ulid` column when config 'lir-kit.ulid.enabled' is on and the column
 * exists, otherwise the primary key. The database keeps relating rows by the primary key.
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
        return $this->enabled ??= filter_var(config('lir-kit.ulid.enabled', false), FILTER_VALIDATE_BOOL)
            && Schema::connection($this->users->query()->getModel()->getConnectionName())->hasColumn($this->users->table(), $this->column());
    }

    public function generate(): string
    {
        return strtolower((string) Str::ulid());
    }

    /**
     * An account that has no ulid yet keeps being known by its primary key.
     */
    public function of(Model $user): string
    {
        return (string) (($this->enabled() ? $user->getAttribute($this->column()) : null) ?: $user->getKey());
    }

    /**
     * The primary key behind an id the browser sent; null when nobody has it. With ulids on, the primary key of an
     * account that has one is not accepted.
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

            // Only digits: MySQL would read "1abc" as 1.
            if (ctype_digit($id)) {
                $where->orWhere(fn ($without) => $without->whereNull($this->column())->where($key, $id));
            }
        })->first();

        return $user === null ? null : (string) $user->getKey();
    }
}
