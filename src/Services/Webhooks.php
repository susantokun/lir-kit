<?php

namespace Lir\Kit\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lir\Kit\Features;
use Lir\Kit\Jobs\DeliverWebhook;
use Lir\Kit\Models\Webhook;
use Lir\Kit\Models\WebhookDelivery;
use Lir\Kit\Support\UserPublicId;
use Throwable;

/**
 * Mengabari aplikasi lain tentang yang terjadi di sini. Tiap panggilan ditandatangani dengan secret webhook-nya:
 * `X-Lir-Signature: t=<time>,v1=<HMAC-SHA256 of "time.body">`. Hanya alamat https publik yang dipanggil, redirect
 * tidak diikuti, dan isi balasan tidak pernah disimpan.
 */
class Webhooks
{
    public const TEST_EVENT = 'webhook.test';

    /** Jumlah pengiriman yang disimpan per webhook; yang lebih lama dihapus. */
    private const HISTORY = 100;

    private const TIMEOUT = 5;

    /**
     * Menyala bersama bagian integrasi (features.integrations); siapa yang boleh memakainya diatur lewat hak di tiap perusahaan.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::INTEGRATIONS);
    }

    public static function secret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    /**
     * Yang bisa didengarkan webhook: event milik kit dan milik aplikasi (config 'lir-kit.webhooks.events').
     *
     * @return array<string, string> event => label
     */
    public function events(): array
    {
        $kit = Features::enabled(Features::ACCESS) ? [
            'user.created' => __('Pengguna ditambahkan'),
            'user.updated' => __('Pengguna diubah'),
            'user.deleted' => __('Pengguna dihapus atau dikeluarkan'),
        ] : [];

        return $kit + (array) config('lir-kit.webhooks.events', []);
    }

    /**
     * Memasukkan event ke antrean untuk setiap webhook aktif milik perusahaan yang mendengarkannya.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatch(string $event, array $data, ?int $tenantId = null): void
    {
        if (! self::enabled()) {
            return;
        }

        Webhook::query()
            ->where('tenant_id', $tenantId === null ? ApiTokens::scope() : (string) $tenantId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Webhook $webhook) => in_array($event, $webhook->events, true))
            ->each(function (Webhook $webhook) use ($event, $data) {
                $delivery = $this->record($webhook, $event, $data);
                $pending = DeliverWebhook::dispatch((int) $delivery->getKey())->onQueue(config('lir-kit.webhooks.queue'))->afterCommit();

                // Tanpa queue sungguhan, panggilan menunggu sampai orangnya sudah menerima jawaban.
                if (config('queue.default') === 'sync') {
                    $pending->afterResponse();
                }
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(Webhook $webhook, string $event, array $data): WebhookDelivery
    {
        $delivery = new WebhookDelivery(['webhook_id' => $webhook->getKey(), 'event' => $event, 'status' => WebhookDelivery::PENDING, 'attempts' => 0]);
        $delivery->setAttribute('ulid', strtolower((string) Str::ulid()));
        $delivery->payload = (string) json_encode(
            ['id' => $delivery->getAttribute('ulid'), 'event' => $event, 'created_at' => now()->toIso8601String(), 'data' => $data],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        $delivery->save();

        $oldest = $webhook->deliveries()->latest('id')->skip(self::HISTORY - 1)->value('id');

        if ($oldest !== null) {
            $webhook->deliveries()->where('id', '<', $oldest)->delete();
        }

        return $delivery;
    }

    /**
     * Satu panggilan, hasilnya ditulis di pengirimannya. Status tetap pending agar pemanggil yang menentukan ada percobaan lagi atau tidak.
     */
    public function send(WebhookDelivery $delivery): bool
    {
        $webhook = $delivery->webhook;
        $delivery->attempts++;
        $delivery->response_code = null;
        ['error' => $delivery->error, 'ip' => $ip] = $this->inspect($webhook->url);

        if ($delivery->error === null) {
            try {
                $timestamp = now()->getTimestamp();
                $response = Http::withHeaders([
                    'User-Agent' => 'lir-kit-webhook',
                    'X-Lir-Event' => $delivery->event,
                    'X-Lir-Delivery' => (string) $delivery->getAttribute('ulid'),
                    'X-Lir-Signature' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$delivery->payload}", $webhook->secret),
                ])
                    ->withOptions($this->pinned($webhook->url, $ip))
                    ->withoutRedirecting()
                    ->connectTimeout(self::TIMEOUT)
                    ->timeout(self::TIMEOUT)
                    ->withBody($delivery->payload, 'application/json')
                    ->post($webhook->url);

                $delivery->response_code = $response->status();
                $delivery->error = $response->successful() ? null : __('Dijawab dengan status :status.', ['status' => $response->status()]);
            } catch (Throwable) {
                $delivery->error = __('Alamat tidak dapat dihubungi.');
            }
        }

        if ($delivery->error === null) {
            $delivery->status = WebhookDelivery::DELIVERED;
            $delivery->delivered_at = now();
        }

        $delivery->save();

        return $delivery->error === null;
    }

    /**
     * Alasan alamat ini tidak boleh dipanggil; null bila boleh.
     */
    public function refusal(string $url): ?string
    {
        return $this->inspect($url)['error'];
    }

    /**
     * Pemeriksaan untuk panggilan keluar lain ke alamat yang diisi pengguna: alasan penolakan (null bila boleh) dan opsi
     * Http yang mengunci sambungan ke alamat yang baru diperiksa.
     *
     * @return array{error: ?string, options: array<string, mixed>}
     */
    public function guard(string $url): array
    {
        ['error' => $error, 'ip' => $ip] = $this->inspect($url);

        return ['error' => $error, 'options' => $error === null ? $this->pinned($url, $ip) : []];
    }

    /**
     * Alasan alamat ini tidak boleh dipanggil, atau kalau boleh, alamat IP yang baru saja ditemukan untuk namanya, yang
     * wajib dipakai panggilan (null bila tidak perlu dikunci: berupa angka, atau alamat privat diizinkan).
     *
     * @return array{error: ?string, ip: ?string}
     */
    private function inspect(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $private = $this->allowsPrivate();

        if (! is_array($parts) || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return ['error' => __('Alamat webhook tidak valid.'), 'ip' => null];
        }

        if ($scheme !== 'https' && ! ($private && $scheme === 'http')) {
            return ['error' => __('Alamat webhook harus diawali https://.'), 'ip' => null];
        }

        if ($private) {
            return ['error' => null, 'ip' => null];
        }

        $host = trim((string) $parts['host'], '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->lookup($host);
        $public = array_filter($addresses, fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false);

        if ($addresses === [] || count($public) !== count($addresses)) {
            return ['error' => __('Alamat webhook harus beralamat publik.'), 'ip' => null];
        }

        return ['error' => null, 'ip' => $host === $addresses[0] ? null : $addresses[0]];
    }

    /**
     * Isi webhook atau API tentang seseorang.
     *
     * @return array<string, mixed>
     */
    public static function userData(Model $user): array
    {
        $publicIds = app(UserPublicId::class);

        return [
            'id' => $publicIds->enabled() ? $publicIds->of($user) : $user->getKey(),
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'status' => $user->getAttribute('status'),
        ];
    }

    private function allowsPrivate(): bool
    {
        return filter_var(config('lir-kit.webhooks.allow_private', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * Alamat IPv4 sebuah nama, sesuai jawaban name server saat ini.
     *
     * @return list<string>
     */
    protected function lookup(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }

    /**
     * Menyambung ke alamat yang sudah diperiksa, bukan ke jawaban kedua name server: nama yang menjawab berbeda sesaat
     * kemudian (DNS rebinding) tidak mendapat apa-apa.
     *
     * @return array<string, mixed>
     */
    private function pinned(string $url, ?string $ip): array
    {
        if ($ip === null || ! defined('CURLOPT_RESOLVE')) {
            return [];
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = parse_url($url, PHP_URL_PORT) ?: 443;

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]];
    }
}
