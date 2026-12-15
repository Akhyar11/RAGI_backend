<?php

namespace App\Events\Helpdesk;

use App\Models\Helpdesk\Percakapan;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sinyal bahwa percakapan berubah (pesan baru, diterima, dibaca). Hanya membawa ID;
 * isi pesan diambil klien lewat API yang sudah memeriksa hak akses.
 */
class PercakapanBerubah implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(private readonly Percakapan $percakapan) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('helpdesk.pengguna.'.$this->percakapan->user_id), new PrivateChannel('helpdesk.petugas')];
    }

    public function broadcastAs(): string
    {
        return 'percakapan.berubah';
    }

    public function broadcastWith(): array
    {
        return ['percakapan_id' => $this->percakapan->id];
    }
}
