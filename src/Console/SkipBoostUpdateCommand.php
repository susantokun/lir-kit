<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;

/**
 * Pengganti `boost:update` selama Laravel Boost tidak aktif (production, atau tidak terpasang). `laravel new` menaruh perintah
 * itu di post-update-cmd, sehingga tanpa pengganti setiap `composer update` berakhir gagal dan menulis galat ke log.
 */
class SkipBoostUpdateCommand extends Command
{
    protected $signature = 'boost:update';

    protected $description = 'Dilewati: Laravel Boost tidak aktif di lingkungan ini.';

    protected $hidden = true;

    protected function configure(): void
    {
        // Opsi milik Boost (mis. --no-discover) diterima tanpa arti.
        $this->ignoreValidationErrors();
    }

    /**
     * Boost hanya mendaftarkan layanannya bila ia aktif, dan itu terjadi sebelum provider mana pun di-boot.
     */
    public static function needed(): bool
    {
        return ! app()->bound('Laravel\Boost\BoostManager');
    }

    public function handle(): int
    {
        $this->components->info('boost:update dilewati: Laravel Boost hanya aktif saat APP_ENV=local atau APP_DEBUG=true.');

        return self::SUCCESS;
    }
}
