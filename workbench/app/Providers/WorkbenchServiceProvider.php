<?php

namespace Workbench\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;
use Workbench\App\Console\PlaygroundActivity;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->runningUnitTests()) {
            return;
        }

        // Skeleton testbench mengunci UTC.
        config(['app.timezone' => 'Asia/Jakarta']);
        date_default_timezone_set('Asia/Jakarta');

        // Vite menulis berkas hot dan build-nya di sini; helper Vite membacanya dari tempat yang sama.
        $this->app->usePublicPath(dirname(__DIR__, 3).'/workbench/public');

        // Halaman playground dan starter, sama dengan yang dimuat app.tsx; kit memeriksanya saat mendaftarkan halaman error.
        config(['inertia.pages.paths' => [dirname(__DIR__, 2).'/resources/js/pages', dirname(__DIR__, 3).'/stubs/starter/js/pages']]);

        // Lonceng seketika di playground lewat Laravel Reverb (`composer dev` menjalankan reverb:start). Proyek memilih
        // sendiri di config 'lir-kit.notifications.realtime'; pengaturan ini hanya milik playground.
        config(['broadcasting.default' => 'reverb', 'lir-kit.notifications.realtime' => true]);
    }

    public function boot(): void
    {
        // Tes paket (tests/) tidak boleh melihat playground: ability dan rute demonya hanya untuk browser.
        if ($this->app->runningUnitTests()) {
            return;
        }

        // Tugas terjadwal playground: dijalankan penjadwal sungguhan (schedule:work), tercatat di Antrean & Jadwal.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => PlaygroundActivity::schedule($schedule));

        // Peran menentukan siapa boleh melakukan apa (LIR_REGISTER_GATE menjadikannya ability Gate, lihat testbench.yaml).
        config([
            'lir-kit.users_ability' => 'lir-kit.users',
            'lir-kit.roles_ability' => 'lir-kit.roles',
            'lir-kit.menu_ability' => 'lir-kit.menu',
            'lir-kit.audit_ability' => 'lir-kit.audit',
            'lir-kit.mail_ability' => 'lir-kit.mail',
            'lir-kit.design_ability' => 'lir-kit.design',
            'lir-kit.health_ability' => 'lir-kit.health',
            'lir-kit.queue_ability' => 'lir-kit.queue',
            'lir-kit.docs_ability' => 'lir-kit.docs',
            'lir-kit.changelog_ability' => 'lir-kit.changelog',
            'lir-kit.api_ability' => 'lir-kit.api',
            'lir-kit.monitor.tasks' => [
                'playground-rekap-dan-email' => ['summary' => 'Merekap aktivitas dan mengirim email selamat datang.', 'detail' => 'Memasukkan satu job rekap dan dua job email ke antrean, agar halaman ini berisi aktivitas sungguhan.'],
                'playground-sinkron-crm' => 'Menyinkronkan kontak ke CRM lewat antrean. Playground tidak punya CRM, jadi job ini selalu gagal dan bisa dipakai mencoba daftar job gagal.',
            ],
            'lir-kit.permissions' => ['Laporan' => ['laporan.lihat' => 'Melihat laporan', 'laporan.ekspor' => 'Mengekspor laporan']],
        ]);

        // Isi folder lang aplikasi baru: Bahasa Indonesia untuk pesan Laravel dan Fortify.
        $this->app['translation.loader']->addPath(dirname(__DIR__, 3).'/stubs/fresh/lang');
        $this->loadJsonTranslationsFrom(dirname(__DIR__, 3).'/stubs/fresh/lang');

        // Izin kanal Echo. Proyek memakai `php artisan install:broadcasting`, yang mendaftarkan rute yang sama.
        Broadcast::routes(['middleware' => ['web']]);

        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');
    }
}
