<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Lir\Kit\Support\SealedSetting;

/**
 * Installation-wide settings (sign-in method, sender email, email wording) kept as one value per key, encrypted in
 * the table and in the cache.
 */
class Setting extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.settings');
    }

    protected function casts(): array
    {
        return ['value' => SealedSetting::class];
    }

    /**
     * The value of one setting, empty when there is none. The cache holds what the table holds, so nothing readable is
     * left there either; it is forgotten under 'lir-kit:setting:{key}' after a change.
     *
     * @return array<mixed>
     */
    public static function read(string $key): array
    {
        $stored = Cache::rememberForever('lir-kit:setting:'.$key, fn () => self::query()->whereKey($key)->toBase()->value('value') ?? '');

        // An array is what the cache held before settings were encrypted.
        return is_array($stored) ? $stored : SealedSetting::open((string) $stored);
    }
}
