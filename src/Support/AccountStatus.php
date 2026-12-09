<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Lir\Kit\Services\UserProfile;

/**
 * Apakah akun boleh masuk: kata method isActive() miliknya, dan dengan profil menyala, status dari layar Pengguna
 * (nonaktif, diblokir, atau ditangguhkan sampai tanggal yang belum lewat).
 */
final class AccountStatus
{
    public const ACTIVE = 'active';

    public const INACTIVE = 'inactive';

    public const SUSPENDED = 'suspended';

    public const BANNED = 'banned';

    /** @var list<string> */
    public const ALL = [self::ACTIVE, self::INACTIVE, self::SUSPENDED, self::BANNED];

    public static function allows(Authenticatable $user): bool
    {
        if (method_exists($user, 'isActive') && ! $user->isActive()) {
            return false;
        }

        if (! $user instanceof Model || ! app(UserProfile::class)->enabled()) {
            return true;
        }

        $attributes = $user->getAttributes();

        return ! self::blocks($attributes['status'] ?? null, $attributes['suspended_until'] ?? null);
    }

    /**
     * Alasan akun ditolak, untuk ditampilkan setelah kata sandinya terbukti benar; null bila akun boleh masuk.
     */
    public static function refusal(Authenticatable $user): ?string
    {
        if (self::allows($user)) {
            return null;
        }

        $attributes = $user instanceof Model ? $user->getAttributes() : [];
        $until = $attributes['suspended_until'] ?? null;

        return match ($attributes['status'] ?? null) {
            self::BANNED => __('Akun Anda diblokir. Hubungi administrator.'),
            self::SUSPENDED => $until !== null
                ? __('Akun Anda ditangguhkan sampai :tanggal. Hubungi administrator.', ['tanggal' => Carbon::parse($until)->translatedFormat('j F Y H:i')])
                : __('Akun Anda ditangguhkan. Hubungi administrator.'),
            default => __('Akun Anda dinonaktifkan. Hubungi administrator.'),
        };
    }

    /**
     * Penangguhan tanpa tanggal akhir berlaku sampai ada yang mencabutnya.
     */
    public static function blocks(?string $status, mixed $suspendedUntil = null): bool
    {
        return match ($status) {
            self::INACTIVE, self::BANNED => true,
            self::SUSPENDED => $suspendedUntil === null || Carbon::parse($suspendedUntil)->isFuture(),
            default => false,
        };
    }
}
