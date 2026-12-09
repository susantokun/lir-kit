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
 * Identitas situs: nama, satu baris di bawahnya, email kontak, logo, dan favicon. Gambar disimpan di disk config
 * 'lir-kit.disk' (bawaannya disk default aplikasi) dan disajikan lewat rute kit, jadi tetap jalan di disk privat.
 * Tanpa simpanan, namanya nama aplikasi dan tanpa gambar.
 *
 * Halaman menampilkan nama, logo, dan deskripsi aplikasi, perusahaan mana pun yang aktif; tab browser menampilkan
 * favicon perusahaan aktif, atau milik aplikasi bila tidak ada. Logo, deskripsi, dan kontak perusahaan yang disimpan
 * di halamannya adalah datanya sendiri, dibaca lewat presentFor().
 */
class SiteSettings
{
    public const KINDS = ['logo', 'favicon'];

    private const KEY = 'site';

    /**
     * Yang boleh dikirim form penyimpan pengaturan ini.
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
     * Yang tersimpan untuk aplikasi, atau untuk perusahaan (termasuk path gambar).
     *
     * @return array{name: ?string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string, version: ?string}
     */
    public function stored(?Tenant $company = null): array
    {
        $key = $this->key($company);
        $stored = Setting::read($key);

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
     * Yang ditampilkan halaman: identitas aplikasi, dengan favicon perusahaan aktif bila ada.
     *
     * @return array{name: string, tagline: ?string, contact_email: ?string, logo: ?string, favicon: ?string}
     */
    public function present(): array
    {
        $site = $this->presentFor(null);
        $company = app(Tenancy::class)->identityCompany();
        $favicon = $company === null ? null : $this->own($company)['favicon'];

        return $favicon === null ? $site : array_replace($site, ['favicon' => $favicon]);
    }

    /**
     * Perusahaan memakai namanya sendiri; tanpa favicon sendiri halamannya meminjam milik aplikasi.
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
     * Yang tersimpan untuk aplikasi atau perusahaan itu sendiri, seperti ditampilkan formnya (tanpa pinjaman).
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
     * Menyimpan teks dan menerapkan perubahan gambar. Gambar diganti bila berkas diberikan dan dihapus bila tandanya
     * diatur; selain itu tetap.
     *
     * @param  array{name?: ?string, tagline?: ?string, contact_email?: ?string}  $texts
     * @param  array<string, UploadedFile|null>  $files
     * @param  list<string>  $remove
     * @param  Tenant|null  $company  null menyimpan milik aplikasi; hanya aplikasi yang punya nama sendiri di sini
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
     * Path gambar tersimpan di disk, atau null.
     */
    public function path(string $kind, ?Tenant $company = null): ?string
    {
        return in_array($kind, self::KINDS, true) ? $this->stored($company)[$kind] : null;
    }

    /**
     * URL gambar yang tersimpan untuk aplikasi, atau perusahaan; null bila tidak ada.
     */
    public function pictureUrl(string $kind, ?Tenant $company = null): ?string
    {
        return Features::enabled(Features::SITE) ? $this->url($kind, $this->stored($company), $company) : null;
    }

    /**
     * Menghapus berkas perusahaan yang sedang dihapus.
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
