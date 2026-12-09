<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.company-manager`: halaman Perusahaan untuk pengelola perusahaan. Dengan `{slug}` di alamat,
 * perusahaan itu harus dikelolanya; tanpa itu, perusahaan mana pun cukup, atau hak membuat perusahaan.
 */
class EnsureCompanyManager
{
    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! Tenancy::enabled() || $user === null || $this->tenancy->isSuperadmin($user) || $this->tenancy->managesAll($user)) {
            return $next($request);
        }

        $slug = $request->route('slug');

        if (is_string($slug)) {
            // Termasuk perusahaan yang dimatikan: pemiliknya menyalakannya lagi dari sini.
            $company = Tenant::query()->where('slug', $slug)->first();
            $allowed = $company !== null
                && in_array($this->tenancy->levelOf($user->getAuthIdentifier(), $company), [Tenant::OWNER, Tenant::ADMIN], true);
        } else {
            $allowed = $this->tenancy->canCreate($user)
                || $this->tenancy->members()->where('user_id', (string) $user->getAuthIdentifier())->whereIn('level', [Tenant::OWNER, Tenant::ADMIN])->exists();
        }

        abort_unless($allowed, 403, __('Hanya Pemilik atau Admin perusahaan yang bisa membuka halaman ini.'));

        return $next($request);
    }
}
