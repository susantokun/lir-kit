<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Artisan;
use Lir\Kit\Features;
use Lir\Kit\LirKitServiceProvider;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Daftar perintah artisan untuk halaman Perintah Artisan: yang namanya berawalan config 'lir-kit.commands.prefixes',
 * ditambah 'also' (perintah Laravel yang sering dipakai). Opsi dan argumen dibaca dari perintah yang terdaftar, jadi
 * tidak pernah beda dengan kenyataannya; keterangan "kapan dipakai" dan contoh ditulis tangan di NOTES (atau
 * config 'lir-kit.commands.notes' untuk perintah aplikasi). Halaman ini hanya menjelaskan: tidak ada yang dijalankan dari web.
 */
class CommandCatalog
{
    public const SAFE = 'aman';

    public const CHANGES = 'ubah';

    public const EMERGENCY = 'darurat';

    /**
     * @var array<string, array{group: string, level: string, when: string, example: string, feature?: string, summary?: string}>
     */
    private const NOTES = [
        'lir-kit:install' => [
            'group' => 'Pemasangan dan pembaruan', 'level' => self::CHANGES,
            'when' => 'Sekali, saat memasang kit ke proyek. Memilih bagian yang dipakai, menulis config, menyalin komponen React, dan menjalankan migrasi.',
            'example' => 'php artisan lir-kit:install --all --starter',
        ],
        'lir-kit:update' => [
            'group' => 'Pemasangan dan pembaruan', 'level' => self::CHANGES,
            'when' => 'Setiap kali selesai `composer update susantokun/lir-kit`. Menyalin komponen React yang baru (adapters.ts Anda dipertahankan), menjalankan migrasi, dan menampilkan langkah Upgrade yang harus dikerjakan manual.',
            'example' => 'php artisan lir-kit:update --dry-run',
        ],
        'lir-kit:doctor' => [
            'group' => 'Pemeliharaan dan pemantauan', 'level' => self::SAFE,
            'when' => 'Sebelum dan sesudah deploy, atau saat ada yang terasa janggal. Memeriksa konfigurasi production, antrean, penjadwal, log audit, dan pemasangan kit. Hanya membaca.',
            'example' => 'php artisan lir-kit:doctor',
            'feature' => Features::HEALTH,
        ],
        'lir-kit:audit-verify' => [
            'group' => 'Pemeliharaan dan pemantauan', 'level' => self::SAFE,
            'when' => 'Berkala (mis. mingguan) atau saat ada kecurigaan data log diubah. Memeriksa rantai hash log audit dan menyimpan titik acuan bila utuh.',
            'example' => 'php artisan lir-kit:audit-verify',
            'feature' => Features::AUDIT,
        ],
        'lir-kit:notify' => [
            'group' => 'Pemeliharaan dan pemantauan', 'level' => self::CHANGES,
            'when' => 'Sudah dijadwalkan otomatis tiap hari pukul 07:00 (butuh scheduler). Jalankan manual hanya untuk mencoba. Mengirim pengingat langganan dan license, dan membersihkan notifikasi lama.',
            'example' => 'php artisan lir-kit:notify',
            'feature' => Features::NOTIFICATIONS,
        ],
        'lir-kit:license-check' => [
            'group' => 'Pemeliharaan dan pemantauan', 'level' => self::CHANGES,
            'when' => 'Sudah dijadwalkan otomatis harian. Jalankan manual bila license baru diperpanjang atau dicabut di portal dan ingin segera berlaku.',
            'example' => 'php artisan lir-kit:license-check',
            'feature' => Features::LICENSE,
        ],
        'lir-kit:grant' => [
            'group' => 'Akun dan akses', 'level' => self::CHANGES,
            'when' => 'Membuat Superadmin pertama (akunnya dibuat bila belum ada), atau mengembalikan akses bila semua superadmin terkunci. Bisa untuk peran lain dengan menyebut kuncinya.',
            'example' => 'php artisan lir-kit:grant admin@perusahaan.co.id superadmin',
            'feature' => Features::ACCESS,
        ],
        'lir-kit:usernames' => [
            'group' => 'Akun dan akses', 'level' => self::CHANGES,
            'when' => 'Sekali, setelah kolom username ditambahkan ke tabel pengguna yang sudah berisi. Mengisi username dari bagian depan email bagi yang belum punya.',
            'example' => 'php artisan lir-kit:usernames',
        ],
        'lir-kit:sso-only' => [
            'group' => 'Akun dan akses', 'level' => self::EMERGENCY,
            'when' => 'Darurat: penyedia SSO sedang gagal dan semua orang terkunci karena "Hanya lewat SSO" menyala. `off` membuka lagi kata sandi dan kode email.',
            'example' => 'php artisan lir-kit:sso-only off',
            'feature' => Features::SSO,
        ],
        'queue:work' => [
            'summary' => 'Memproses job di antrean terus-menerus.',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Antrean (surel, webhook, notifikasi) hanya jalan bila ada worker. Di server biasanya dijaga Supervisor atau systemd. Statusnya terlihat di Antrean & Jadwal.',
            'example' => 'php artisan queue:work --tries=3',
        ],
        'queue:restart' => [
            'summary' => 'Menyuruh worker antrean berhenti dengan rapi agar dimulai ulang dengan kode baru.',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Setiap selesai deploy agar worker memuat kode baru.',
            'example' => 'php artisan queue:restart',
        ],
        'schedule:work' => [
            'summary' => 'Menjalankan penjadwal terus-menerus (untuk pengembangan).',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Mengembangkan di komputer sendiri: menjalankan penjadwal terus-menerus. Di server pakai cron `* * * * * php artisan schedule:run`.',
            'example' => 'php artisan schedule:work',
        ],
        'schedule:run' => [
            'summary' => 'Menjalankan tugas terjadwal yang sudah waktunya (dipanggil cron tiap menit).',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Dipasang di cron server tiap menit. Tanpanya tugas terjadwal kit (notifikasi, pembersihan riwayat, cek license) tidak jalan dan Kesiapan Sistem melapor penjadwal mati.',
            'example' => 'php artisan schedule:run',
        ],
        'migrate' => [
            'summary' => 'Menjalankan migrasi database yang belum dijalankan.',
            'group' => 'Laravel yang sering dipakai', 'level' => self::CHANGES,
            'when' => 'Setelah update paket atau kode yang menambah tabel. Di production gunakan --force; buat cadangan database dulu.',
            'example' => 'php artisan migrate --force',
        ],
        'optimize:clear' => [
            'summary' => 'Menghapus semua cache bootstrap (config, rute, tampilan, event).',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Perubahan .env atau config tidak terbaca, atau rute baru tidak muncul. Membersihkan cache config, rute, tampilan, dan event.',
            'example' => 'php artisan optimize:clear',
        ],
        'storage:link' => [
            'summary' => 'Membuat tautan simbolik public/storage ke storage/app/public.',
            'group' => 'Laravel yang sering dipakai', 'level' => self::SAFE,
            'when' => 'Sekali per server, bila aplikasi menyajikan berkas dari disk publik.',
            'example' => 'php artisan storage:link',
        ],
    ];

    /**
     * Perintah yang tampil, dikelompokkan, tanpa yang fiturnya mati.
     *
     * @return list<array{label: string, commands: list<array<string, mixed>>}>
     */
    public function groups(): array
    {
        $registered = $this->registered();
        $notes = self::NOTES + (array) config('lir-kit.commands.notes', []);
        $prefixes = array_map('strval', (array) config('lir-kit.commands.prefixes', ['lir-kit:']));
        $also = array_map('strval', (array) (config('lir-kit.commands.also') ?? array_values(array_filter(array_keys(self::NOTES), fn (string $name) => ! str_starts_with($name, 'lir-kit:')))));

        $names = collect(array_keys($registered))
            ->reject(fn (string $name) => $registered[$name]->isHidden())
            ->filter(fn (string $name) => in_array($name, $also, true) || collect($prefixes)->contains(fn (string $prefix) => $prefix !== '' && str_starts_with($name, $prefix)))
            ->sort()
            ->values();

        $groups = [];

        foreach ($names as $name) {
            $note = $notes[$name] ?? [];

            if (isset($note['feature']) && ! Features::enabled($note['feature'])) {
                continue;
            }

            $groups[$note['group'] ?? __('Perintah aplikasi')][] = $this->describe($name, $registered[$name], $note);
        }

        $order = [__('Pemasangan dan pembaruan'), __('Akun dan akses'), __('Pemeliharaan dan pemantauan'), __('Perintah aplikasi'), __('Laravel yang sering dipakai')];

        uksort($groups, fn (string $a, string $b) => (array_search($a, $order, true) === false ? 99 : array_search($a, $order, true)) <=> (array_search($b, $order, true) === false ? 99 : array_search($b, $order, true)));

        return array_values(array_map(fn (string $label, array $commands) => ['label' => $label, 'commands' => $commands], array_keys($groups), $groups));
    }

    /**
     * Semua perintah yang terdaftar, termasuk perintah kit di permintaan web (yang hanya didaftarkan saat konsol berjalan).
     *
     * @return array<string, SymfonyCommand>
     */
    private function registered(): array
    {
        $commands = Artisan::all();

        foreach (LirKitServiceProvider::consoleCommands() as $class) {
            $command = app($class);

            if ($command instanceof SymfonyCommand && $command->getName() !== null) {
                $commands[$command->getName()] ??= $command;
            }
        }

        return $commands;
    }

    /**
     * @param  array<string, mixed>  $note
     * @return array<string, mixed>
     */
    private function describe(string $name, SymfonyCommand $command, array $note): array
    {
        $definition = $command->getDefinition();
        $example = (string) ($note['example'] ?? 'php artisan '.$name);

        return [
            'name' => $name,
            'summary' => (string) ($note['summary'] ?? $command->getDescription()),
            'level' => (string) ($note['level'] ?? self::SAFE),
            'when' => isset($note['when']) ? __($note['when']) : null,
            'example' => $example,
            'arguments' => array_values(array_map(fn (InputArgument $argument) => [
                'name' => $argument->getName(),
                'description' => $argument->getDescription(),
                'required' => $argument->isRequired(),
                'default' => $this->plain($argument->getDefault()),
            ], $definition->getArguments())),
            'options' => array_values(array_map(fn (InputOption $option) => [
                'name' => '--'.$option->getName(),
                'description' => $option->getDescription(),
                'takes_value' => $option->acceptValue(),
                'default' => $option->acceptValue() ? $this->plain($option->getDefault()) : null,
            ], array_filter($definition->getOptions(), fn (InputOption $option) => ! in_array($option->getName(), self::GLOBAL_OPTIONS, true)))),
        ];
    }

    /** Opsi bawaan semua perintah artisan; tidak perlu diulang di tiap baris. */
    private const GLOBAL_OPTIONS = ['help', 'silent', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env'];

    private function plain(mixed $value): ?string
    {
        return match (true) {
            $value === null || $value === false || $value === [] || $value === '' => null,
            is_array($value) => implode(', ', array_map('strval', $value)),
            default => (string) $value,
        };
    }
}
