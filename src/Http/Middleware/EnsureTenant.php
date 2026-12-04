<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Lir\Kit\Features;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.tenant`: the page needs a current company. On routes with a `{company}` parameter (the company's
 * slug) that company must be one the person may open. A company whose subscription has ended can only be read.
 */
class EnsureTenant
{
    public function __construct(private Tenancy $tenancy, private Subscription $subscription) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Tenancy::enabled()) {
            return $next($request);
        }

        $slug = $request->route()?->parameter('company');

        if (is_string($slug)) {
            $company = $this->tenancy->of($request->user())->firstWhere('slug', $slug);
            abort_if($company === null, 403, __('Anda bukan anggota perusahaan ini.'));

            $this->tenancy->open($company);
            URL::defaults(['company' => $company->slug]);
            // Controllers keep their own parameters; the company is read from the Tenancy service.
            $request->route()->forgetParameter('company');
        }

        $company = $this->tenancy->current($request->user());
        abort_if($company === null, 403, __('Anda belum menjadi anggota perusahaan mana pun.'));

        // Mail the application sends from this company's pages goes through the company's own server, if it has one.
        if (Features::enabled(Features::MAIL)) {
            app(MailSettings::class)->applyFor($company);
        }

        if (! $request->isMethodSafe() && ! $this->subscription->isWritable($company)) {
            $message = __('Langganan perusahaan ini sudah berakhir: data hanya bisa dibaca.');

            abort_if($request->expectsJson() && ! $request->header('X-Inertia'), 403, $message);

            return back()->withErrors(['subscription' => $message]);
        }

        return $next($request);
    }
}
