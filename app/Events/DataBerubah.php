<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Sinyal realtime: tabel-tabel aplikasi ini baru berubah. Halaman yang mendengarkan saluran "{aplikasi}.data" memuat ulang
 * datanya sendiri; isi data tidak ikut dikirim. Dikirim langsung (tanpa queue) oleh App\Support\Realtime.
 */
class DataBerubah implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /** @param  list<string>  $tabel */
    public function __construct(public string $aplikasi, public array $tabel) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("{$this->aplikasi}.data");
    }

    public function broadcastAs(): string
    {
        return 'data.berubah';
    }

    /** @return array{aplikasi: string, tabel: list<string>} */
    public function broadcastWith(): array
    {
        return ['aplikasi' => $this->aplikasi, 'tabel' => $this->tabel];
    }
}
