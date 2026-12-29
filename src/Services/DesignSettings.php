<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Support\ThemeColor;
use Throwable;

/**
 * Tampilan aplikasi (Pengaturan > Desain). Tiap pengaturan punya nilai dari instalasi (config 'lir-kit.design') yang
 * bisa diganti admin; dengan perusahaan terpisah tiap perusahaan bisa menggantinya lagi, kecuali halaman masuk, saat
 * perusahaan belum diketahui. Pengaturan yang tidak diatur bernilai null, dan halaman memakai tampilannya sendiri.
 * Pengaturan baru cukup satu entri lagi di OPTIONS, agar simpanan lama tetap terbaca.
 */
class DesignSettings
{
    private const KEY = 'design';

    /**
     * Semua pengaturan selain warna, dengan nilai yang diterima. Sisi React (design.ts) mengenal nilai yang sama.
     *
     * @var array<string, list<string>>
     */
    public const OPTIONS = [
        'font' => ['system', 'inter', 'jakarta', 'poppins', 'nunito', 'manrope', 'outfit', 'space', 'bricolage', 'sora', 'lora', 'mono'],
        'font_size' => ['small', 'normal', 'large'],
        'radius' => ['none', 'small', 'medium', 'large'],
        'appearance' => ['light', 'dark', 'system'],
        'sidebar_style' => ['plain', 'tinted', 'dark', 'brand'],
        'sidebar_variant' => ['sidebar', 'floating', 'inset'],
        'content_width' => ['full', 'boxed'],
        'background' => ['plain', 'tinted', 'gradient', 'dots', 'grid', 'kawung', 'geometric', 'binary', 'code', 'window'],
        'card_style' => ['bordered', 'elevated', 'glass', 'titled'],
        'auth_layout' => ['split', 'split-right', 'centered'],
        'auth_background' => ['dots', 'grid', 'aurora', 'binary', 'code', 'abap', 'plain'],
    ];

    /**
     * Yang hanya ditentukan aplikasi: tampilan halaman masuk.
     *
     * @var list<string>
     */
    private const APP_ONLY = ['auth_layout', 'auth_background'];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return ['color', ...array_keys(self::OPTIONS)];
    }

    /**
     * Nilai dalam ejaan bakunya, atau null bila pengaturan ini tidak menerimanya.
     */
    public static function normalize(string $key, mixed $value): ?string
    {
        if ($key === 'color') {
            return ThemeColor::normalize($value);
        }

        return is_string($value) && in_array($value, self::OPTIONS[$key] ?? [], true) ? $value : null;
    }

    /**
     * Perusahaan yang desainnya ditampilkan halaman dan diubah layar; null untuk milik aplikasi.
     */
    public function company(): ?Tenant
    {
        return app(Tenancy::class)->identityCompany();
    }

    /**
     * Pilihan di layar, untuk aplikasi atau perusahaan aktif; null = ikuti installed().
     *
     * @return array<string, ?string>
     */
    public function chosen(): array
    {
        return $this->chosenFor($this->company());
    }

    /**
     * Yang berlaku bila tidak ada pilihan: nilai instalasi, dan untuk perusahaan pilihan aplikasi di atasnya.
     *
     * @return array<string, ?string>
     */
    public function installed(): array
    {
        return $this->baseFor($this->company());
    }

    /**
     * Yang sedang dipakai. Warna null juga berarti "default": CSS aplikasi yang menentukan.
     *
     * @return array<string, ?string>
     */
    public function effective(): array
    {
        return $this->effectiveFor($this->company());
    }

    /**
     * @return array<string, ?string>
     */
    private function effectiveFor(?Tenant $company): array
    {
        $base = $this->baseFor($company);
        $effective = [];

        foreach ($this->chosenFor($company) as $key => $value) {
            $effective[$key] = $value ?? $base[$key];
        }

        if ($effective['color'] === ThemeColor::DEFAULT) {
            $effective['color'] = null;
        }

        return $effective;
    }

    /**
     * @return array<string, ?string>
     */
    private function baseFor(?Tenant $company): array
    {
        $installed = $this->clean((array) config('lir-kit.design', []));

        if ($company !== null) {
            foreach ($this->chosenFor(null) as $key => $value) {
                $installed[$key] = $value ?? $installed[$key];
            }
        }

        return $installed;
    }

    /**
     * @return array<string, ?string>
     */
    private function chosenFor(?Tenant $company): array
    {
        $stored = [];
        $key = $this->key($company);

        if (Features::enabled(Features::DESIGN)) {
            try {
                $stored = Setting::read($key);
            } catch (Throwable) {
                // Tabel pengaturan belum ada (instalasi baru); halaman dan email harus tetap jalan.
            }
        }

        return $this->clean($company === null ? $stored : array_diff_key($stored, array_flip(self::APP_ONLY)));
    }

    private function key(?Tenant $company): string
    {
        return $company === null ? self::KEY : self::KEY.':'.$company->getKey();
    }

    /**
     * Warna garis di atas email kit.
     */
    public function mailAccent(?Tenant $company = null): string
    {
        return $this->accent($company) ?? '#2563eb';
    }

    /**
     * Warna utama perusahaan (tanpa argumen: perusahaan aktif) sebagai "#rrggbb"; null selama belum ada yang memilih.
     */
    public function accent(?Tenant $company = null): ?string
    {
        $company ??= $this->company();

        return ThemeColor::hex($this->effectiveFor($company?->isMain() ? null : $company)['color']);
    }

    /**
     * Hanya menyimpan pengaturan yang diberikan; nilai kosong kembali mengikuti instalasi.
     *
     * @param  array<string, ?string>  $values
     */
    public function save(array $values): void
    {
        $company = $this->company();
        $key = $this->key($company);
        $stored = $this->chosenFor($company);

        if ($company !== null) {
            $values = array_diff_key($values, array_flip(self::APP_ONLY));
        }

        foreach (array_intersect_key($values, $stored) as $name => $value) {
            $stored[$name] = self::normalize($name, $value);
        }

        Setting::query()->updateOrCreate(['key' => $key], ['value' => $stored]);
        Cache::forget('lir-kit:setting:'.$key);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, ?string>
     */
    private function clean(array $values): array
    {
        $clean = [];

        foreach (self::keys() as $key) {
            $clean[$key] = self::normalize($key, $values[$key] ?? null);
        }

        return $clean;
    }
}
