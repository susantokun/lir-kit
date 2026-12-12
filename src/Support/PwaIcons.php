<?php

namespace Lir\Kit\Support;

use Illuminate\Filesystem\Filesystem;

/**
 * Ikon install (PWA) bawaan kit: dua PNG 192px dan 512px yang disalin ke public/pwa. Setelah disalin ikonnya milik
 * proyek (biasanya sudah diganti dengan logo aplikasi), jadi berkas yang sudah ada tidak ditimpa kecuali dipaksa.
 */
final class PwaIcons
{
    /**
     * Berkas di stubs/pwa, sesuai ukuran yang diminta manifest.
     *
     * @var list<string>
     */
    public const FILES = ['icon-192.png', 'icon-512.png'];

    /**
     * Ikon manifest bawaan; dipakai juga bila config lama belum punya grup `pwa`. Harus sama dengan `icons` di
     * config/lir-kit.php (dijaga tes).
     *
     * @var list<array{src: string, sizes: string, type: string, purpose?: string}>
     */
    public const MANIFEST = [
        ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ];

    /**
     * Menyalin ikon yang belum ada ke {public}/pwa; keduanya dengan $force.
     *
     * @return array{copied: list<string>, skipped: list<string>}
     */
    public static function publish(Filesystem $files, string $publicPath, bool $force = false): array
    {
        $source = dirname(__DIR__, 2).'/stubs/pwa';
        $copied = [];
        $skipped = [];

        foreach (self::FILES as $icon) {
            $to = "{$publicPath}/pwa/{$icon}";

            if (! $force && $files->exists($to)) {
                $skipped[] = $icon;

                continue;
            }

            $files->ensureDirectoryExists(dirname($to));
            $files->copy("{$source}/{$icon}", $to);
            $copied[] = $icon;
        }

        return ['copied' => $copied, 'skipped' => $skipped];
    }

    /**
     * Apakah aplikasi sudah punya ikon install di public/pwa.
     */
    public static function installed(string $publicPath): bool
    {
        foreach (self::FILES as $icon) {
            if (! is_file("{$publicPath}/pwa/{$icon}")) {
                return false;
            }
        }

        return true;
    }
}
