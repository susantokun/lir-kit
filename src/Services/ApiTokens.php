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
 * Bearer tokens for outside applications. A token acts as the person who made it, inside the company it was made in,
 * with the abilities chosen for it and never more than that person holds at the moment of the call. It is looked up by
 * its hash and also kept encrypted, so its maker (or a superadmin) can read it again.
 */
class ApiTokens
{
    public const PREFIX = 'lir_';

    public function __construct(private Access $access) {}

    public static function enabled(): bool
    {
        return filter_var(config('lir-kit.api.enabled', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * The company that what is made on this request belongs to; "0" without companies.
     */
    public static function scope(): string
    {
        return Tenancy::enabled() ? (string) app(Tenancy::class)->currentId() : '0';
    }

    /**
     * What this person may put on a token: the permissions they hold that some API address asks for, except the one
     * that makes tokens. A tick that opens nothing is not offered.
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
     * The permissions the API asks for: those named on a route behind `lir.api:...`, the one of the kit's own users
     * address, and those in config 'lir-kit.api.abilities' (checked inside the application's code instead).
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
     * Gives the token a new value; the old one stops working at once.
     */
    public function regenerate(ApiToken $token): void
    {
        $token->fill($this->secret())->forceFill(['last_used_at' => null])->save();
    }

    /**
     * The token that was sent, unless it is unknown or has expired.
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
