<?php

namespace Lir\Kit\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Lir\Kit\Services\Realtime;

/**
 * "Ada pemberitahuan baru untukmu", dikirim ke kanal privat orang itu lewat Laravel Reverb.
 *
 * Isinya sengaja hanya kanal: teks pemberitahuan diambil lonceng dari GET /lir-kit/notifications, sehingga judul dan
 * pesan sampai dalam bahasa pembaca (bukan bahasa orang yang mengirim) dan status terbacanya tidak pernah basi.
 * Dikirim sesudah transaksi database selesai, agar penerima tidak membaca daftar sebelum notifikasinya tersimpan.
 */
class NoticeSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public string $channel) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channel)];
    }

    /**
     * Nama pendek, agar lonceng mendengarnya sebagai '.notice.sent' (tanpa nama kelas PHP).
     */
    public function broadcastAs(): string
    {
        return Realtime::EVENT;
    }
}
