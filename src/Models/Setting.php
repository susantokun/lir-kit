<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Lir\Kit\Support\SealedSetting;

/**
 * Pengaturan seluruh instalasi (metode masuk, email pengirim, teks email), satu nilai per key, terenkripsi di tabel
 * dan di cache.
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
     * Nilai satu pengaturan, kosong bila tidak ada. Cache menyimpan sama dengan tabel, jadi tidak ada yang terbaca di
     * sana; dilupakan lewat 'lir-kit:setting:{key}' setelah diubah.
     *
     * @return array<mixed>
     */
    public static function read(string $key): array
    {
        $stored = Cache::rememberForever('lir-kit:setting:'.$key, fn () => self::query()->whereKey($key)->toBase()->value('value') ?? '');

        // Array adalah isi cache sebelum pengaturan dienkripsi.
        return is_array($stored) ? $stored : SealedSetting::open((string) $stored);
    }
}
