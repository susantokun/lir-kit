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
 * With separate companies each one has its own: its name until another is saved, its own logo, and the application's
 * favicon while it has none. The application's settings (the default company's) stay on the sign-in pages, where the
 * company is not known yet.
 */
class SiteSettings
{
    public const KINDS = ['logo', 'favicon'];

    private const KEY = 'site';

    /**
     * The company whose settings the pages show and the screen changes; null for the application's.
     */
    public function company(): ?Tenant
    {
        return app(Tenancy::class)->identityCompany();
    }

    /**
     * The name used while none is saved.
     */
    public function defaultName(): string
    {
        return $this->company()?->name ?? (string) config('app.name');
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
     * What the pages show: the name (falling back to the company's or the app's), and the URLs of the pictures.
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    public function present(): array
    {
        $company = $this->company();
        $stored = $this->stored($company);

        return [
            'name' => $stored['name'] ?? $company?->name ?? (string) config('app.name'),
            'tagline' => $stored['tagline'],
            'contact_email' => $stored['contact_email'],
            'logo' => $this->url('logo', $stored, $company),
            'favicon' => $this->url('favicon', $stored, $company) ?? ($company === null ? null : $this->url('favicon', $this->stored())),
        ];
    }

    /**
     * Saves the texts and applies the picture changes. A picture is replaced when a file is given and removed
     * when its flag is set; otherwise it stays.
     *
     * @param  array{name?: ?string, tagline?: ?string, contact_email?: ?string}  $texts
     * @param  array<string, UploadedFile|null>  $files
     * @param  list<string>  $remove
     */
    public function save(array $texts, array $files = [], array $remove = []): void
    {
        $company = $this->company();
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
            'name' => $this->text($texts['name'] ?? null),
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
