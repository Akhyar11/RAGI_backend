<?php

namespace App\Http\Controllers\API\Helpdesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Helpdesk\KirimPesanRequest;
use App\Models\Helpdesk\Percakapan;
use App\Services\AuditLogService;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat pengaduan: pengguna hanya mengakses percakapannya sendiri; portal petugas dijaga permission.
 */
class HelpdeskController extends Controller
{
    private const IZIN_LIHAT = 'iam.helpdesk.read';

    private const IZIN_BALAS = 'iam.helpdesk.manage';

    public function __construct(private readonly HelpdeskService $service) {}

    public function ringkasan(Request $request): JsonResponse
    {
        $this->service->tandaiDiterima($request->user());
        $percakapan = Percakapan::where('user_id', $request->user()->id)->first();

        return $this->sukses('Ringkasan chat berhasil diambil.', [
            'saluran_pengguna' => 'helpdesk.pengguna.'.$request->user()->id,
            'label_balasan' => $this->service->labelBalasan(),
            'belum_dibaca' => $percakapan ? $percakapan->pesan()->where('is_balasan', true)->whereNull('dibaca_at')->count() : 0,
            ...$this->service->ringkasanNotifikasi($request->user()),
            'retensi_lampiran_hari' => config('helpdesk.retensi_lampiran_hari'),
            'maks_lampiran_kb' => config('helpdesk.maks_lampiran_kb'),
            'tipe_lampiran' => config('helpdesk.tipe_lampiran'),
        ]);
    }

    public function percakapanSaya(Request $request): JsonResponse
    {
        $percakapan = Percakapan::where('user_id', $request->user()->id)->first();
        if (! $percakapan) {
            return $this->sukses('Belum ada percakapan.', []);
        }
        $this->service->tandaiDibaca($percakapan, balasan: true, pembaca: $request->user());

        return $this->sukses('Percakapan berhasil diambil.', $this->service->daftarPesan($percakapan, untukPetugas: false));
    }

    public function kirimSaya(KirimPesanRequest $request): JsonResponse
    {
        $percakapan = Percakapan::firstOrCreate(['user_id' => $request->user()->id]);
        $pesan = $this->service->kirim($percakapan, $request->user(), false, $request->validated('isi'), $request->file('lampiran'));
        $this->catat($request, $pesan->id);

        return $this->sukses('Pesan terkirim.', $this->service->format($pesan, $this->service->labelBalasan(), false), 201);
    }

    public function index(Request $request): JsonResponse
    {
        if ($ditolak = $this->tolakTanpa($request, self::IZIN_LIHAT)) {
            return $ditolak;
        }
        $filter = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:belum_dibaca'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $belumDibaca = fn ($q) => $q->where('is_balasan', false)->whereNull('dibaca_at');
        $data = Percakapan::with(['user', 'pesanTerakhir'])
            ->withCount(['pesan as belum_dibaca' => $belumDibaca])
            ->when($filter['search'] ?? null, fn ($q, $s) => $q->whereHas('user', fn ($u) => $u->where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->when($filter['status'] ?? null, fn ($q) => $q->whereHas('pesan', $belumDibaca))
            ->orderBy('pesan_terakhir_at', $filter['sort_order'] ?? 'desc')
            ->paginate($filter['per_page'] ?? 15);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar percakapan berhasil diambil.',
            'data' => collect($data->items())->map(fn (Percakapan $p): array => $this->ringkas($p))->all(),
            'meta' => [
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'total' => $data->total(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($ditolak = $this->tolakTanpa($request, self::IZIN_LIHAT)) {
            return $ditolak;
        }
        $percakapan = Percakapan::findOrFail($id);
        // Petugas yang hanya boleh melihat tidak mengubah status belum dibaca.
        if ($request->user()->hasPermission(self::IZIN_BALAS)) {
            $this->service->tandaiDibaca($percakapan, balasan: false, pembaca: $request->user());
        }

        return $this->sukses('Percakapan berhasil diambil.', $this->service->daftarPesan($percakapan, untukPetugas: true));
    }

    public function balas(KirimPesanRequest $request, int $id): JsonResponse
    {
        if ($ditolak = $this->tolakTanpa($request, self::IZIN_BALAS)) {
            return $ditolak;
        }
        $pesan = $this->service->kirim(Percakapan::findOrFail($id), $request->user(), true, $request->validated('isi'), $request->file('lampiran'));
        $this->catat($request, $pesan->id);

        return $this->sukses('Balasan terkirim.', $this->service->format($pesan, $this->service->labelBalasan(), true), 201);
    }

    /** @return array<string, mixed> */
    private function ringkas(Percakapan $p): array
    {
        $terakhir = $p->pesanTerakhir;

        return [
            'id' => $p->id,
            'pengguna' => ['id' => $p->user_id, 'nama' => $p->user?->name, 'username' => $p->user?->username, 'email' => $p->user?->email],
            'cuplikan' => $terakhir?->isi ? mb_substr($terakhir->isi, 0, 80) : $terakhir?->lampiran_nama,
            'belum_dibaca' => (int) $p->belum_dibaca,
            'pesan_terakhir_at' => $p->pesan_terakhir_at?->toIso8601String(),
        ];
    }

    /** Jejak audit tanpa isi pesan agar percakapan tidak tersalin ke log. */
    private function catat(Request $request, int $pesanId): void
    {
        try {
            AuditLogService::record('IAM', 'create', 'core_helpdesk_pesan', $pesanId, null, null, $request);
        } catch (\Throwable $e) {
            \Log::warning('Audit chat pengaduan gagal: '.$e->getMessage());
        }
    }

    private function tolakTanpa(Request $request, string $izin): ?JsonResponse
    {
        return $request->user()->hasPermission($izin)
            ? null
            : response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki akses ke Pusat Pengaduan.'], 403);
    }

    private function sukses(string $pesan, mixed $data, int $kode = 200): JsonResponse
    {
        return response()->json(['status' => 'success', 'message' => $pesan, 'data' => $data], $kode);
    }
}
