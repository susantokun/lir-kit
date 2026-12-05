<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.platform`: what every company shares (readiness checks, audit log check) is for the superadmin once
 * companies are separate, whatever abilities a company's own roles hand out.
 *
 * `lir.platform:main` also lets in whoever works in the default company (sign-in, SSO, session rules, site, license):
 * it stands for the application, so an installation with one company runs it there. Their change stays in that
 * company's audit log; the superadmin's belongs to no company's log.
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

        abort_unless($scope === 'main' && $this->tenancy->runsApplication($request->user()), 403);

        return $next($request);
    }
}
