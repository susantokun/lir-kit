<?php

namespace Lir\Kit\Services\Integrations;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Lir\Kit\Events\PaymentNotificationReceived;
use Throwable;

/**
 * Payment gateway di Pengaturan > Integrasi > Pembayaran: Midtrans (Snap) dan Xendit (Invoice). Membuat tautan
 * pembayaran, menguji kunci, dan menerima kabar status lewat rute `lir-kit/payments/notify/{provider}` yang
 * diperiksa tanda tangannya (Midtrans: SHA-512 dari order, status, jumlah, dan server key; Xendit: callback token).
 * Alamat tujuan tetap milik masing-masing gateway.
 */
class Payments
{
    private const TIMEOUT = 15;

    public function __construct(private IntegrationSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->enabled('payment');
    }

    /**
     * Membuat pembayaran dan mengembalikan tautan bayarnya. `$orderId` unik per pesanan; `$options` boleh memuat
     * `description`, `customer` (name, email, phone), `return_url`, dan `expires_minutes`.
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, url?: string, token?: string, provider?: string}
     */
    public function create(string $orderId, int $amount, array $options = []): array
    {
        $config = $this->settings->section('payment');

        if (! $config['enabled'] || $config['server_key'] === '') {
            return ['ok' => false, 'message' => __('Payment gateway belum diaktifkan atau kuncinya belum diisi.')];
        }

        if ($amount < 1 || preg_match('/^[A-Za-z0-9._-]{1,50}$/', $orderId) !== 1) {
            return ['ok' => false, 'message' => __('Nomor pesanan atau jumlah tidak valid.')];
        }

        try {
            return $config['provider'] === 'xendit' ? $this->xendit($config, $orderId, $amount, $options) : $this->midtrans($config, $orderId, $amount, $options);
        } catch (Throwable) {
            return ['ok' => false, 'message' => __('Payment gateway tidak dapat dihubungi.')];
        }
    }

    /**
     * Apakah kunci diterima gateway, tanpa membuat transaksi.
     *
     * @return array{ok: bool, message: string}
     */
    public function check(?array $override = null): array
    {
        $config = array_replace($this->settings->section('payment'), array_filter($override ?? [], fn ($value) => filled($value)));

        if ($config['server_key'] === '') {
            return ['ok' => false, 'message' => __('Server key belum diisi.')];
        }

        try {
            if ($config['provider'] === 'xendit') {
                $response = $this->client($config)->get('https://api.xendit.co/balance');
                $valid = $response->successful();
            } else {
                // Order yang tidak ada dijawab 404 bila kuncinya benar, 401 bila salah.
                $response = $this->client($config)->get($this->midtransApi($config).'/v2/lir-kit-ping/status');
                $valid = $response->status() !== 401 && $response->status() !== 403 && $response->status() < 500;
            }
        } catch (Throwable) {
            return ['ok' => false, 'message' => __('Payment gateway tidak dapat dihubungi.')];
        }

        return $valid
            ? ['ok' => true, 'message' => __('Kunci diterima :provider (:mode).', ['provider' => IntegrationSettings::PAYMENT_PROVIDERS[$config['provider']] ?? $config['provider'], 'mode' => $config['sandbox'] ? 'sandbox' : 'production'])]
            : ['ok' => false, 'message' => __('Kunci ditolak gateway (status :status). Periksa kunci dan mode sandbox/production.', ['status' => $response->status()])];
    }

    /**
     * Memeriksa dan memproses kabar dari gateway. Mengembalikan false bila tanda tangannya salah atau bagian ini mati;
     * pemanggil menjawab 403/404, dan tidak ada event yang dikirim.
     */
    public function receive(string $provider, Request $request): bool
    {
        $config = $this->settings->section('payment');

        if (! $config['enabled'] || $config['provider'] !== $provider || $config['server_key'] === '') {
            return false;
        }

        $payload = (array) $request->json()->all();

        return match ($provider) {
            'midtrans' => $this->receiveMidtrans($config, $payload),
            'xendit' => $this->receiveXendit($config, $request, $payload),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $payload
     */
    private function receiveMidtrans(array $config, array $payload): bool
    {
        $order = (string) ($payload['order_id'] ?? '');
        $expected = hash('sha512', $order.($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$config['server_key']);

        if ($order === '' || ! hash_equals($expected, (string) ($payload['signature_key'] ?? ''))) {
            return false;
        }

        $status = match ((string) ($payload['transaction_status'] ?? '')) {
            'settlement' => PaymentNotificationReceived::PAID,
            'capture' => ($payload['fraud_status'] ?? 'accept') === 'accept' ? PaymentNotificationReceived::PAID : PaymentNotificationReceived::PENDING,
            'pending' => PaymentNotificationReceived::PENDING,
            'expire' => PaymentNotificationReceived::EXPIRED,
            default => PaymentNotificationReceived::FAILED,
        };

        event(new PaymentNotificationReceived('midtrans', $order, $status, isset($payload['gross_amount']) ? (int) round((float) $payload['gross_amount']) : null, $payload, $this->settings->company()?->slug));

        return true;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $payload
     */
    private function receiveXendit(array $config, Request $request, array $payload): bool
    {
        $order = (string) ($payload['external_id'] ?? '');

        if ($order === '' || $config['callback_token'] === '' || ! hash_equals($config['callback_token'], (string) $request->header('x-callback-token'))) {
            return false;
        }

        $status = match (strtoupper((string) ($payload['status'] ?? ''))) {
            'PAID', 'SETTLED' => PaymentNotificationReceived::PAID,
            'EXPIRED' => PaymentNotificationReceived::EXPIRED,
            'PENDING' => PaymentNotificationReceived::PENDING,
            default => PaymentNotificationReceived::FAILED,
        };

        event(new PaymentNotificationReceived('xendit', $order, $status, isset($payload['amount']) ? (int) round((float) $payload['amount']) : null, $payload, $this->settings->company()?->slug));

        return true;
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, url?: string, token?: string, provider?: string}
     */
    private function midtrans(array $config, string $orderId, int $amount, array $options): array
    {
        $customer = (array) ($options['customer'] ?? []);
        $body = [
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount],
            'customer_details' => array_filter(['first_name' => $customer['name'] ?? null, 'email' => $customer['email'] ?? null, 'phone' => $customer['phone'] ?? null]),
            'item_details' => [['id' => $orderId, 'price' => $amount, 'quantity' => 1, 'name' => mb_substr((string) ($options['description'] ?? 'Pembayaran '.$orderId), 0, 50)]],
        ];

        if (isset($options['return_url'])) {
            $body['callbacks'] = ['finish' => (string) $options['return_url']];
        }

        if (isset($options['expires_minutes'])) {
            $body['expiry'] = ['unit' => 'minutes', 'duration' => max(1, (int) $options['expires_minutes'])];
        }

        $response = $this->client($config)->post($config['sandbox'] ? 'https://app.sandbox.midtrans.com/snap/v1/transactions' : 'https://app.midtrans.com/snap/v1/transactions', $body);

        if (! $response->successful() || ! $response->json('redirect_url')) {
            return ['ok' => false, 'message' => (string) ($response->json('error_messages.0') ?: __('Gateway menolak pembayaran (status :status).', ['status' => $response->status()]))];
        }

        return ['ok' => true, 'message' => __('Tautan pembayaran dibuat.'), 'url' => (string) $response->json('redirect_url'), 'token' => (string) $response->json('token'), 'provider' => 'midtrans'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, url?: string, token?: string, provider?: string}
     */
    private function xendit(array $config, string $orderId, int $amount, array $options): array
    {
        $customer = (array) ($options['customer'] ?? []);
        $body = array_filter([
            'external_id' => $orderId,
            'amount' => $amount,
            'description' => (string) ($options['description'] ?? 'Pembayaran '.$orderId),
            'payer_email' => $customer['email'] ?? null,
            'success_redirect_url' => $options['return_url'] ?? null,
            'invoice_duration' => isset($options['expires_minutes']) ? max(1, (int) $options['expires_minutes']) * 60 : null,
        ], fn ($value) => $value !== null);

        $response = $this->client($config)->post('https://api.xendit.co/v2/invoices', $body);

        if (! $response->successful() || ! $response->json('invoice_url')) {
            return ['ok' => false, 'message' => (string) ($response->json('message') ?: __('Gateway menolak pembayaran (status :status).', ['status' => $response->status()]))];
        }

        return ['ok' => true, 'message' => __('Tautan pembayaran dibuat.'), 'url' => (string) $response->json('invoice_url'), 'token' => (string) $response->json('id'), 'provider' => 'xendit'];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function client(array $config): PendingRequest
    {
        return Http::withBasicAuth((string) $config['server_key'], '')->acceptJson()->withHeaders(['User-Agent' => 'lir-kit'])
            ->withoutRedirecting()->connectTimeout(self::TIMEOUT)->timeout(self::TIMEOUT);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function midtransApi(array $config): string
    {
        return $config['sandbox'] ? 'https://api.sandbox.midtrans.com' : 'https://api.midtrans.com';
    }
}
