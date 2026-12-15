<?php

namespace App\Services\Helpdesk;

use App\Events\Helpdesk\PercakapanBerubah;
use App\Models\CoreNotification;
use App\Models\Helpdesk\Percakapan;
use App\Models\Helpdesk\Pesan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Notifications\SystemNotificationService;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HelpdeskService
{
    private const DIREKTORI = 'iam/helpdesk';

    /** Jumlah pesan terbaru yang ditampilkan dalam satu percakapan. */
    private const BATAS_PESAN = 200;

    private const ENTITAS = 'helpdesk_percakapan';

    private const IZIN_BALAS = 'iam.helpdesk.manage';

    public function __construct(
        private readonly FileStorageService $files,
        private readonly SystemNotificationService $notifikasi,
    ) {}

    public function labelBalasan(): string
    {
        return (string) SystemSetting::get('helpdesk_label_balasan', config('app.name'));
    }

    public function kirim(Percakapan $percakapan, User $pengirim, bool $balasan, ?string $isi, ?UploadedFile $lampiran): Pesan
    {
        $data = ['pengirim_id' => $pengirim->id, 'is_balasan' => $balasan, 'isi' => $isi];
        if ($lampiran) {
            $data += [
                'lampiran_path' => $this->files->store($lampiran, self::DIREKTORI, private: true),
                'lampiran_nama' => mb_substr($lampiran->getClientOriginalName(), -200),
                'lampiran_mime' => $lampiran->getMimeType(),
                'lampiran_ukuran' => $lampiran->getSize(),
            ];
        }

        $pesan = DB::transaction(function () use ($percakapan, $data): Pesan {
            $pesan = $percakapan->pesan()->create($data);
            $percakapan->update(['pesan_terakhir_at' => $pesan->created_at]);

            return $pesan;
        });

        // Notifikasi tidak boleh menggagalkan pengiriman pesan.
        try {
            $this->beriTahu($percakapan, $pesan, $pengirim);
        } catch (\Throwable $e) {
            Log::warning('Notifikasi chat pengaduan gagal: '.$e->getMessage());
        }
        $this->siarkan($percakapan);

        return $pesan;
    }

    /**
     * Waktu terakhir berubah saat pesan baru masuk ke notifikasi yang belum dibaca, walau jumlahnya tetap.
     *
     * @return array{notifikasi_belum_dibaca: int, notifikasi_terakhir_at: string|null}
     */
    public function ringkasanNotifikasi(User $user): array
    {
        $query = CoreNotification::where('user_id', $user->id)->where('entity_type', self::ENTITAS)->where('is_read', false);

        return ['notifikasi_belum_dibaca' => (clone $query)->count(), 'notifikasi_terakhir_at' => $query->max('created_at')];
    }

    /** Balasan diberitahukan ke pemilik percakapan; pengaduan ke semua petugas yang berizin membalas. */
    private function beriTahu(Percakapan $percakapan, Pesan $pesan, User $pengirim): void
    {
        $penerima = $pesan->is_balasan
            ? User::whereKey($percakapan->user_id)->get()
            : User::where('is_active', true)->whereKeyNot($pengirim->id)
                ->whereHas('roles.permissions', fn ($q) => $q->where('slug', self::IZIN_BALAS))->get();

        $data = [
            'type' => 'helpdesk_pesan',
            'title' => 'Pesan baru dari '.($pesan->is_balasan ? $this->labelBalasan() : $pengirim->name),
            'message' => mb_substr($pesan->isi ?: 'Mengirim lampiran: '.$pesan->lampiran_nama, 0, 150),
            'url' => $pesan->is_balasan ? '/dashboard?chat=1' : '/admin/helpdesk?percakapan='.$percakapan->id,
            'entity_type' => self::ENTITAS,
            'entity_id' => $percakapan->id,
            'email' => false,
        ];

        foreach ($penerima as $user) {
            // Satu notifikasi belum dibaca per percakapan agar lonceng tidak dibanjiri.
            $lama = CoreNotification::where('user_id', $user->id)->where('entity_type', self::ENTITAS)
                ->where('entity_id', $percakapan->id)->where('is_read', false)->first();
            if ($lama) {
                $lama->forceFill(['title' => $data['title'], 'message' => $data['message'], 'created_at' => now()])->save();
            } else {
                $this->notifikasi->create($user, $data + ['dedup_key' => 'helpdesk:'.$pesan->id]);
            }
        }
    }

    /**
     * Pesan terbaru (urut lama ke baru). Identitas admin pembalas hanya dibuka untuk petugas.
     *
     * @return list<array<string, mixed>>
     */
    public function daftarPesan(Percakapan $percakapan, bool $untukPetugas): array
    {
        $label = $this->labelBalasan();

        return $percakapan->pesan()->with('pengirim')->latest('id')->limit(self::BATAS_PESAN)->get()
            ->reverse()->values()
            ->map(fn (Pesan $p): array => $this->format($p, $label, $untukPetugas))
            ->all();
    }

    /** @return array<string, mixed> */
    public function format(Pesan $pesan, string $label, bool $untukPetugas): array
    {
        $petugas = $untukPetugas ? $pesan->pengirim?->name : null;

        return [
            'id' => $pesan->id,
            'isi' => $pesan->isi,
            'is_balasan' => $pesan->is_balasan,
            'pengirim' => $pesan->is_balasan ? $label.($petugas ? " ({$petugas})" : '') : $pesan->pengirim?->name,
            'lampiran' => $this->formatLampiran($pesan),
            'status' => $pesan->dibaca_at ? 'dibaca' : ($pesan->diterima_at ? 'diterima' : 'terkirim'),
            'dikirim_at' => $pesan->created_at?->toIso8601String(),
        ];
    }

    /** Tandai pesan dari lawan bicara sebagai sudah dibaca. */
    public function tandaiDibaca(Percakapan $percakapan, bool $balasan, User $pembaca): void
    {
        CoreNotification::where('user_id', $pembaca->id)->where('entity_type', self::ENTITAS)
            ->where('entity_id', $percakapan->id)->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        $diterima = $this->terimaPesan($percakapan->pesan()->where('is_balasan', $balasan));
        $dibaca = $percakapan->pesan()->where('is_balasan', $balasan)->whereNull('dibaca_at')->update(['dibaca_at' => now()]);
        // Hanya saat ada yang berubah, agar klien tidak saling memicu muat ulang.
        if ($diterima + $dibaca > 0) {
            $this->siarkan($percakapan);
        }
    }

    /** Aplikasi pengguna sedang terbuka: pesan yang ditujukan kepadanya dianggap sudah diterima. */
    public function tandaiDiterima(User $penerima): void
    {
        $milikSendiri = Percakapan::where('user_id', $penerima->id)->select('id');
        $tertunda = Pesan::whereNull('diterima_at')->where(function ($q) use ($penerima, $milikSendiri): void {
            $q->where(fn ($balasan) => $balasan->where('is_balasan', true)->whereIn('percakapan_id', clone $milikSendiri));
            if ($penerima->hasPermission(self::IZIN_BALAS)) {
                $q->orWhere(fn ($masuk) => $masuk->where('is_balasan', false)->whereNotIn('percakapan_id', clone $milikSendiri));
            }
        });

        $percakapan = (clone $tertunda)->distinct()->pluck('percakapan_id');
        if ($percakapan->isEmpty()) {
            return;
        }
        $this->terimaPesan($tertunda);
        Percakapan::whereIn('id', $percakapan)->get()->each(fn (Percakapan $p) => $this->siarkan($p));
    }

    private function terimaPesan(mixed $query): int
    {
        return $query->whereNull('diterima_at')->update(['diterima_at' => now()]);
    }

    /** Server realtime yang mati tidak boleh menggagalkan chat; klien tetap memuat berkala. */
    private function siarkan(Percakapan $percakapan): void
    {
        try {
            PercakapanBerubah::dispatch($percakapan);
        } catch (\Throwable $e) {
            Log::warning('Siaran realtime chat gagal: '.$e->getMessage());
        }
    }

    /** Hapus berkas yang melewati masa simpan; baris pesannya dipertahankan. */
    public function bersihkanLampiran(): int
    {
        $jumlah = 0;
        Pesan::whereNotNull('lampiran_path')
            ->where('created_at', '<=', $this->batasSimpan())
            ->chunkById(200, function ($pesan) use (&$jumlah): void {
                foreach ($pesan as $p) {
                    $this->files->delete($p->lampiran_path, private: true);
                    $p->update(['lampiran_path' => null, 'lampiran_dihapus_at' => now()]);
                    $jumlah++;
                }
            });

        return $jumlah;
    }

    private function batasSimpan(): \Illuminate\Support\Carbon
    {
        return now()->subDays(config('helpdesk.retensi_lampiran_hari'));
    }

    /** @return array<string, mixed>|null */
    private function formatLampiran(Pesan $pesan): ?array
    {
        if (! $pesan->lampiran_nama) {
            return null;
        }
        // Kedaluwarsa dicek juga di sini agar tetap berlaku bila penjadwal belum berjalan.
        $kedaluwarsa = ! $pesan->lampiran_path || $pesan->created_at <= $this->batasSimpan();

        return [
            'nama' => $pesan->lampiran_nama,
            'ukuran' => $pesan->lampiran_ukuran,
            'is_gambar' => str_starts_with((string) $pesan->lampiran_mime, 'image/'),
            'kedaluwarsa' => $kedaluwarsa,
            'url' => $kedaluwarsa ? null : $this->files->url($pesan->lampiran_path),
        ];
    }
}
