<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.company-writable`, for the kit routes that change what belongs to one company: once its
 * subscription has ended nothing can be written there. The superadmin is let through, to put things right.
 */
class EnsureCompanyWritable
{
    public function __construct(private Tenancy $tenancy, private Subscription $subscription) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Tenancy::isolates() && ! $request->isMethodSafe() && ! $this->tenancy->isSuperadmin($request->user())) {
            abort_unless(
                $this->subscription->isWritable($this->tenancy->current($request->user())),
                403,
                __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.'),
            );
        }

        return $next($request);
    }
}
