<?php

namespace Lir\Kit\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Support\ThemeColor;

/**
 * Tautan konfirmasi ke email baru: membuktikan email itu milik orangnya, lalu email akun diganti.
 */
class EmailChangeLinkNotification extends Notification
{
    public function __construct(
        private string $name,
        private string $newEmail,
        private string $url,
        private string $expiresAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');
        $accent = app(DesignSettings::class)->mailAccent();
        $lines = [
            __('Halo :nama,', ['nama' => $this->name]),
            __('Anda meminta email akun :app diganti menjadi :email. Buka tombol di bawah untuk mengonfirmasinya; sampai itu email akun tidak berubah. Tautan berlaku sampai :waktu.', ['app' => $app, 'email' => $this->newEmail, 'waktu' => $this->expiresAt]),
            __('Bila Anda tidak merasa meminta ini, abaikan email ini.'),
        ];

        $data = [
            'subject' => __('Konfirmasi email baru akun :app', ['app' => $app]),
            'title' => __('Konfirmasi email baru'),
            'body' => implode("\n\n", $lines),
            'code' => null,
            'action' => ['label' => __('Konfirmasi email ini'), 'url' => $this->url, 'text' => ThemeColor::textOn($accent)],
            'accent' => $accent,
            'app' => $app,
        ];

        return (new MailMessage)->subject($data['subject'])->view(['lir-kit::mail.system', 'lir-kit::mail.system-text'], $data);
    }
}
