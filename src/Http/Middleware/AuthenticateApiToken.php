<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Lir\Kit\Contracts\UserDirectory;
use Lir\Kit\Models\ApiToken;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Lir\Kit\Support\AccountStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.api` (or `lir.api:sales.view`): the request carries a token of the kit as "Authorization: Bearer".
 * The person who made the token is signed in for this request alone, inside the token's company. Every ability named
 * must be on the token and still be allowed to that person. Use it on routes without session or CSRF middleware.
 */
class AuthenticateApiToken
{
    private const REFUSED_PER_MINUTE = 30;

    public function __construct(
        private ApiTokens $tokens,
        private UserDirectory $users,
        private Tenancy $tenancy,
        private Subscription $subscription,
    ) {}

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        abort_unless(ApiTokens::enabled(), 404);

        // Guessing is slowed per address; calls with a good token are counted per token.
        $guesses = 'lir-api-refused:'.$request->ip();

        if (RateLimiter::tooManyAttempts($guesses, self::REFUSED_PER_MINUTE)) {
            return $this->tooMany($guesses);
        }

        $token = $this->tokens->find($request->bearerToken());
        $user = $token === null ? null : $this->users->find($token->user_id);

        if (! $user instanceof Authenticatable || ! AccountStatus::allows($user) || ! $this->mayStillWorkThere($token, $user)) {
            RateLimiter::hit($guesses);

            return response()->json(['message' => __('Token tidak berlaku.')], 401);
        }

        $calls = 'lir-api:'.$token->getKey();

        if (RateLimiter::tooManyAttempts($calls, max(1, (int) config('lir-kit.api.rate_limit', 60)))) {
            return $this->tooMany($calls);
        }

        RateLimiter::hit($calls);

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::guard()->setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('lir_api_token', $token);

        $run = function () use ($request, $next, $token, $user, $abilities): Response {
            foreach ($abilities as $ability) {
                if (! in_array($ability, $token->abilities, true) || ! Gate::forUser($user)->allows($ability)) {
                    return response()->json(['message' => __('Token ini tidak punya hak :ability.', ['ability' => $ability])], 403);
                }
            }

            if (! $request->isMethodSafe() && Tenancy::enabled() && ! $this->subscription->isWritable($this->tenancy->current($user))) {
                return response()->json(['message' => __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.')], 403);
            }

            return $next($request);
        };

        if (! Tenancy::enabled()) {
            return $run();
        }

        $this->tenancy->forgetScope();

        try {
            return $this->tenancy->actingAs((int) $token->tenant_id, $run);
        } finally {
            $this->tenancy->forgetScope();
        }
    }

    /**
     * With companies, the token dies with its maker's place in the company, or with the company being switched off.
     */
    private function mayStillWorkThere(ApiToken $token, Authenticatable $user): bool
    {
        if (! Tenancy::enabled()) {
            return $token->tenant_id === '0';
        }

        $company = Tenant::query()->whereKey((int) $token->tenant_id)->where('is_active', true)->first();

        return $company !== null
            && ($this->tenancy->levelOf($user->getAuthIdentifier(), $company) !== null || $this->tenancy->isSuperadmin($user));
    }

    private function tooMany(string $key): Response
    {
        return response()->json(['message' => __('Terlalu banyak permintaan. Coba lagi sebentar.')], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
    }
}
