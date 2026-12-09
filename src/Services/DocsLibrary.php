<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Str;
use Lir\Kit\Support\SuperadminMarkers;

/**
 * Dokumentasi yang ikut dalam paket (folder docs/ dan CHANGELOG.md), disajikan di Pengaturan > Sistem > Dokumentasi.
 * Hanya berkas dalam daftar TOPICS yang bisa dibuka; markdown diubah ke HTML tanpa HTML mentah dan tanpa tautan berbahaya.
 * Tiap topik punya haknya sendiri (lihat Access::readableDocs()), supaya hak yang satu tidak membuka yang lain.
 */
class DocsLibrary
{


    /**
     * slug => [judul, penjelasan singkat, berkas relatif terhadap akar paket].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const TOPICS = [
        'panduan' => ['Panduan pengguna', 'Cara memakai tiap menu: masuk, pengguna dan peran, integrasi, dan pemantauan.', 'docs/PANDUAN_PENGGUNA.md'],
        'changelog' => ['Riwayat perubahan', 'Apa yang baru dan berubah di tiap versi.', 'CHANGELOG.md'],
        'cara-pakai' => ['Cara pakai (pengembang)', 'Perintah sehari-hari: memasang, memperbarui, dan merilis.', 'docs/CARA_PAKAI.md'],
        'penerapan' => ['Penerapan (pengembang)', 'Memasang kit di proyek baru dan proyek yang sudah berjalan.', 'docs/PENERAPAN.md'],
        'env' => ['Pengaturan .env (LIR_*)', 'Semua variabel LIR_ di file .env beserta nilai bawaan dan fungsinya.', 'docs/PENGATURAN_ENV.md'],
    ];

    /**
     * Topik yang boleh dibuka, dari daftar slug yang boleh dibaca orangnya.
     *
     * @param  list<string>  $readable
     * @return list<array{slug: string, title: string, description: string}>
     */
    public function topics(array $readable): array
    {
        $topics = [];

        foreach (self::TOPICS as $slug => [$title, $description, $file]) {
            if (in_array($slug, $readable, true) && is_file($this->path($file))) {
                $topics[] = ['slug' => $slug, 'title' => __($title), 'description' => __($description)];
            }
        }

        return $topics;
    }

    /**
     * @param  list<string>  $readable
     * @return array{slug: string, title: string, html: string, toc: list<array{id: string, text: string, level: int}>}|null
     */
    public function find(string $slug, array $readable, bool $superadmin = false): ?array
    {
        if (! isset(self::TOPICS[$slug]) || ! in_array($slug, $readable, true) || ! is_file($this->path(self::TOPICS[$slug][2]))) {
            return null;
        }

        $markdown = (string) file_get_contents($this->path(self::TOPICS[$slug][2]));
        // Bagian yang menyangkut superadmin hanya untuk superadmin; pembaca lain tidak melihatnya sama sekali.
        $markdown = $superadmin ? SuperadminMarkers::strip($markdown) : SuperadminMarkers::hide($markdown);
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $toc = [];
        $seen = [];

        $html = (string) preg_replace_callback('/<h([1-3])>(.*?)<\/h\1>/s', function (array $match) use (&$toc, &$seen): string {
            $text = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5));
            $id = Str::slug($text) ?: 'bagian';
            $seen[$id] = ($seen[$id] ?? 0) + 1;
            $id = $seen[$id] > 1 ? $id.'-'.$seen[$id] : $id;

            if ((int) $match[1] > 1) {
                $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $match[1]];
            }

            return "<h{$match[1]} id=\"{$id}\">{$match[2]}</h{$match[1]}>";
        }, $html);

        return ['slug' => $slug, 'title' => __(self::TOPICS[$slug][0]), 'html' => $html, 'toc' => $toc];
    }


    private function path(string $file): string
    {
        return dirname(__DIR__, 2).'/'.$file;
    }
}
