<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Workbench\App\Exceptions\CrmTidakTerjangkau;

/**
 * Pekerjaan yang bergantung pada layanan luar. Playground tidak punya CRM, jadi panggilannya sungguh-sungguh gagal
 * (tidak ada yang mendengarkan di alamat itu): contoh nyata job gagal dan diulang untuk halaman Antrean & Jadwal.
 */
class SinkronkanKontakCrm implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function handle(): void
    {
        try {
            Http::connectTimeout(2)->timeout(3)->post('http://127.0.0.1:9/crm/kontak', ['sumber' => 'playground'])->throw();
        } catch (ConnectionException|RequestException $e) {
            throw new CrmTidakTerjangkau($e->getMessage(), previous: $e);
        }
    }
}
