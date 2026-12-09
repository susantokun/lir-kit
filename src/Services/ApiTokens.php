<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Lir\Kit\Features;
use Lir\Kit\Http\Middleware\AuthenticateApiToken;
use Lir\Kit\LirKit;
use Lir\Kit\Models\ApiToken;

/**
 * Token bearer untuk aplikasi luar. Token bertindak sebagai pembuatnya, di perusahaan tempat dibuat, dengan ability
 * yang dipilih dan tidak pernah melebihi hak orang itu saat panggilan terjadi. Dicari lewat hash dan juga disimpan
 * terenkripsi, agar pembuatnya (atau superadmin) bisa melihatnya lagi.
 */
class ApiTokens
{
    public const PREFIX = 'lir_';

    public function __construct(private Access $access) {}

    /**
     * Menyala bersama bagian integrasi (features.integrations); siapa yang boleh memakainya diatur lewat hak di tiap perusahaan.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::INTEGRATIONS);
    }

    /**
     * Perusahaan pemilik yang dibuat di permintaan ini; "0" tanpa perusahaan.
     */
    public static function scope(): string
    {
        return Tenancy::enabled() ? (string) app(Tenancy::class)->currentId() : '0';
    }

    /**
     * Yang boleh dipasang orang ini di token: hak yang dipegangnya dan diminta alamat API, kecuali hak membuat token.
     * Centang yang tidak membuka apa pun tidak ditawarkan.
     *
     * @return list<array{key: string, label: string}>
     */
    public function grantable(Authenticatable $user): array
    {
        $held = array_intersect(LirKit::permissions($user), $this->usedByApi());

        return collect($this->access->groups())
            ->flatMap(fn (array $group) => $group['permissions'])
            ->filter(fn (array $permission) => in_array($permission['key'], $held, true) && $permission['key'] !== Access::apiAbility())
            ->unique('key')
            ->values()
            ->all();
    }

    /**
     * Hak yang diminta API: yang disebut di rute di balik `lir.api:...`, milik alamat pengguna kit, dan yang ada di
     * config 'lir-kit.api.abilities' (diperiksa di kode aplikasi).
     *
     * @return list<string>
     */
    public function usedByApi(): array
    {
        $onRoutes = collect(Route::getRoutes()->getRoutes())
            ->flatMap(fn (RoutingRoute $route) => (array) $route->middleware())
            ->filter(fn (mixed $middleware) => is_string($middleware)
                && (str_starts_with($middleware, 'lir.api:') || str_starts_with($middleware, AuthenticateApiToken::class.':')))
            ->flatMap(fn (string $middleware) => explode(',', Str::after($middleware, ':')));

        return $onRoutes
            ->merge(Features::enabled(Features::ACCESS) ? [Access::usersAbility()] : [])
            ->merge((array) config('lir-kit.api.abilities', []))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $abilities
     */
    public function create(Authenticatable $user, string $name, array $abilities, ?Carbon $expiresAt = null): ApiToken
    {
        return ApiToken::query()->create([
            'tenant_id' => self::scope(),
            'user_id' => (string) $user->getAuthIdentifier(),
            'name' => $name,
            'abilities' => array_values($abilities),
            'expires_at' => $expiresAt,
        ] + $this->secret());
    }

    /**
     * Memberi token nilai baru; yang lama langsung tidak berlaku.
     */
    public function regenerate(ApiToken $token): void
    {
        $token->fill($this->secret())->forceFill(['last_used_at' => null])->save();
    }

    /**
     * Token yang dikirim, kecuali tidak dikenal atau sudah kedaluwarsa.
     */
    public function find(?string $plain): ?ApiToken
    {
        if ($plain === null || ! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        $token = ApiToken::query()->where('token_hash', self::hash($plain))->first();

        return $token !== null && ($token->expires_at === null || $token->expires_at->isFuture()) ? $token : null;
    }

    /**
     * @return array{token: string, token_hash: string, prefix: string}
     */
    private function secret(): array
    {
        $plain = self::PREFIX.Str::random(48);

        return ['token' => $plain, 'token_hash' => self::hash($plain), 'prefix' => substr($plain, 0, 10)];
    }

    private static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
