<?php

namespace Lir\Kit\Console;

use Illuminate\Console\Command;
use Lir\Kit\Services\UsernameLogin;

class FillUsernamesCommand extends Command
{
    protected $signature = 'lir-kit:usernames';

    protected $description = 'Beri username bawaan (dari email) pada akun yang belum punya.';

    public function handle(UsernameLogin $logins): int
    {
        if (! $logins->enabled()) {
            $this->components->error('Username belum aktif: pastikan kolomnya ada (--tag=lir-kit-username, lalu migrate) dan LIR_LOGIN_USERNAME tidak false.');

            return self::FAILURE;
        }

        $this->components->info("{$logins->fillMissing()} akun diberi username bawaan.");

        return self::SUCCESS;
    }
}
