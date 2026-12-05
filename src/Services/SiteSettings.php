<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;

/**
 * How the site presents itself: its name, a short line under it, a contact email, the logo and the favicon.
 * Pictures live on the disk in config 'lir-kit.disk' (default: the app's default disk) and are served through the
 * kit's own route, so they work on a private disk too. Without anything saved the name is the app's name and there are
 * no pictures.
 *
 * With separate companies each one shows its own name (the company's), the logo, line and contact saved on its page,
 * and the application's favicon while it has none. The application's settings (Pengaturan > Situs, also the default
 * company's) stay on the sign-in pages, where the company is not known yet.
 */
class SiteSettings
{
    public const KINDS = ['logo', 'favicon'];

    private const KEY = 'site';

    /**
     * The company whose identity the pages show; null for the application's.
     */
    public function company(): ?Tenant
    {
        return app(Tenancy::class)->identityCompany();
    }

    /**
     * What a form that saves these settings may send.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'tagline' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,webp', 'max:512'],
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ];
    }

    /**
     * What is saved for the application, or for a company (paths of the pictures included).
     *
     * @return array{name: ?string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string, version: ?string}
     */
    public function stored(?Tenant $company = null): array
    {
        $key = $this->key($company);
        $stored = (array) Cache::rememberForever('lir-kit:setting:'.$key, fn () => Setting::query()->whereKey($key)->value('value') ?? []);

        return [
            'name' => $this->text($stored['name'] ?? null),
            'tagline' => $this->text($stored['tagline'] ?? null),
            'contact_email' => $this->text($stored['contact_email'] ?? null),
            'logo' => $this->text($stored['logo'] ?? null),
            'favicon' => $this->text($stored['favicon'] ?? null),
            'version' => $this->text($stored['version'] ?? null),
        ];
    }

    /**
     * What the pages show: the identity of the company in use, or the application's.
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    public function present(): array
    {
        return $this->presentFor($this->company());
    }

    /**
     * A company goes by its own name; without a favicon of its own its pages borrow the application's.
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    public function presentFor(?Tenant $company): array
    {
        $own = $this->own($company);

        return [
            'name' => $company?->name ?? $this->stored()['name'] ?? (string) config('app.name'),
        ] + array_replace($own, ['favicon' => $own['favicon'] ?? ($company === null ? null : $this->own(null)['favicon'])]);
    }

    /**
     * What was saved for the application or a company itself, as its form shows it (nothing borrowed).
     *
     * @return array{tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    public function own(?Tenant $company): array
    {
        $stored = $this->stored($company);

        return [
            'tagline' => $stored['tagline'],
            'contact_email' => $stored['contact_email'],
            'logo' => $this->url('logo', $stored, $company),
            'favicon' => $this->url('favicon', $stored, $company),
        ];
    }

    /**
     * Saves the texts and applies the picture changes. A picture is replaced when a file is given and removed
     * when its flag is set; otherwise it stays.
     *
     * @param  array{name?: ?string, tagline?: ?string, contact_email?: ?string}  $texts
     * @param  array<string, UploadedFile|null>  $files
     * @param  list<string>  $remove
     * @param  Tenant|null  $company  null saves the application's; only the application has a name of its own here
     */
    public function save(array $texts, array $files = [], array $remove = [], ?Tenant $company = null): void
    {
        $key = $this->key($company);
        $stored = $this->stored($company);

        foreach (self::KINDS as $kind) {
            $file = $files[$kind] ?? null;

            if ($file instanceof UploadedFile) {
                $this->forget($stored[$kind]);
                $stored[$kind] = $file->store('site', ['disk' => $this->diskName()]);
            } elseif (in_array($kind, $remove, true)) {
                $this->forget($stored[$kind]);
                $stored[$kind] = null;
            }
        }

        Setting::query()->updateOrCreate(['key' => $key], ['value' => [
            'name' => $company === null ? $this->text($texts['name'] ?? null) : null,
            'tagline' => $this->text($texts['tagline'] ?? null),
            'contact_email' => $this->text($texts['contact_email'] ?? null),
            'logo' => $stored['logo'],
            'favicon' => $stored['favicon'],
            'version' => (string) now()->timestamp,
        ]]);
        Cache::forget('lir-kit:setting:'.$key);
    }

    /**
     * The saved picture's path on the disk, or null.
     */
    public function path(string $kind, ?Tenant $company = null): ?string
    {
        return in_array($kind, self::KINDS, true) ? $this->stored($company)[$kind] : null;
    }

    /**
     * The URL of a picture saved for the application, or for a company; null when there is none.
     */
    public function pictureUrl(string $kind, ?Tenant $company = null): ?string
    {
        return Features::enabled(Features::SITE) ? $this->url($kind, $this->stored($company), $company) : null;
    }

    /**
     * Deletes the files of a company that is being removed.
     */
    public function forgetPictures(Tenant $company): void
    {
        foreach (self::KINDS as $kind) {
            $this->forget($this->path($kind, $company));
        }
    }

    private function key(?Tenant $company): string
    {
        return $company === null ? self::KEY : self::KEY.':'.$company->getKey();
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    private function diskName(): string
    {
        return (string) (config('lir-kit.disk') ?? config('filesystems.default'));
    }

    /**
     * @param  array<string, ?string>  $stored
     */
    private function url(string $kind, array $stored, ?Tenant $company = null): ?string
    {
        return $stored[$kind] === null
            ? null
            : '/'.trim((string) config('lir-kit.routes.api_prefix'), '/').'/site/'.$kind.'?v='.($stored['version'] ?? '0')
                .($company === null ? '' : '&company='.$company->ulid);
    }

    private function forget(?string $path): void
    {
        if ($path !== null) {
            $this->disk()->delete($path);
        }
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
