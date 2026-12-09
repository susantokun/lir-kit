<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Isi panel bermerek halaman masuk (Pengaturan > Desain): judul, baris di bawahnya, beberapa poin dengan ikon, dan
 * baris penutup. Berlaku untuk seluruh aplikasi, seperti halaman masuk lainnya. Yang dikosongkan memakai teks bawaan
 * halaman (config/brand.ts di starter), jadi tidak ada yang berubah sampai ada yang disimpan.
 */
class AuthPageSettings
{
    public const MAX_POINTS = 5;

    private const KEY = 'auth_page';

    /**
     * Yang boleh dikirim layar.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'headline' => ['nullable', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'footer' => ['nullable', 'string', 'max:160'],
            'points' => ['nullable', 'array', 'max:'.self::MAX_POINTS],
            'points.*.text' => ['required', 'string', 'max:80'],
            'points.*.icon' => ['nullable', 'string', Rule::in(config('lir-kit.menu_icons'))],
        ];
    }

    /**
     * Teks tersimpan; null (atau tanpa poin) bila halaman memakai teksnya sendiri.
     *
     * @return array{headline: ?string, tagline: ?string, points: list<array{icon: ?string, text: string}>, footer: ?string}
     */
    public function all(): array
    {
        try {
            $stored = Setting::read(self::KEY);
        } catch (Throwable) {
            // Tabel pengaturan belum ada (instalasi baru).
            $stored = [];
        }

        return [
            'headline' => $this->text($stored['headline'] ?? null),
            'tagline' => $this->text($stored['tagline'] ?? null),
            'points' => $this->points($stored['points'] ?? []),
            'footer' => $this->text($stored['footer'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'headline' => $this->text($values['headline'] ?? null),
            'tagline' => $this->text($values['tagline'] ?? null),
            'points' => $this->points($values['points'] ?? []),
            'footer' => $this->text($values['footer'] ?? null),
        ]]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    /**
     * Poin tanpa teks dibuang; ikon yang tidak dikenal kit diganti ikon bawaan halaman.
     *
     * @return list<array{icon: ?string, text: string}>
     */
    private function points(mixed $points): array
    {
        $icons = (array) config('lir-kit.menu_icons', []);
        $clean = [];

        foreach (is_array($points) ? $points : [] as $point) {
            $text = $this->text(is_array($point) ? ($point['text'] ?? null) : null);

            if ($text !== null) {
                $icon = $point['icon'] ?? null;
                $clean[] = ['icon' => is_string($icon) && in_array($icon, $icons, true) ? $icon : null, 'text' => $text];
            }
        }

        return array_slice($clean, 0, self::MAX_POINTS);
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
