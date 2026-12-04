<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Services\SystemHealth;

/**
 * The checks of the Integrations page, from the terminal; fails when one of them fails (usable in a deploy script).
 */
class DoctorCommand extends Command
{
    protected $signature = 'lir-kit:doctor';

    protected $description = 'Periksa kesiapan aplikasi untuk production (konfigurasi, antrean, penjadwal, log audit).';

    public function handle(SystemHealth $health): int
    {
        $checks = $health->checks();
        $labels = ['ok' => 'OK', 'warn' => 'PERINGATAN', 'fail' => 'GAGAL'];

        $this->table(['Pemeriksaan', 'Status', 'Keterangan'], array_map(fn (array $c) => [$c['label'], $labels[$c['status']], $c['detail']], $checks));

        $failures = count(array_filter($checks, fn (array $c) => $c['status'] === 'fail'));
        $warnings = count(array_filter($checks, fn (array $c) => $c['status'] === 'warn'));

        if ($failures > 0) {
            $this->error("{$failures} pemeriksaan gagal, {$warnings} peringatan.");

            return self::FAILURE;
        }

        $this->info("Siap. {$warnings} peringatan.");

        return self::SUCCESS;
    }
}
