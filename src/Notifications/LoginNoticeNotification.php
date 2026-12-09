<?php

namespace Lir\Kit\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Support\ThemeColor;

/**
 * Peringatan ke pemilik akun bahwa akunnya baru dipakai masuk setelah lama tidak dipakai, atau dari perangkat baru.
 */
class LoginNoticeNotification extends Notification
{
    public function __construct(
        private string $name,
        /** Berapa hari akun tidak dipakai; null bila bukan alasannya. */
        private ?int $idleDays,
        private bool $newDevice,
        private string $device,
        private string $ip,
        private string $loggedInAt,
        /** Halaman lupa kata sandi; null bila aplikasi tidak punya. */
        private ?string $resetUrl = null,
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
        $reasons = array_filter([
            $this->idleDays !== null ? __('Akun ini tidak dipakai masuk selama :hari hari sebelumnya.', ['hari' => $this->idleDays]) : null,
            $this->newDevice ? __('Perangkat ini belum pernah dipakai masuk ke akun Anda.') : null,
        ]);
        $lines = [
            __('Halo :nama,', ['nama' => $this->name]),
            __('Akun Anda di :app baru saja dipakai masuk pada :waktu dari :device (:ip).', ['app' => $app, 'waktu' => $this->loggedInAt, 'device' => $this->device, 'ip' => $this->ip]),
            implode(' ', $reasons),
            $this->resetUrl
                ? __('Bila itu Anda, abaikan email ini. Bila bukan, segera atur ulang kata sandi lewat tombol di bawah dan hubungi admin :app.', ['app' => $app])
                : __('Bila itu Anda, abaikan email ini. Bila bukan, segera hubungi admin :app agar akun Anda diamankan.', ['app' => $app]),
        ];
        $accent = app(DesignSettings::class)->mailAccent();

        $data = [
            'subject' => __('Akun :app Anda baru saja dipakai masuk', ['app' => $app]),
            'title' => __('Ada yang masuk ke akun Anda'),
            'body' => implode("\n\n", $lines),
            'code' => null,
            'action' => $this->resetUrl ? ['label' => __('Bukan saya, atur ulang kata sandi'), 'url' => $this->resetUrl, 'text' => ThemeColor::textOn($accent)] : null,
            'accent' => $accent,
            'app' => $app,
        ];

        return (new MailMessage)->subject($data['subject'])->view(['lir-kit::mail.system', 'lir-kit::mail.system-text'], $data);
    }
}
