<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Features;
use Lir\Kit\Support\Licensing\LicenseState;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tanpa lisensi yang berlaku aplikasi hanya-baca: semua halaman tetap bisa dibuka, tapi tidak ada yang bisa ditulis.
 * Hanya aktif bila config 'lir-kit.license.enforce' menyala. Pasang di grup rute sendiri sebagai `lir.license-writable`;
 * rute Lisensi kit dan rute di config 'lir-kit.license.exempt_routes' tetap terbuka.
 */
class EnsureLicenseWritable
{
    public function __construct(private LicenseState $license) {}

    public function handle(Request $request, Closure $next): Response
    {
        $exempt = ['lir-kit.license.*', 'lir.otp.*', ...(array) config('lir-kit.license.exempt_routes', [])];

        if (! Features::enabled(Features::LICENSE) || $request->isMethodSafe() || ! $this->license->isReadOnly() || $request->routeIs(...$exempt)) {
            return $next($request);
        }

        $message = $this->license->message() ?? __('License tidak aktif. Aplikasi dalam mode baca saja.');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], 403);
        }

        return back()->withErrors(['license' => $message]);
    }
}
