<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Lir\Kit\LirKit;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => ['user' => $user ? [
                ...$user->only(['id', 'name', 'email', 'email_verified_at']),
                'avatar' => $user->avatar_path ? route('avatar.show', $user).'?v='.md5($user->avatar_path) : null,
            ] : null],
            'status' => fn () => $request->session()->get('status'),
            'menuOverrides' => fn () => $user ? LirKit::menuOverrides() : [],
            'menuPermissions' => fn () => LirKit::permissions($user),
            'features' => fn () => LirKit::features(),
            'site' => fn () => LirKit::site(),
            'license' => fn () => LirKit::license(),
            'lirLocale' => fn () => LirKit::locale(),
            'twoFactor' => fn () => [
                'enabled' => (bool) $user?->two_factor_confirmed_at,
                'pending' => $user?->two_factor_secret !== null && $user?->two_factor_confirmed_at === null,
            ],
        ];
    }
}
