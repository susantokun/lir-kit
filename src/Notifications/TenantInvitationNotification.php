<?php

namespace Lir\Kit\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Lir\Kit\Services\DesignSettings;

/**
 * Email yang mengajak seseorang bergabung ke perusahaan.
 */
class TenantInvitationNotification extends Notification
{
    public function __construct(
        public string $url,
        private string $company,
        private ?string $inviter,
        private int $days,
        private ?string $accent = null,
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
            $this->inviter
                ? __(':inviter mengundang Anda bergabung dengan :company di :app.', ['inviter' => $this->inviter, 'company' => $this->company, 'app' => $app])
                : __('Anda diundang bergabung dengan :company di :app.', ['company' => $this->company, 'app' => $app]),
            __('Terima undangan lewat tautan ini: :url', ['url' => $this->url]),
            __('Tautan berlaku :days hari. Abaikan email ini bila Anda tidak mengenalnya.', ['days' => $this->days]),
        ];

        $data = [
            'subject' => __('Undangan ke :company', ['company' => $this->company]),
            'title' => __('Anda diundang'),
            'body' => implode("\n\n", $lines),
            'code' => null,
            'accent' => $this->accent ?? app(DesignSettings::class)->mailAccent(),
            'app' => $app,
        ];

        return (new MailMessage)->subject($data['subject'])->view(['lir-kit::mail.system', 'lir-kit::mail.system-text'], $data);
    }
}
