<?php

namespace Lir\Kit\Support;

/**
 * The application's main color: a preset name, any "#rrggbb", or "default" to keep the application's own CSS.
 * The strict format matters: the value ends up inside CSS. The React side (theme-color.ts) has the same presets
 * with their dark-mode shades.
 */
final class ThemeColor
{
    public const DEFAULT = 'default';

    /**
     * Preset name => its color in light mode (also used in emails).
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
    ];

    private const HEX = '/\A#[0-9a-f]{6}\z/';

    /**
     * The value in its standard spelling, or null when it is not a color the kit accepts.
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
     * The color set at installation (config 'lir-kit.design.color'); null when nothing, or nothing valid, is set.
     */
    public static function configured(): ?string
    {
        return self::normalize(config('lir-kit.design.color'));
    }

    /**
     * White or near black, whichever reads better on a "#rrggbb" background.
     */
    public static function textOn(string $hex): string
    {
        [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x');

        return (0.299 * $red + 0.587 * $green + 0.114 * $blue) > 160 ? '#111827' : '#ffffff';
    }

    /**
     * "#rrggbb" for a preset or a hex color; null for "default" and anything else.
     */
    public static function hex(?string $value): ?string
    {
        $value = self::normalize($value);

        return $value === null || $value === self::DEFAULT ? null : (self::PRESETS[$value] ?? $value);
    }
}
