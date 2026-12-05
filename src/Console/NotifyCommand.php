<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Services\Notifier;

/**
 * The daily reminders of the bell. The kit schedules it itself; the application only needs its scheduler running.
 */
class NotifyCommand extends Command
{
    protected $signature = 'lir-kit:notify';

    protected $description = 'Kirim pengingat notifikasi (langganan dan license) dan bersihkan notifikasi lama.';

    public function handle(Notifier $notifier): int
    {
        $notifier->remind();
        $this->components->info('Pengingat diperiksa.');

        return self::SUCCESS;
    }
}
