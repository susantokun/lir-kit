<?php

namespace Lir\Kit\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Lir\Kit\Models\WebhookDelivery;
use Lir\Kit\Services\Webhooks;

/**
 * Mengirim satu pengiriman webhook. Panggilan gagal dicoba lagi nanti, total lima kali; job tidak pernah gagal, jadi
 * hasilnya dibaca di pengirimannya.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const WAITS = [60, 300, 1800, 7200];

    public int $tries = 5;

    public function __construct(public int $deliveryId) {}

    public function handle(Webhooks $webhooks): void
    {
        $delivery = WebhookDelivery::query()->with('webhook')->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== WebhookDelivery::PENDING) {
            return;
        }

        if (! Webhooks::enabled() || ! $delivery->webhook->is_active) {
            $delivery->update(['status' => WebhookDelivery::FAILED, 'error' => __('Webhook dimatikan.')]);

            return;
        }

        if ($webhooks->send($delivery)) {
            return;
        }

        $wait = self::WAITS[$delivery->attempts - 1] ?? null;

        // Tanpa queue sungguhan tidak ada tempat menunggu.
        if ($wait === null || $this->job === null || $this->job->getConnectionName() === 'sync') {
            $delivery->update(['status' => WebhookDelivery::FAILED]);

            return;
        }

        $this->release($wait);
    }
}
