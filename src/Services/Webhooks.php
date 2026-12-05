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
 * Tells other applications what happened here. Each call is signed with the webhook's own secret:
 * `X-Lir-Signature: t=<time>,v1=<HMAC-SHA256 of "time.body">`. Only public https addresses are called, redirects are
 * not followed, and the answer's body is never kept.
 */
class Webhooks
{
    public const TEST_EVENT = 'webhook.test';

    /** Deliveries kept per webhook; older ones are removed. */
    private const HISTORY = 100;

    private const TIMEOUT = 5;

    public static function enabled(): bool
    {
        return filter_var(config('lir-kit.webhooks.enabled', false), FILTER_VALIDATE_BOOL);
    }

    public static function secret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    /**
     * What a webhook can listen to: the kit's own events and the application's (config 'lir-kit.webhooks.events').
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
     * Queues the event for every active webhook of the company that listens to it.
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

                // Without a real queue the call waits until the person already has their answer.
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
     * One call, with its outcome written on the delivery. The status stays pending for the caller to decide whether
     * there is another try.
     */
    public function send(WebhookDelivery $delivery): bool
    {
        $webhook = $delivery->webhook;
        $delivery->attempts++;
        $delivery->response_code = null;
        $delivery->error = $this->refusal($webhook->url);

        if ($delivery->error === null) {
            try {
                $timestamp = now()->getTimestamp();
                $response = Http::withHeaders([
                    'User-Agent' => 'lir-kit-webhook',
                    'X-Lir-Event' => $delivery->event,
                    'X-Lir-Delivery' => (string) $delivery->getAttribute('ulid'),
                    'X-Lir-Signature' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$delivery->payload}", $webhook->secret),
                ])
                    ->withOptions($this->pinned($webhook->url))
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
     * Why this address may not be called; null when it may.
     */
    public function refusal(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $private = $this->allowsPrivate();

        if (! is_array($parts) || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return __('Alamat webhook tidak valid.');
        }

        if ($scheme !== 'https' && ! ($private && $scheme === 'http')) {
            return __('Alamat webhook harus diawali https://.');
        }

        if ($private) {
            return null;
        }

        $addresses = $this->addresses((string) $parts['host']);
        $public = array_filter($addresses, fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false);

        return $addresses === [] || count($public) !== count($addresses) ? __('Alamat webhook harus beralamat publik.') : null;
    }

    /**
     * What a webhook or the API says about a person.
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
     * @return list<string>
     */
    private function addresses(string $host): array
    {
        $host = trim($host, '[]');

        return filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
    }

    /**
     * Connects to the address that was just checked, so a name that answers differently a moment later gains nothing.
     *
     * @return array<string, mixed>
     */
    private function pinned(string $url): array
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if ($this->allowsPrivate() || ! defined('CURLOPT_RESOLVE') || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [];
        }

        $ip = $this->addresses($host)[0] ?? null;
        $port = parse_url($url, PHP_URL_PORT) ?: 443;

        return $ip === null ? [] : ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]];
    }
}
