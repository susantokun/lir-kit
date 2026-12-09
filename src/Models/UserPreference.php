<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pilihan pribadi seseorang (bahasa, tema, sidebar, perusahaan). Disimpan di tabel kit agar tabel users aplikasi tidak disentuh.
 */
class UserPreference extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.preferences', 'lir_user_preferences');
    }

    protected function casts(): array
    {
        return ['user_id' => 'string'];
    }
}
