<?php

namespace Lir\Kit\Services\Integrations;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kirim pesan ke Telegram lewat bot yang diisi di Pengaturan > Integrasi > Telegram. Alamat tujuan tetap
 * api.telegram.org; token ada di alamat panggilan, jadi galat jaringan tidak pernah diteruskan apa adanya.
 */
class Telegram
{
    private const TIMEOUT = 10;

    public function __construct(private IntegrationSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->enabled('telegram');
    }

    /**
     * Kirim teks ke $chatId, atau ke chat bawaan yang diisi di pengaturan.
     *
     * @return array{ok: bool, message: string}
     */
    public function send(string $message, ?string $chatId = null): array
    {
        $config = $this->settings->section('telegram');
        $chat = trim((string) ($chatId ?: $config['chat_id']));

        if (! $config['enabled']) {
            return ['ok' => false, 'message' => __('Integrasi Telegram belum diaktifkan.')];
        }

        if ($config['bot_token'] === '' || $chat === '') {
            return ['ok' => false, 'message' => __('Token bot dan Chat ID wajib diisi.')];
        }

        $text = $this->settings->compose('telegram', $message);
        $reply = $this->call($config['bot_token'], 'sendMessage', ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => true]);

        return $reply['ok'] ? ['ok' => true, 'message' => __('Pesan Telegram terkirim.')] : $reply;
    }

    /**
     * Memeriksa token (getMe) dan mengembalikan nama bot bila benar.
     *
     * @return array{ok: bool, message: string, username?: string}
     */
    public function check(?string $token = null): array
    {
        $token = $token ?: $this->settings->section('telegram')['bot_token'];

        if ($token === '') {
            return ['ok' => false, 'message' => __('Token bot belum diisi.')];
        }

        $reply = $this->call($token, 'getMe');

        return $reply['ok']
            ? ['ok' => true, 'message' => __('Token benar. Bot: @:name.', ['name' => $reply['result']['username'] ?? '?']), 'username' => (string) ($reply['result']['username'] ?? '')]
            : ['ok' => false, 'message' => $reply['message']];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, message: string, result?: array<string, mixed>}
     */
    private function call(string $token, string $method, array $payload = []): array
    {
        if (preg_match('/^\d{5,}:[A-Za-z0-9_-]{20,}$/', $token) !== 1) {
            return ['ok' => false, 'message' => __('Format token bot tidak dikenali (contoh 123456789:ABC...).')];
        }

        try {
            $response = Http::withHeaders(['User-Agent' => 'lir-kit'])->withoutRedirecting()->connectTimeout(self::TIMEOUT)->timeout(self::TIMEOUT)
                ->post("https://api.telegram.org/bot{$token}/{$method}", $payload);
        } catch (Throwable) {
            return ['ok' => false, 'message' => __('Telegram tidak dapat dihubungi.')];
        }

        if ($response->json('ok') === true) {
            return ['ok' => true, 'message' => '', 'result' => (array) $response->json('result', [])];
        }

        return ['ok' => false, 'message' => (string) ($response->json('description') ?: __('Telegram menolak (status :status).', ['status' => $response->status()]))];
    }
}
