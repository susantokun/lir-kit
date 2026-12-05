<?php

namespace Lir\Kit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A company (tenant). Its members are in the tenant_user table with their level. The slug is its address: renaming the
 * company keeps it, only an owner changes it.
 *
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property string|null $package
 * @property int|null $max_users
 * @property Carbon|null $subscription_expires_at
 */
class Tenant extends Model
{
    use HasUlids;

    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const MEMBER = 'member';

    public const LEVELS = [self::OWNER, self::ADMIN, self::MEMBER];

    /** The default company. It cannot be removed. */
    public const MAIN = 'main';

    /** Addresses a company may not take. */
    private const RESERVED = ['lir-kit', 'login', 'logout', 'register', 'password', 'settings', 'api', 'storage', 'build', 'up', 'dashboard', 'two-factor', 'email', 'user', 'profile', 'avatar', 'invitations'];

    protected $fillable = ['name', 'slug', 'is_active', 'package', 'max_users', 'subscription_expires_at'];

    protected $attributes = ['is_active' => true];

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant) {
            $tenant->slug ??= static::freeSlug((string) $tenant->name);
        });
    }

    /** Lowercase letters and digits, words joined by single hyphens. */
    public const SLUG_PATTERN = '/\A[a-z0-9]+(-[a-z0-9]+)*\z/';

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    public static function freeSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 100, '') ?: 'perusahaan';
        $slug = $base;

        for ($i = 2; static::isReserved($slug) || static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function isMain(): bool
    {
        return $this->slug === self::MAIN;
    }

    public function getTable(): string
    {
        return config('lir-kit.tables.tenants', 'lir_tenants');
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'max_users' => 'integer', 'subscription_expires_at' => 'datetime'];
    }
}
