<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Support\ThemeColor;
use Throwable;

/**
 * How the application looks (Pengaturan > Desain). Each setting has a value set at installation (config
 * 'lir-kit.design') that the administrator may override; with separate companies each one may override those again,
 * except for the sign-in pages, where the company is not known yet. A setting nobody set is null, and the
 * pages then keep their own look. A new setting is one more entry in OPTIONS, so what was saved before stays readable.
 */
class DesignSettings
{
    private const KEY = 'design';

    /**
     * Every setting besides the color, with the values it accepts. The React side (design.ts) knows the same ones.
     *
     * @var array<string, list<string>>
     */
    public const OPTIONS = [
        'font' => ['system', 'inter', 'jakarta', 'poppins', 'nunito'],
        'font_size' => ['small', 'normal', 'large'],
        'radius' => ['none', 'small', 'medium', 'large'],
        'appearance' => ['light', 'dark', 'system'],
        'sidebar_style' => ['plain', 'tinted', 'dark', 'brand'],
        'sidebar_variant' => ['sidebar', 'floating', 'inset'],
        'content_width' => ['full', 'boxed'],
        'auth_layout' => ['split', 'split-right', 'centered'],
        'auth_background' => ['dots', 'grid', 'aurora', 'plain'],
    ];

    /**
     * What only the application decides: how the sign-in pages look.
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
     * The value in its standard spelling, or null when this setting does not accept it.
     */
    public static function normalize(string $key, mixed $value): ?string
    {
        if ($key === 'color') {
            return ThemeColor::normalize($value);
        }

        return is_string($value) && in_array($value, self::OPTIONS[$key] ?? [], true) ? $value : null;
    }

    /**
     * The company whose design the pages show and the screen changes; null for the application's.
     */
    public function company(): ?Tenant
    {
        return app(Tenancy::class)->identityCompany();
    }

    /**
     * What was chosen on the screen, for the application or for the company in use; null = follow installed().
     *
     * @return array<string, ?string>
     */
    public function chosen(): array
    {
        return $this->chosenFor($this->company());
    }

    /**
     * What applies where nothing was chosen: what was set at installation, and for a company the application's choices
     * over that.
     *
     * @return array<string, ?string>
     */
    public function installed(): array
    {
        return $this->baseFor($this->company());
    }

    /**
     * What is in use. A null color also stands for "default": the application's own CSS decides.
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
                $stored = (array) Cache::rememberForever('lir-kit:setting:'.$key, fn () => Setting::query()->whereKey($key)->value('value') ?? []);
            } catch (Throwable) {
                // The settings table does not exist yet (fresh install); pages and emails must keep working.
            }
        }

        return $this->clean($company === null ? $stored : array_diff_key($stored, array_flip(self::APP_ONLY)));
    }

    private function key(?Tenant $company): string
    {
        return $company === null ? self::KEY : self::KEY.':'.$company->getKey();
    }

    /**
     * The color for the line on top of the kit's emails.
     */
    public function mailAccent(?Tenant $company = null): string
    {
        return $this->accent($company) ?? '#2563eb';
    }

    /**
     * The main color of a company (without one: the company in use) as "#rrggbb"; null while nobody chose one.
     */
    public function accent(?Tenant $company = null): ?string
    {
        $company ??= $this->company();

        return ThemeColor::hex($this->effectiveFor($company?->isMain() ? null : $company)['color']);
    }

    /**
     * Saves only the settings given; an empty value goes back to following the installation.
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
