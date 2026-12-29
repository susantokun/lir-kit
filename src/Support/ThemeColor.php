<?php

namespace Lir\Kit\Support;

/**
 * Warna utama aplikasi: nama preset, "#rrggbb" apa pun, atau "default" untuk memakai CSS aplikasi sendiri.
 * Formatnya ketat karena nilainya masuk ke CSS. Sisi React (theme-color.ts) punya preset yang sama dengan gradasi mode gelapnya.
 */
final class ThemeColor
{
    public const DEFAULT = 'default';

    /**
     * Nama preset => warnanya di mode terang (juga dipakai di email).
     *
     * @var array<string, string>
     */
    public const PRESETS = [
        'blue' => '#1d4ed8',
        'green' => '#15803d',
        'teal' => '#0f766e',
        'violet' => '#6d28d9',
        'rose' => '#be123c',
        'red' => '#b91c1c',
        'orange' => '#c2410c',
        'slate' => '#334155',
        'lime' => '#3f6212',
        'health' => '#0e7490',
        'finance' => '#065f46',
        'education' => '#1e40af',
        'construction' => '#1c1917',
        'culinary' => '#b42318',
        'logistics' => '#c2410c',
        'creative' => '#a21caf',
        'batik' => '#7c3a12',
        'ocean' => '#0c4a6e',
        'sunset' => '#be185d',
        'gold' => '#8a5a00',
        'royal' => '#1e2b58',
        'galaxy' => '#4f46e5',
        'hacker' => '#14532d',
        'programmer' => '#005fb8',
        'sap' => '#3759a7',
    ];

    /**
     * Nama preset seperti di Pengaturan > Desain (theme-color.ts), untuk pertanyaan installer.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'blue' => 'Biru',
        'green' => 'Hijau',
        'teal' => 'Toska',
        'violet' => 'Ungu',
        'rose' => 'Merah muda',
        'red' => 'Merah',
        'orange' => 'Jingga',
        'slate' => 'Batu',
        'lime' => 'Limau',
        'health' => 'Kesehatan',
        'finance' => 'Keuangan',
        'education' => 'Pendidikan',
        'construction' => 'Konstruksi',
        'culinary' => 'Kuliner',
        'logistics' => 'Logistik',
        'creative' => 'Kreatif',
        'batik' => 'Batik',
        'ocean' => 'Samudra',
        'sunset' => 'Senja',
        'gold' => 'Emas',
        'royal' => 'Keraton',
        'galaxy' => 'Galaksi',
        'hacker' => 'Hacker',
        'programmer' => 'Programmer',
        'sap' => 'SAP Signature',
    ];

    private const HEX = '/\A#[0-9a-f]{6}\z/';

    /**
     * Nilai dalam ejaan bakunya, atau null bila bukan warna yang diterima kit.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return $value === self::DEFAULT || isset(self::PRESETS[$value]) || preg_match(self::HEX, $value) === 1 ? $value : null;
    }

    /**
     * Warna dari instalasi (config 'lir-kit.design.color'); null bila kosong atau tidak valid.
     */
    public static function configured(): ?string
    {
        return self::normalize(config('lir-kit.design.color'));
    }

    /**
     * Putih atau hampir hitam, mana yang lebih terbaca di latar "#rrggbb".
     */
    public static function textOn(string $hex): string
    {
        [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');

        return (0.299 * $red + 0.587 * $green + 0.114 * $blue) > 160 ? '#111827' : '#ffffff';
    }

    /**
     * "#rrggbb" untuk preset atau warna hex; null untuk "default" dan lainnya.
     */
    public static function hex(?string $value): ?string
    {
        $value = self::normalize($value);

        return $value === null || $value === self::DEFAULT ? null : (self::PRESETS[$value] ?? $value);
    }
}
