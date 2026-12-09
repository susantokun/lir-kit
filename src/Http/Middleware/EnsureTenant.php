<?php

namespace Lir\Kit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Lir\Kit\Features;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\MailSettings;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `lir.tenant`: halaman butuh perusahaan aktif. Di rute dengan parameter `{company}` (slug perusahaan),
 * perusahaan itu harus boleh dibuka orangnya. Perusahaan yang dimatikan mengirim yang boleh menyalakannya ke halaman
 * yang sama di perusahaan aktif. Perusahaan yang langganannya habis hanya bisa dibaca.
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

            if ($company === null) {
                return $this->refuse($request, $slug);
            }

            $this->tenancy->open($company);
            URL::defaults(['company' => $company->slug]);
            // Controller tetap dengan parameternya sendiri; perusahaan dibaca dari service Tenancy.
            $request->route()->forgetParameter('company');
        }

        $company = $this->tenancy->current($request->user());
        abort_if($company === null, 403, __('Anda belum menjadi anggota perusahaan mana pun.'));

        // Email yang dikirim aplikasi dari halaman perusahaan ini lewat server milik perusahaan, bila ada.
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

    /**
     * Untuk alamat yang perusahaannya tidak boleh dipakai orang ini. Hanya anggotanya yang tahu bahwa perusahaan itu dimatikan.
     */
    private function refuse(Request $request, string $slug): Response
    {
        $user = $request->user();
        $company = Tenant::query()->where('slug', $slug)->where('is_active', false)->first();
        $superadmin = $company !== null && $this->tenancy->isSuperadmin($user);
        $level = $company === null ? null : $this->tenancy->levelOf($user->getAuthIdentifier(), $company);

        abort_if(! $superadmin && $level === null, 403, __('Anda bukan anggota perusahaan ini.'));

        $current = $this->tenancy->current($user);

        // Halamannya, tempat menyalakan lagi, dibuka dari perusahaan lain.
        if (($superadmin || $level === Tenant::OWNER) && $current !== null && $request->isMethodSafe()) {
            $path = preg_replace('#^'.preg_quote($slug, '#').'(?=/|$)#', $current->slug, $request->path());
            $query = $request->getQueryString();

            return redirect('/'.$path.($query === null ? '' : '?'.$query));
        }

        abort(403, __('Perusahaan ini sedang dinonaktifkan.'));
    }
}
