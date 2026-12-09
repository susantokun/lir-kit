<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.platform`: yang dipakai bersama semua perusahaan (pemeriksaan kesiapan, pemeriksaan log audit) khusus
 * superadmin begitu perusahaan dipisah, apa pun ability yang diberikan peran perusahaan.
 *
 * `lir.platform:main` juga mengizinkan yang bekerja di perusahaan default (masuk, SSO, aturan sesi, situs, lisensi):
 * perusahaan itu mewakili aplikasi, jadi instalasi dengan satu perusahaan menjalankannya di sana. `lir.platform:queue` hanya
 * berlaku bagi Antrean & Jadwal bila `queue_ability` diatur. Perubahannya
 * tercatat di log audit perusahaan itu; perubahan superadmin tidak masuk log perusahaan mana pun.
 */
class EnsurePlatform
{
    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        if ($this->tenancy->runsPlatform($request->user())) {
            $request->attributes->set('lir_platform', true);

            return $next($request);
        }

        // `lir.platform:queue` (Antrean & Jadwal) seperti `:main`, tetapi hanya selama hak sendirinya (queue_ability) diatur.
        $allowed = $scope === 'main' || ($scope === 'queue' && config('lir-kit.queue_ability') !== null);

        abort_unless($allowed && $this->tenancy->runsApplication($request->user()), 403);

        return $next($request);
    }
}
