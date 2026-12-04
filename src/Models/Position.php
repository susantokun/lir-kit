<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A job title (jabatan) a person can be given on their profile.
 *
 * @property string $ulid
 * @property string|null $code
 * @property string $name
 * @property string|null $description
 * @property int|null $level
 * @property bool $is_active
 */
class Position extends Model
{
    use HasUlids;

    protected $fillable = ['code', 'name', 'description', 'level', 'is_active'];

    public function getTable(): string
    {
        return config('lir-kit.tables.positions', 'lir_positions');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function newUniqueId(): string
    {
        return strtolower((string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['level' => 'integer', 'is_active' => 'boolean'];
    }
}
