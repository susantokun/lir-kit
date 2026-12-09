<?php

namespace Workbench\App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Lir\Kit\Concerns\HasLirUlid;

/** Seperti proyek baru: email wajib diverifikasi sebelum aplikasi dipakai. */
class User extends Authenticatable implements MustVerifyEmail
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
