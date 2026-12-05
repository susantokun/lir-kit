<?php

namespace Lir\Kit\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * A phone number on the user's account. On when the users table has the column, unless config 'lir-kit.phone.enabled'
 * turns it off (the kit never changes that table by itself; see the lir-kit-phone publish tag).
 */
class UserPhone
{
    /** Digits, spaces, dashes and brackets, optionally starting with "+". */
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
