<?php

namespace Lir\Kit\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Lir\Kit\LirKit;
use Lir\Kit\Support\PwaIcons;
use Lir\Kit\Support\ThemeColor;

/**
 * Manifest aplikasi (PWA): berkas yang dibaca browser sebelum menawarkan "Install". Nama, deskripsi, dan warnanya
 * mengikuti Pengaturan > Situs dan Desain; ikonnya berkas di public/pwa yang menjadi milik aplikasi. Tanpa sesi dan
 * ability, karena browser mengambilnya juga saat orang belum masuk.
 */
class ManifestController
{
    public function __invoke(): JsonResponse
    {
        $site = LirKit::site();
        $name = (string) (config('lir-kit.pwa.name') ?: $site['name']);

        $manifest = [
            'name' => $name,
            'short_name' => (string) (config('lir-kit.pwa.short_name') ?: Str::limit($name, 12, '')),
            'start_url' => (string) config('lir-kit.pwa.start_url', '/'),
            'scope' => (string) config('lir-kit.pwa.scope', '/'),
            'display' => (string) config('lir-kit.pwa.display', 'standalone'),
            'background_color' => (string) config('lir-kit.pwa.background_color', '#ffffff'),
            'theme_color' => ThemeColor::hex(config('lir-kit.pwa.theme_color') ?? config('lir-kit.design.color')) ?? '#171717',
            'lang' => str_replace('_', '-', app()->getLocale()),
            // Config lama (sebelum bagian ini ada) belum punya daftar ikon; manifest tetap lengkap.
            'icons' => array_values((array) (config('lir-kit.pwa.icons') ?: PwaIcons::MANIFEST)),
        ];

        // Deskripsi hanya bila aplikasi punya tagline; field kosong lebih baik tidak ada.
        if ($site['tagline']) {
            $manifest['description'] = $site['tagline'];
        }

        return response()->json($manifest)->header('Content-Type', 'application/manifest+json');
    }
}
