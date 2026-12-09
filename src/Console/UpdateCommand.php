<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Support\Changelog;
use Lir\Kit\Support\KitComponents;
use Lir\Kit\Support\KitVersion;
use Lir\Kit\Support\McpServers;

/**
 * Setelah `composer update susantokun/lir-kit`: menyamakan resources/js/lir-kit dengan kit terpasang tanpa menghilangkan
 * adapters.ts aplikasi, menghapus berkas yang dibuang kit, menjalankan migrasi, dan mencetak langkah "Upgrade" di
 * CHANGELOG.md untuk rilis di antaranya, yaitu langkah yang tidak bisa dilakukan perintah (halaman starter, config, share()).
 */
class UpdateCommand extends Command
{
    protected $signature = 'lir-kit:update
        {--from= : Versi kit sebelumnya (mis. 1.0.0) bila belum tercatat, untuk memilih langkah Upgrade}
        {--dry-run : Tampilkan rencananya saja tanpa mengubah apa pun}
        {--no-migrate : Jangan jalankan migrasi}
        {--force : Jalankan migrasi tanpa konfirmasi di production}';

    protected $description = 'Perbarui komponen React kit (adapters.ts dipertahankan), jalankan migrasi, dan tampilkan langkah Upgrade dari CHANGELOG.';

    public function handle(KitComponents $components, McpServers $mcp): int
    {
        $given = $this->option('from');

        if ($given !== null && KitVersion::release($given) === null) {
            $this->components->error('Tulis --from sebagai nomor versi, misalnya --from=1.0.0.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $version = KitVersion::current();
        $from = $given ?? $components->manifest()['version'] ?? null;

        $this->components->info('lir-kit '.($from ?? '(versi sebelumnya tidak tercatat)').' → '.$version.($dryRun ? ' (uji coba, tidak ada yang diubah)' : ''));

        $plan = $dryRun ? $components->plan() : $components->update($version);
        $this->reportComponents($plan, $components->target(), $dryRun);
        $migrated = true;

        if ($this->option('no-migrate')) {
            $this->components->twoColumnDetail('Migrasi', 'dilewati (--no-migrate)');
        } elseif ($dryRun) {
            $this->components->twoColumnDetail('Migrasi', 'akan dijalankan');
        } else {
            // Di production migrate bertanya dulu; bila ditolak, atau tanpa terminal untuk bertanya, tidak ada yang dijalankan.
            $migrated = $this->call('migrate', ['--force' => (bool) $this->option('force')]) === self::SUCCESS;
        }

        $this->mcpServers($mcp, $dryRun);
        $this->upgradeSteps($from, $version);

        $this->newLine();
        $this->components->info('Lalu:');
        $this->components->bulletList([
            'Tinjau perubahannya: git diff resources/js/lir-kit',
            'Uji: php artisan test, lalu build frontend (npm run build).',
            'Halaman starter (pages/, layouts/app-layout.tsx, config/) milik proyek dan tidak diperbarui: ikuti langkah Upgrade di atas bila menyebutnya.',
        ]);

        if (! $migrated) {
            $this->components->error('Migrasi tidak dijalankan, jadi tabel dan kolom baru kit belum ada. Jalankan: php artisan migrate --force, atau ulangi dengan php artisan lir-kit:update --force.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{add: list<string>, update: list<string>, edited: list<string>, remove: list<string>, kept: list<string>, unknown: list<string>, adapters: string, adaptersChanged: bool}  $plan
     */
    private function reportComponents(array $plan, string $target, bool $dryRun): void
    {
        $shown = str_replace('\\', '/', $target);
        $base = str_replace('\\', '/', base_path()).'/';

        $this->newLine();
        $this->line('  <options=bold>Komponen React</> '.(str_starts_with($shown, $base) ? substr($shown, strlen($base)) : $shown));
        $this->components->twoColumnDetail('Baru', (string) count($plan['add']));
        $this->components->twoColumnDetail('Diperbarui', (string) count($plan['update']));
        $this->components->twoColumnDetail('Dihapus (tidak dipakai lagi oleh kit)', $this->listed($plan['remove']));
        $this->components->twoColumnDetail('adapters.ts', match ($plan['adapters']) {
            'add' => $dryRun ? 'akan disalin dari kit' : 'disalin dari kit',
            'same' => 'sama dengan milik kit',
            'update' => $dryRun ? 'akan diperbarui (belum pernah diubah proyek)' : 'diperbarui (belum pernah diubah proyek)',
            default => 'dipertahankan (sudah diubah proyek)',
        });

        if ($plan['adaptersChanged']) {
            $this->components->warn('adapters.ts milik kit berubah sejak versi sebelumnya. Bandingkan dengan vendor/susantokun/lir-kit/resources/js/adapters.ts dan salin bagian barunya ke milik Anda.');
        }

        if ($plan['edited'] !== []) {
            $this->components->warn(($dryRun ? 'Berkas kit ini diubah di proyek dan akan ditimpa' : 'Berkas kit ini diubah di proyek dan sudah ditimpa')
                .' (yang boleh diubah hanya adapters.ts; lihat git diff):');
            $this->components->bulletList($plan['edited']);
        }

        if ($plan['kept'] !== []) {
            $this->components->warn('Tidak dipakai lagi oleh kit, tetapi diubah di proyek, jadi tidak dihapus. Hapus bila tidak Anda pakai:');
            $this->components->bulletList($plan['kept']);
        }

        if ($plan['unknown'] !== []) {
            $this->components->warn('Berkas ini tidak ada di kit versi sekarang (sisa versi lama, atau buatan proyek). Periksa pemakaiannya, lalu hapus bila tidak dipakai:');
            $this->components->bulletList($plan['unknown']);
        }
    }

    /**
     * @param  list<string>  $paths
     */
    private function listed(array $paths): string
    {
        return $paths === [] ? '0' : count($paths).' ('.implode(', ', $paths).')';
    }

    /**
     * Server MCP kit yang belum ada di `.mcp.json` proyek. Dilewati di production: berkasnya milik repo proyek.
     */
    private function mcpServers(McpServers $mcp, bool $dryRun): void
    {
        if ($this->laravel->isProduction()) {
            return;
        }

        $servers = $dryRun ? $mcp->missing() : $mcp->ensure();

        if ($servers === null) {
            $this->components->warn('.mcp.json bukan JSON yang valid, jadi server MCP kit (shadcn) tidak ditambahkan.');

            return;
        }

        $this->components->twoColumnDetail('Server MCP (.mcp.json)', $servers === []
            ? 'lengkap'
            : ($dryRun ? 'akan ditambahkan: ' : 'ditambahkan: ').implode(', ', $servers));
    }

    private function upgradeSteps(?string $from, string $version): void
    {
        $this->newLine();

        if (KitVersion::release($from) === null) {
            $this->components->warn('Versi sebelumnya tidak diketahui, jadi langkah Upgrade tidak bisa dipilih. Lihat versi lama di riwayat composer.lock, lalu: php artisan lir-kit:update --dry-run --from=VERSI-LAMA');

            return;
        }

        $changelog = is_file(Changelog::path()) ? (string) file_get_contents(Changelog::path()) : '';
        $steps = Changelog::upgradeSteps($changelog, KitVersion::release($from), KitVersion::release($version));

        if ($steps === []) {
            $this->components->info('Tidak ada langkah Upgrade khusus sejak '.KitVersion::release($from).'.');

            return;
        }

        $this->components->info('Langkah Upgrade dari CHANGELOG.md (kerjakan berurutan):');

        foreach ($steps as $release => $text) {
            $this->line("  <options=bold>{$release}</>");

            foreach (explode("\n", $text) as $line) {
                $this->line('  '.$line);
            }

            $this->newLine();
        }
    }
}
