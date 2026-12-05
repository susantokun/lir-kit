<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Services\SiteSettings;
use Lir\Kit\Services\Tenancy;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pengaturan > Situs: name, tagline, contact email, logo and favicon. Needs the ability in config 'lir-kit.ability';
 * with separate companies the application's own settings also need the superadmin. The pictures themselves are public
 * (the sign-in pages show them), so they are served without it.
 */
class SiteSettingsController extends Controller
{
    public function __construct(private SiteSettings $site, private LoginHooks $hooks) {}

    public function show(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        return response()->json($this->payload());
    }

    /**
     * Sent as multipart (POST) because it may carry files.
     */
    public function update(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp', 'max:512'],
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ]);

        $before = $this->site->present();
        $remove = array_keys(array_filter(['logo' => $request->boolean('remove_logo'), 'favicon' => $request->boolean('remove_favicon')]));

        $this->site->save(
            ['name' => $data['name'] ?? null, 'tagline' => $data['tagline'] ?? null, 'contact_email' => $data['contact_email'] ?? null],
            ['logo' => $request->file('logo'), 'favicon' => $request->file('favicon')],
            $remove,
        );

        $after = $this->site->present();
        $this->hooks->audit('ubah_situs', $request->user(), $this->forAudit($before), $this->forAudit($after));

        return response()->json($this->payload());
    }

    /**
     * The saved picture ("logo" or "favicon"). Public, so the sign-in pages can show it.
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
        $company = $this->site->company();
        $present = $this->site->present();

        // The screen shows what is its own to replace or remove, not the application's favicon the pages borrow.
        if ($company !== null && $this->site->path('favicon', $company) === null) {
            $present['favicon'] = null;
        }

        return $present + ['default_name' => $this->site->defaultName(), 'company' => $company?->name];
    }

    /**
     * A company's admins change their own; the application's settings are not for them.
     */
    private function authorizeManage(Request $request): void
    {
        Gate::authorize(config('lir-kit.ability'));

        if ($this->site->company() === null) {
            abort_unless(app(Tenancy::class)->runsPlatform($request->user()), 403);
            // The audit log records no company for a change that concerns them all.
            $request->attributes->set('lir_platform', true);
        }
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
