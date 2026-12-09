<?php

namespace Lir\Kit\Support;

/**
 * Membaca CHANGELOG.md kit (ikut dalam paket): langkah "Upgrade" yang harus dikerjakan proyek secara manual.
 */
class Changelog
{
    public static function path(): string
    {
        return dirname(__DIR__, 2).'/CHANGELOG.md';
    }

    /**
     * Langkah "Upgrade" rilis setelah $from sampai dan termasuk $to (null: sampai yang terbaru), terlama dulu.
     * Rilis yang langkahnya hanya menyatakan tidak ada yang perlu dilakukan dilewati.
     *
     * @return array<string, string> nomor rilis => langkahnya, seperti ditulis
     */
    public static function upgradeSteps(string $markdown, string $from, ?string $to = null): array
    {
        // Terminal dibaca pengembang: penanda bagian superadmin dibuang, isinya tetap.
        $markdown = SuperadminMarkers::strip($markdown);
        preg_match_all('/^## \[(\d+\.\d+\.\d+)\][^\n]*\n(.*?)(?=^## \[|\z)/ms', $markdown, $releases, PREG_SET_ORDER);

        $steps = [];

        foreach ($releases as [, $version, $body]) {
            if (version_compare($version, $from, '<=') || ($to !== null && version_compare($version, $to, '>'))) {
                continue;
            }

            if (preg_match('/^### Upgrade[^\n]*\n(.*?)(?=^#{2,3} |\z)/ms', $body, $section) !== 1) {
                continue;
            }

            $text = trim($section[1]);

            if ($text === '' || preg_match('/^-\s*Tidak ada langkah khusus\.?$/i', $text) === 1) {
                continue;
            }

            $steps[$version] = $text;
        }

        uksort($steps, 'version_compare');

        return $steps;
    }
}
