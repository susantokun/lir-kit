<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.platform`: what every company shares (sign-in, SSO, site, design, license) is for the superadmin
 * once companies are separate, whatever abilities a company's own roles hand out.
 */
class EnsurePlatform
{
    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->tenancy->runsPlatform($request->user()), 403);
        $request->attributes->set('lir_platform', true);

        return $next($request);
    }
}
