<?php

namespace Lir\Kit\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lir\Kit\Services\DesignSettings;
use Lir\Kit\Support\ThemeColor;

/**
 * Pemberitahuan ke alamat email lama bahwa email akun diganti, agar pemiliknya tahu bila bukan dia yang menggantinya.
 */
class EmailChangedNotification extends Notification
{
    public function __construct(
        private string $name,
        private string $newEmail,
        /** Nama admin yang mengganti; kosong bila orangnya sendiri. */
        private ?string $changedBy,
        private string $changedAt,
        /** Tautan untuk membatalkan penggantian (penggantian oleh orangnya sendiri). */
        private ?string $revertUrl = null,
        private ?string $revertUntil = null,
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
        $lines = [
            __('Halo :nama,', ['nama' => $this->name]),
            $this->changedBy
                ? __(':admin mengganti email akun Anda di :app menjadi :email pada :waktu.', ['admin' => $this->changedBy, 'app' => $app, 'email' => self::mask($this->newEmail), 'waktu' => $this->changedAt])
                : __('Email akun Anda di :app diganti menjadi :email pada :waktu.', ['app' => $app, 'email' => self::mask($this->newEmail), 'waktu' => $this->changedAt]),
            __('Mulai sekarang email ini tidak lagi dipakai untuk masuk atau menerima pemberitahuan akun.'),
            $this->revertUrl
                ? __('Bila bukan Anda yang menggantinya, tekan tombol di bawah sampai :waktu: email ini dipulihkan dan semua yang sedang masuk ke akun Anda dikeluarkan. Setelah itu segera ganti kata sandi.', ['waktu' => $this->revertUntil])
                : __('Bila bukan Anda yang memintanya, segera hubungi admin :app agar akun Anda diamankan.', ['app' => $app]),
        ];
        $accent = app(DesignSettings::class)->mailAccent();

        $data = [
            'subject' => __('Email akun :app diganti', ['app' => $app]),
            'title' => __('Email akun diganti'),
            'body' => implode("\n\n", $lines),
            'code' => null,
            'action' => $this->revertUrl ? ['label' => __('Bukan saya, batalkan penggantian'), 'url' => $this->revertUrl, 'text' => ThemeColor::textOn($accent)] : null,
            'accent' => $accent,
            'app' => $app,
        ];

        return (new MailMessage)->subject($data['subject'])->view(['lir-kit::mail.system', 'lir-kit::mail.system-text'], $data);
    }

    /**
     * Alamat baru disamarkan (b***@contoh.co.id): cukup untuk dikenali pemiliknya, tidak membocorkan alamat lengkap.
     */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***'.($domain !== '' ? '@'.$domain : '');
    }
}
