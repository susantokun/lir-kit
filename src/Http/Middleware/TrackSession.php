<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Lir\Kit\Services\SessionTracker;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mengeluarkan browser setelah sesinya diakhiri (akun masuk di tempat lain, atau kata sandinya direset), dan menjaga
 * waktu "terakhir aktif" sesi lain tetap baru.
 */
class TrackSession
{
    /** Alasan sesi berakhir, disimpan sampai halaman masuk menampilkannya. */
    public const NOTICE_COOKIE = 'lir_session_notice';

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
            // Sudah diperbarui tapi belum migrasi: semua halaman harus tetap jalan.
            return $next($request);
        }

        // Masuk sebelum kit mulai mencatat (atau tanpa event login): mulai sekarang.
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
                // Flash habis oleh permintaan latar (notifikasi, status) sebelum halaman masuk terbuka; cookie tidak.
                Cookie::queue(self::NOTICE_COOKIE, 'replaced', 60 * 24);
            }

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $replaced ? __('Sesi Anda berakhir karena akun ini masuk dari perangkat lain.') : __('Sesi Anda berakhir karena kata sandi akun ini diatur ulang.')], 401)
                : redirect()->route(config('lir-kit.login_route'));
        }

        rescue(fn () => $this->tracker->touch($row), null, false);

        return $next($request);
    }
}
