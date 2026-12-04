<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Lir\Kit\Services\SessionTracker;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Signs a browser out once its session was ended (the account signed in elsewhere, or its password was reset), and keeps the "last
 * active" time of the others fresh.
 */
class TrackSession
{
    public function __construct(private SessionTracker $tracker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard(config('lir-kit.guard'));
        $user = $guard->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        try {
            $row = $this->tracker->current($request->session());
        } catch (Throwable) {
            // Updated but not migrated yet: every page must keep working.
            return $next($request);
        }

        // Signed in before the kit started tracking (or without a login event): start now.
        if ($row === null || $row->user_id !== (string) $user->getAuthIdentifier()) {
            $this->tracker->start($user, $request->session());

            return $next($request);
        }

        if ($row->ended_at !== null && in_array($row->ended_reason, ['replaced', 'password'], true)) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $replaced = $row->ended_reason === 'replaced';

            if ($replaced) {
                $request->session()->flash('notice', 'replaced');
            }

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $replaced ? __('Sesi Anda berakhir karena akun ini masuk dari perangkat lain.') : __('Sesi Anda berakhir karena kata sandi akun ini diatur ulang.')], 401)
                : redirect()->route(config('lir-kit.login_route'));
        }

        rescue(fn () => $this->tracker->touch($row), null, false);

        return $next($request);
    }
}
