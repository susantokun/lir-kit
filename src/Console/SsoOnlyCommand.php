<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Contracts\LoginHooks;
use Lir\Kit\Services\SsoSettings;

/**
 * Menyalakan atau mematikan "hanya lewat SSO" dari terminal: jalan masuk kembali saat penyedia gagal dan tidak ada yang bisa masuk.
 */
class SsoOnlyCommand extends Command
{
    protected $signature = 'lir-kit:sso-only {state : on atau off}';

    protected $description = 'Wajibkan masuk lewat SSO (on) atau buka lagi kata sandi dan kode email (off).';

    public function handle(SsoSettings $settings, LoginHooks $hooks): int
    {
        $state = strtolower((string) $this->argument('state'));

        if (! in_array($state, ['on', 'off'], true)) {
            $this->error('Pilih on atau off.');

            return self::FAILURE;
        }

        if ($state === 'on' && ! $settings->ready()) {
            $this->error('SSO belum siap: aktifkan dan isi alamat penyedia, Client ID, dan Client Secret dulu.');

            return self::FAILURE;
        }

        $before = $settings->all()['only'];
        $settings->setOnly($state === 'on');
        $hooks->audit('ubah_sso', null, ['only' => $before], ['only' => $state === 'on']);

        $this->info($state === 'on'
            ? 'Masuk kini hanya lewat SSO. Kata sandi dan kode email ditutup.'
            : 'Kata sandi dan kode email dibuka lagi sesuai Metode Masuk.');

        return self::SUCCESS;
    }
}
