<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Lir\Kit\Features;
use Lir\Kit\Models\Setting;
use Lir\Kit\Support\ThemeColor;
use Throwable;

/**
 * How the application looks (Pengaturan > Desain), for the whole installation. Each setting has a value set at
 * installation (config 'lir-kit.design') that the administrator may override. A setting nobody set is null, and the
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
     * What the administrator chose; null = follow the installation.
     *
     * @return array<string, ?string>
     */
    public function chosen(): array
    {
        $stored = [];

        if (Features::enabled(Features::DESIGN)) {
            try {
                $stored = (array) Cache::rememberForever('lir-kit:setting:'.self::KEY, fn () => Setting::query()->whereKey(self::KEY)->value('value') ?? []);
            } catch (Throwable) {
                // The settings table does not exist yet (fresh install); pages and emails must keep working.
            }
        }

        return $this->clean($stored);
    }

    /**
     * What was set at installation.
     *
     * @return array<string, ?string>
     */
    public function installed(): array
    {
        return $this->clean((array) config('lir-kit.design', []));
    }

    /**
     * What is in use. A null color also stands for "default": the application's own CSS decides.
     *
     * @return array<string, ?string>
     */
    public function effective(): array
    {
        $installed = $this->installed();
        $effective = [];

        foreach ($this->chosen() as $key => $value) {
            $effective[$key] = $value ?? $installed[$key];
        }

        if ($effective['color'] === ThemeColor::DEFAULT) {
            $effective['color'] = null;
        }

        return $effective;
    }

    /**
     * The color for the line on top of the kit's emails.
     */
    public function mailAccent(): string
    {
        return ThemeColor::hex($this->effective()['color']) ?? '#2563eb';
    }

    /**
     * Saves only the settings given; an empty value goes back to following the installation.
     *
     * @param  array<string, ?string>  $values
     */
    public function save(array $values): void
    {
        $stored = $this->chosen();

        foreach (array_intersect_key($values, $stored) as $key => $value) {
            $stored[$key] = self::normalize($key, $value);
        }

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $stored]);
        Cache::forget('lir-kit:setting:'.self::KEY);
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
