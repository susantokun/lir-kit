<?php

/*
 * Worker antrean dan penjadwal playground, agar halaman Antrean & Jadwal berisi aktivitas sungguhan.
 * Menunggu tabel `jobs` ada (composer serve baru selesai membangun database), lalu menjalankan
 * `queue:work` (dihidupkan lagi bila berhenti) dan `schedule:run` tiap menit.
 */
require __DIR__.'/../vendor/autoload.php';

$env = Symfony\Component\Yaml\Yaml::parseFile(__DIR__.'/../testbench.yaml')['env'];
$ready = function () use ($env): bool {
    try {
        $pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_DATABASE']}", $env['DB_USERNAME'], (string) $env['DB_PASSWORD']);

        return $pdo->query("SHOW TABLES LIKE 'jobs'")->fetchColumn() !== false
            && (int) $pdo->query('SELECT COUNT(*) FROM lir_roles')->fetchColumn() > 0;
    } catch (Throwable) {
        return false;
    }
};

echo 'Menunggu database playground siap...'.PHP_EOL;
for ($i = 0; $i < 120 && ! $ready(); $i++) {
    sleep(2);
}

$testbench = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../vendor/bin/testbench');
$worker = null;
$lastMinute = null;

while (true) {
    if ($worker === null || ! proc_get_status($worker)['running']) {
        echo 'Menjalankan queue:work'.PHP_EOL;
        $worker = proc_open("{$testbench} queue:work --queue=default,reports --sleep=2 --tries=2 --max-time=3600", [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    }

    // schedule:work milik Laravel memanggil artisan skeleton yang tidak memuat provider playground; jadi penjadwal
    // dijalankan lewat testbench tiap menit.
    if ($lastMinute !== ($minute = date('YmdHi'))) {
        $lastMinute = $minute;
        passthru("{$testbench} schedule:run");
    }

    sleep(2);
}
