<?php

namespace Workbench\App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Lir\Kit\Concerns\HasLirUlid;

class User extends Authenticatable
{
    use HasLirUlid, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function isActive(): bool
    {
        return $this->status !== 'inactive';
    }
}
