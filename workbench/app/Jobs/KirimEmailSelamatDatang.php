<?php

namespace Workbench\App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Workbench\App\Models\User;

/**
 * Pekerjaan sungguhan: mengirim email lewat mailer yang dipakai (di playground, `log`: isinya ada di storage/logs).
 */
class KirimEmailSelamatDatang implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int|string $userId) {}

    public function handle(): void
    {
        $user = User::query()->findOrFail($this->userId);

        Mail::raw("Halo {$user->name}, selamat datang di playground lir-kit.", fn ($message) => $message->to($user->email)->subject('Selamat datang'));
    }
}
