<?php

namespace Lir\Kit\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Whether an account may sign in: what its own isActive() method says, and, with profiles on, the statuses the
 * Pengguna screen sets (inactive, banned, or suspended until a date that has not passed).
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

        if (! $user instanceof Model || ! filter_var(config('lir-kit.profile.enabled', false), FILTER_VALIDATE_BOOL)) {
            return true;
        }

        $attributes = $user->getAttributes();

        return ! self::blocks($attributes['status'] ?? null, $attributes['suspended_until'] ?? null);
    }

    /**
     * A suspension without an end date lasts until someone lifts it.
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
