<?php

namespace Lir\Kit\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Lir\Kit\Models\Setting;
use Throwable;

/**
 * Teks email berisi kode masuk. Admin bisa mengubah subjek dan isi; yang dikosongkan memakai teks bawaan. Tata letaknya
 * (header, kotak kode, footer) tetap.
 */
class LoginCodeEmail
{
    private const KEY = 'login_code_email';

    /** Placeholder yang bisa dipakai di subjek dan isi. */
    public const PLACEHOLDERS = [
        'kode' => 'Kode masuk',
        'nama' => 'Nama penerima',
        'menit' => 'Masa berlaku kode (menit)',
        'aplikasi' => 'Nama aplikasi',
    ];

    /**
     * @return array{subject: string, body: string}
     */
    public static function defaults(): array
    {
        return [
            'subject' => __('Kode masuk {aplikasi}: {kode}'),
            'body' => __("Halo {nama},\n\nGunakan kode di bawah ini untuk masuk ke {aplikasi}. Kode berlaku {menit} menit dan hanya bisa dipakai sekali.\n\nJika bukan Anda yang meminta kode ini, abaikan email ini dan jangan bagikan kode kepada siapa pun."),
        ];
    }

    /**
     * Yang ditulis admin; string kosong bila memakai teks bawaan.
     *
     * @return array{subject: string, body: string}
     */
    public function custom(): array
    {
        $stored = Setting::read(self::KEY);

        return ['subject' => (string) ($stored['subject'] ?? ''), 'body' => (string) ($stored['body'] ?? '')];
    }

    public function save(?string $subject, ?string $body): void
    {
        if (blank($subject) && blank($body)) {
            $this->reset();

            return;
        }

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['subject' => (string) $subject, 'body' => (string) $body]]);
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    public function reset(): void
    {
        Setting::query()->whereKey(self::KEY)->delete();
        Cache::forget('lir-kit:setting:'.self::KEY);
    }

    /**
     * Subjek dan isi dengan placeholder terisi, ditambah data yang dibutuhkan layout email.
     *
     * @return array{subject: string, body: string, code: string, accent: string, app: string}
     */
    public function render(string $name, string $code, int $ttlMinutes): array
    {
        $custom = $this->custom();
        $default = self::defaults();
        $values = ['{kode}' => $code, '{nama}' => $name, '{menit}' => (string) $ttlMinutes, '{aplikasi}' => (string) config('app.name')];

        return [
            'subject' => strtr(filled($custom['subject']) ? $custom['subject'] : $default['subject'], $values),
            'body' => strtr(filled($custom['body']) ? $custom['body'] : $default['body'], $values),
            'code' => $code,
            'accent' => app(DesignSettings::class)->mailAccent(),
            'app' => (string) config('app.name'),
        ];
    }

    /**
     * Mengirim contoh dengan kode karangan, agar teksnya bisa dinilai di kotak masuk sungguhan.
     *
     * @return array{ok: bool, pesan: string}
     */
    public function sendSample(string $to): array
    {
        $data = $this->render(__('Pengguna'), '123456', (int) app(LoginMethod::class)->all()['ttl_minutes']);

        try {
            Mail::send(['html' => 'lir-kit::mail.system', 'text' => 'lir-kit::mail.system-text'], $data, fn ($mail) => $mail->to($to)->subject($data['subject']));
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => $e->getMessage()];
        }

        return ['ok' => true, 'pesan' => __('Email uji dikirim ke :email.', ['email' => $to])];
    }
}
