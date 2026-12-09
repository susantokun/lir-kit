<?php

namespace Workbench\App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Lir\Kit\Models\JobRun;
use Workbench\App\Jobs\KirimEmailSelamatDatang;
use Workbench\App\Jobs\RekapAktivitasHarian;
use Workbench\App\Jobs\SinkronkanKontakCrm;
use Workbench\App\Models\User;

/**
 * Aktivitas sungguhan untuk halaman Antrean & Jadwal di playground: tugas terjadwal yang benar-benar dijalankan
 * penjadwal (`schedule:work`) dan job yang benar-benar diproses worker (`queue:work`). Tidak ada data karangan.
 */
class PlaygroundActivity
{
    public static function schedule(Schedule $schedule): void
    {
        $schedule->call(function (): void {
            RekapAktivitasHarian::dispatch();

            User::query()->where('status', 'active')->limit(2)->pluck('id')->each(fn ($id) => KirimEmailSelamatDatang::dispatch($id));
        })->name('playground-rekap-dan-email')->everyMinute();

        $schedule->job(new SinkronkanKontakCrm)->name('playground-sinkron-crm')->everyFiveMinutes();
        $schedule->call(fn () => Artisan::call('lir-kit:audit-verify'))->name('playground-verifikasi-audit')->everyTenMinutes();
    }

    /**
     * Menjalankan sekali, saat database diisi: memasukkan job ke antrean dan memprosesnya dengan worker sungguhan,
     * sehingga halaman langsung berisi riwayat nyata tanpa menunggu penjadwal.
     */
    public static function runOnce(): void
    {
        if (JobRun::query()->exists()) {
            return;
        }

        RekapAktivitasHarian::dispatch();
        SinkronkanKontakCrm::dispatch();
        User::query()->where('status', 'active')->limit(3)->pluck('id')->each(fn ($id) => KirimEmailSelamatDatang::dispatch($id));

        Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 2, '--sleep' => 0, '--max-time' => 60, '--queue' => 'default,reports']);
        Artisan::call('lir-kit:audit-verify');
    }
}
