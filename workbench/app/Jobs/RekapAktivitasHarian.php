<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Lir\Kit\Models\AuditLog;
use Workbench\App\Models\User;

/**
 * Pekerjaan sungguhan: menghitung pengguna dan catatan audit dari database lalu menyimpannya di cache.
 */
class RekapAktivitasHarian implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct()
    {
        $this->onQueue('reports');
    }

    public function handle(): void
    {
        Cache::put('playground:rekap', [
            'pengguna' => User::query()->count(),
            'aktif' => User::query()->where('status', 'active')->count(),
            'audit_24_jam' => AuditLog::query()->where('created_at', '>=', now()->subDay())->count(),
            'dibuat' => now()->toIso8601String(),
        ], now()->addDay());
    }
}
