<?php

namespace App\Events\Spmb;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sinyal bahwa rekap CBT SPMB berubah (attempt dimulai, diselesaikan, atau dinilai).
 * Hanya membawa ID; data rekap diambil klien lewat API yang sudah memeriksa hak akses.
 */
class CbtRekapBerubah implements ShouldBroadcastNow
{
    use Dispatchable;

    public const SALURAN = 'spmb.cbt.rekap';

    public function __construct(private readonly int $attemptId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::SALURAN)];
    }

    public function broadcastAs(): string
    {
        return 'rekap.berubah';
    }

    public function broadcastWith(): array
    {
        return ['attempt_id' => $this->attemptId];
    }
}
