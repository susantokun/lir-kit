<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\SiteSettings;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengaturan > Situs: nama, tagline, email kontak, logo, dan favicon aplikasi. Butuh ability di config 'lir-kit.ability'
 * dan, dengan perusahaan, superadmin atau bekerja di perusahaan default (middleware `lir.platform:main`); milik
 * perusahaan diatur di halamannya. Gambarnya publik (ditampilkan halaman masuk), jadi disajikan tanpa ability.
 */
class SiteSettingsController extends Controller
{
    public function __construct(private SiteSettings $site, private LoginHooks $hooks) {}

    public function show(): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        return response()->json($this->payload());
    }

    /**
     * Dikirim sebagai multipart (POST) karena bisa membawa berkas.
     */
    public function update(Request $request): JsonResponse
    {
        Gate::authorize(config('lir-kit.ability'));

        $data = $request->validate(['name' => ['nullable', 'string', 'max:60']] + SiteSettings::rules());

        $before = $this->site->presentFor(null);
        $remove = array_keys(array_filter(['logo' => $request->boolean('remove_logo'), 'favicon' => $request->boolean('remove_favicon')]));

        $this->site->save(
            ['name' => $data['name'] ?? null, 'tagline' => $data['tagline'] ?? null, 'contact_email' => $data['contact_email'] ?? null],
            ['logo' => $request->file('logo'), 'favicon' => $request->file('favicon')],
            $remove,
        );

        $after = $this->site->presentFor(null);
        $this->hooks->audit('ubah_situs', $request->user(), $this->forAudit($before), $this->forAudit($after));

        return response()->json($this->payload());
    }

    /**
     * Gambar tersimpan ("logo" atau "favicon"). Publik, agar halaman masuk bisa menampilkannya.
     */
    public function asset(Request $request, string $kind): StreamedResponse
    {
        $company = null;

        if ($request->filled('company')) {
            $company = Tenant::query()->where('ulid', (string) $request->query('company'))->firstOrFail();
        }

        $path = $this->site->path($kind, $company);
        abort_if($path === null || ! $this->site->disk()->exists($path), 404);

        return $this->site->disk()->response($path, null, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return $this->site->presentFor(null) + ['default_name' => (string) config('app.name')];
    }

    /**
     * @param  array<string, mixed>  $site
     * @return array<string, mixed>
     */
    private function forAudit(array $site): array
    {
        return ['name' => $site['name'], 'tagline' => $site['tagline'], 'contact_email' => $site['contact_email'], 'logo' => $site['logo'] !== null, 'favicon' => $site['favicon'] !== null];
    }
}
