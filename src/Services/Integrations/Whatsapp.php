<?php

namespace Lir\Kit\Services\Integrations;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Services\Webhooks;
use Throwable;

/**
 * Kirim pesan WhatsApp lewat gateway yang dipilih di Pengaturan > Integrasi > WhatsApp: Fonnte, WhatsApp Cloud API
 * (Meta), atau gateway sendiri lewat HTTPS (alamatnya diperiksa seperti webhook: hanya alamat publik). Tujuannya
 * tidak pernah ditulis ke log; galat jaringan tidak membawa token.
 */
class Whatsapp
{
    private const TIMEOUT = 10;

    public function __construct(private IntegrationSettings $settings, private Webhooks $webhooks) {}

    public function enabled(): bool
    {
        return $this->settings->enabled('whatsapp');
    }

    /**
     * Kirim satu pesan teks. Nomor Indonesia ditulis bebas (0812..., +62812..., 62812...).
     *
     * @return array{ok: bool, message: string}
     */
    public function send(string $to, string $message): array
    {
        $config = $this->settings->section('whatsapp');
        $number = self::normalize($to);

        if (! $config['enabled']) {
            return $this->fail(__('Integrasi WhatsApp belum diaktifkan.'));
        }

        if ($number === null) {
            return $this->fail(__('Nomor tujuan tidak valid.'));
        }

        if ($config['token'] === '') {
            return $this->fail(__('Token WhatsApp belum diisi.'));
        }

        $message = $this->settings->compose('whatsapp', $message);

        try {
            return match ($config['provider']) {
                'meta' => $this->viaMeta($config, $number, $message),
                'custom' => $this->viaCustom($config, $number, $message),
                default => $this->viaFonnte($config, $number, $message),
            };
        } catch (Throwable) {
            return $this->fail(__('Gateway WhatsApp tidak dapat dihubungi.'));
        }
    }

    /**
     * "0812-3456-7890", "+62 812 3456 7890", atau "62812..." menjadi "628123456789"; null bila bukan nomor telepon.
     */
    public static function normalize(string $number): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $number);

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return preg_match('/^[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{ok: bool, message: string}
     */
    private function viaFonnte(array $config, string $number, string $message): array
    {
        $response = $this->client()->withHeaders(['Authorization' => $config['token']])
            ->asForm()->post('https://api.fonnte.com/send', ['target' => $number, 'message' => $message, 'countryCode' => '62']);

        $ok = $response->successful() && ($response->json('status') === true);

        return $ok ? $this->done() : $this->fail((string) ($response->json('reason') ?: __('Gateway menolak pesan (status :status).', ['status' => $response->status()])));
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{ok: bool, message: string}
     */
    private function viaMeta(array $config, string $number, string $message): array
    {
        if (preg_match('/^\d{5,25}$/', (string) $config['phone_id']) !== 1) {
            return $this->fail(__('Phone number ID belum diisi.'));
        }

        $response = $this->client()->withToken($config['token'])
            ->post('https://graph.facebook.com/v21.0/'.$config['phone_id'].'/messages', [
                'messaging_product' => 'whatsapp', 'to' => $number, 'type' => 'text', 'text' => ['body' => $message],
            ]);

        return $response->successful() ? $this->done() : $this->fail((string) ($response->json('error.message') ?: __('Gateway menolak pesan (status :status).', ['status' => $response->status()])));
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{ok: bool, message: string}
     */
    private function viaCustom(array $config, string $number, string $message): array
    {
        $guard = $this->webhooks->guard((string) $config['url']);

        if ($guard['error'] !== null || ! str_starts_with(strtolower((string) $config['url']), 'https://')) {
            return $this->fail($guard['error'] ?? __('Alamat gateway harus diawali https://.'));
        }

        $response = $this->client()->withToken($config['token'])->withOptions($guard['options'])
            ->post((string) $config['url'], ['to' => $number, 'message' => $message, 'sender' => $config['sender'] ?: null]);

        return $response->successful() ? $this->done() : $this->fail(__('Gateway menolak pesan (status :status).', ['status' => $response->status()]));
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'lir-kit'])->withoutRedirecting()->connectTimeout(self::TIMEOUT)->timeout(self::TIMEOUT);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function done(): array
    {
        return ['ok' => true, 'message' => __('Pesan WhatsApp terkirim ke gateway.')];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}
