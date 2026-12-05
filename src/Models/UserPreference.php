<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one person chose for themselves (language, theme, sidebar, company). Kept in the kit's own table so the application's users
 * table stays untouched.
 */
class UserPreference extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return config('lir-kit.tables.preferences', 'lir_user_preferences');
    }
}
