<?php

namespace Lir\Kit\Events;

/**
 * Payment gateway memberi tahu status sebuah pembayaran (sudah lolos pemeriksaan tanda tangan atau token). Dengarkan
 * di aplikasi untuk menandai pesanan lunas: Event::listen(PaymentNotificationReceived::class, ...). Kabar yang sama bisa
 * datang lebih dari sekali; tangani dengan idempoten.
 */
class PaymentNotificationReceived
{
    public const PAID = 'paid';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    /**
     * @param  string  $provider  midtrans atau xendit
     * @param  string  $orderId  nomor pesanan yang Anda kirim saat membuat pembayaran
     * @param  string  $status  salah satu konstanta di atas
     * @param  array<string, mixed>  $payload  isi kabar dari gateway apa adanya
     * @param  string|null  $company  slug perusahaan pemilik pembayaran; null untuk perusahaan utama
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $orderId,
        public readonly string $status,
        public readonly ?int $amount,
        public readonly array $payload,
        public readonly ?string $company = null,
    ) {}
}
