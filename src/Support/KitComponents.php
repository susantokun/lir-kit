<?php

namespace Lir\Kit\Support;

use Illuminate\Filesystem\Filesystem;

/**
 * Berkas React kit yang disalin ke aplikasi (resources/js/lir-kit), dan catatan salinannya: `.lir-kit.json` menyimpan
 * versi kit dan isi tiap berkas seperti dikirim kit. Dengan catatan itu, update bisa membedakan berkas yang dibuang kit
 * dari yang ditambah aplikasi, dan adapters.ts yang diubah aplikasi dari yang tidak pernah disentuh. Berkas dibandingkan
 * per isi, tanpa memedulikan akhir baris (git bisa checkout sebagai CRLF).
 *
 * @phpstan-type Plan array{
 *     add: list<string>, update: list<string>, edited: list<string>, remove: list<string>, kept: list<string>,
 *     unknown: list<string>, adapters: 'add'|'same'|'update'|'keep', adaptersChanged: bool
 * }
 */
class KitComponents
{
    public const MANIFEST = '.lir-kit.json';

    /** Satu-satunya berkas yang boleh diubah aplikasi; update membiarkannya bila sudah diubah. */
    public const ADAPTERS = 'adapters.ts';

    public function __construct(private Filesystem $files, private string $source, private string $target) {}

    /**
     * Berkas React kit, di dalam paket.
     */
    public static function packageSource(): string
    {
        return dirname(__DIR__, 2).'/resources/js';
    }

    public function target(): string
    {
        return $this->target;
    }

    /**
     * Apakah aplikasi punya berkas React kit (aplikasi boleh hanya memakai backend).
     */
    public function installed(): bool
    {
        return $this->files->isDirectory($this->target);
    }

    /**
     * Catatan dari update atau publish terakhir; null bila tidak ada atau tidak terbaca.
     *
     * @return array{version: string|null, files: array<string, string>}|null
     */
    public function manifest(): ?array
    {
        $path = $this->target.'/'.self::MANIFEST;

        if (! $this->files->isFile($path)) {
            return null;
        }

        $data = json_decode($this->files->get($path), true);

        if (! is_array($data) || ! is_array($data['files'] ?? null)) {
            return null;
        }

        return [
            'version' => is_string($data['version'] ?? null) ? $data['version'] : null,
            'files' => array_filter($data['files'], 'is_string'),
        ];
    }

    /**
     * Yang akan dilakukan update, tanpa melakukannya:
     * - add, update: berkas kit yang hilang atau berbeda; edited mendaftar yang diubah aplikasi setelah disalin (update
     *   tetap menimpanya: hanya adapters.ts yang boleh diubah aplikasi);
     * - remove: berkas yang tidak lagi dikirim kit, masih seperti disalin; kept: berkas seperti itu yang diubah aplikasi;
     * - unknown: tanpa catatan, berkas yang tidak dikirim kit (sisa versi lama, atau milik aplikasi);
     * - adapters: nasib adapters.ts; adaptersChanged: adapters.ts milik kit berubah sejak catatan, sementara aplikasi
     *   mempertahankan miliknya.
     *
     * @return Plan
     */
    public function plan(): array
    {
        $kit = $this->hashes($this->source);
        $app = $this->hashes($this->target);
        $recorded = $this->manifest()['files'] ?? null;

        $plan = ['add' => [], 'update' => [], 'edited' => [], 'remove' => [], 'kept' => [], 'unknown' => []];

        foreach ($kit as $path => $hash) {
            if ($path === self::ADAPTERS) {
                continue;
            }

            if (! isset($app[$path])) {
                $plan['add'][] = $path;
            } elseif ($app[$path] !== $hash) {
                $plan['update'][] = $path;

                if (isset($recorded[$path]) && $recorded[$path] !== $app[$path]) {
                    $plan['edited'][] = $path;
                }
            }
        }

        foreach (array_diff_key($app, $kit) as $path => $hash) {
            if ($recorded === null) {
                $plan['unknown'][] = $path;
            } elseif (isset($recorded[$path])) {
                $plan[$recorded[$path] === $hash ? 'remove' : 'kept'][] = $path;
            }
        }

        $own = $app[self::ADAPTERS] ?? null;
        $shipped = $kit[self::ADAPTERS] ?? null;

        $plan['adapters'] = match (true) {
            $own === null => 'add',
            $own === $shipped => 'same',
            isset($recorded[self::ADAPTERS]) && $recorded[self::ADAPTERS] === $own => 'update',
            default => 'keep',
        };
        $plan['adaptersChanged'] = $plan['adapters'] === 'keep' && isset($recorded[self::ADAPTERS]) && $recorded[self::ADAPTERS] !== $shipped;

        return $plan;
    }

    /**
     * Menyamakan salinan aplikasi dengan kit: menyalin berkas baru dan berubah (adapters.ts hanya bila aplikasi belum
     * punya atau tidak pernah mengubahnya), menghapus berkas yang dibuang kit selama masih seperti disalin, dan mencatat versinya.
     *
     * @return Plan yang dilakukan
     */
    public function update(string $version): array
    {
        $plan = $this->plan();
        $copy = [...$plan['add'], ...$plan['update']];

        if (in_array($plan['adapters'], ['add', 'update'], true)) {
            $copy[] = self::ADAPTERS;
        }

        foreach ($copy as $path) {
            $this->files->ensureDirectoryExists(dirname($this->target.'/'.$path));
            $this->files->copy($this->source.'/'.$path, $this->target.'/'.$path);
        }

        foreach ($plan['remove'] as $path) {
            $this->files->delete($this->target.'/'.$path);
            $this->removeEmptyFolders(dirname($path));
        }

        $this->record($version);

        return $plan;
    }

    /**
     * Mencatat versi, hanya bila semua berkas kit di aplikasi sama dengan milik kit (selain adapters.ts): setelah
     * `vendor:publish --tag=lir-kit-js` yang menyalin semuanya, bukan yang melewati berkas yang sudah ada.
     */
    public function recordIfCurrent(string $version): bool
    {
        $plan = $this->plan();

        if ($plan['add'] !== [] || $plan['update'] !== []) {
            return false;
        }

        $this->record($version);

        return true;
    }

    /**
     * Menulis catatan: berkas kit seperti dikirim, ditambah berkas dari catatan sebelumnya yang tidak lagi dikirim kit
     * tapi masih ada di aplikasi, agar update berikutnya tetap bisa menghapusnya.
     */
    public function record(string $version): void
    {
        $kit = $this->hashes($this->source);
        $left = array_intersect_key(array_diff_key($this->manifest()['files'] ?? [], $kit), $this->hashes($this->target));
        $files = $kit + $left;
        ksort($files);

        $this->files->ensureDirectoryExists($this->target);
        $this->files->put(
            $this->target.'/'.self::MANIFEST,
            json_encode(['version' => $version, 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
        );
    }

    /**
     * @return array<string, string> path relatif ke folder, dengan garis miring => hash isinya
     */
    private function hashes(string $folder): array
    {
        if (! $this->files->isDirectory($folder)) {
            return [];
        }

        $hashes = [];

        // Berkas tersembunyi (termasuk catatan) bukan milik kit.
        foreach ($this->files->allFiles($folder) as $file) {
            $hashes[str_replace('\\', '/', $file->getRelativePathname())] = sha1(str_replace("\r\n", "\n", $file->getContents()));
        }

        ksort($hashes);

        return $hashes;
    }

    private function removeEmptyFolders(string $folder): void
    {
        while ($folder !== '.' && $folder !== '' && $this->files->isDirectory($this->target.'/'.$folder)
            && $this->files->isEmptyDirectory($this->target.'/'.$folder)) {
            $this->files->deleteDirectory($this->target.'/'.$folder);
            $folder = dirname($folder);
        }
    }
}
