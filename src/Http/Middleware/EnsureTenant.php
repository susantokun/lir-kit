<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.tenant`: the page needs a current company.
 */
class EnsureTenant
{
    public function __construct(private Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Tenancy::enabled() && $this->tenancy->currentId($request->user()) === null, 403, __('Anda belum menjadi anggota perusahaan mana pun.'));

        return $next($request);
    }
}
