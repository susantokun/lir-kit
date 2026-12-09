<?php

namespace Lir\Kit\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor telepon di akun pengguna. Menyala bila tabel users punya kolomnya, kecuali config 'lir-kit.phone.enabled'
 * mematikannya (kit tidak pernah mengubah tabel itu sendiri; lihat tag publish lir-kit-phone).
 */
class UserPhone
{
    /** Angka, spasi, tanda hubung, dan kurung, boleh diawali "+". */
    private const PATTERN = '/^\+?[0-9 ()-]{6,30}$/';

    private ?bool $enabled = null;

    public function column(): string
    {
        return (string) config('lir-kit.phone.column', 'phone');
    }

    public function enabled(): bool
    {
        if (! filter_var(config('lir-kit.phone.enabled', true), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        $model = config('lir-kit.user_model');

        return $this->enabled ??= Schema::hasColumn((new $model)->getTable(), $this->column());
    }

    /**
     * @return list<string>
     */
    public function rules(): array
    {
        return ['sometimes', 'nullable', 'string', 'max:30', 'regex:'.self::PATTERN];
    }

    public function of(Model $user): ?string
    {
        return $this->enabled() ? $user->getAttribute($this->column()) : null;
    }
}
