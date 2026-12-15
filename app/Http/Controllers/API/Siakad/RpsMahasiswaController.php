<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\TahunAkademik;
use App\Services\Siakad\RpsMahasiswaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RPS (hanya baca) untuk mahasiswa yang login, berdasarkan mata kuliah pada KRS miliknya sendiri.
 */
class RpsMahasiswaController extends Controller
{
    private const PERMISSION_BACA = 'siakad.krs.read';

    public function __construct(private readonly RpsMahasiswaService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'tahun_akademik_id' => ['nullable', 'integer', 'exists:siakad_tahun_akademik,id'],
            'search' => ['nullable', 'string', 'max:150'],
            'kurikulum' => ['nullable', 'string', 'max:100'],
            'dosen' => ['nullable', 'string', 'max:150'],
            'status_rps' => ['nullable', 'in:tersedia,belum'],
            'sort_by' => ['nullable', 'in:semester,nama,kode'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if ($denied = $this->tolakTanpaAkses($request)) {
            return $denied;
        }

        $mahasiswa = $this->mahasiswaLogin($request);
        if (! $mahasiswa) {
            return $this->tidakDitemukan();
        }

        // Tanpa pilihan periode, hanya KRS semester aktif; 0 = belum ada periode aktif (daftar kosong).
        $filters['tahun_akademik_id'] ??= TahunAkademik::where('is_active', true)->value('id') ?? 0;

        $rows = $this->service->daftarMataKuliah($mahasiswa, $filters);

        $perPage = (int) ($filters['per_page'] ?? 15);
        $page = (int) ($filters['page'] ?? 1);
        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $items = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar RPS mata kuliah KRS berhasil diambil.',
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total === 0 ? null : ($page - 1) * $perPage + 1,
                'to' => $total === 0 ? null : min($page * $perPage, $total),
            ],
        ]);
    }

    public function show(Request $request, int $mataKuliahId): JsonResponse
    {
        if ($denied = $this->tolakTanpaAkses($request)) {
            return $denied;
        }

        $mahasiswa = $this->mahasiswaLogin($request);
        if (! $mahasiswa) {
            return $this->tidakDitemukan();
        }

        $detail = $this->service->detail($mahasiswa, $mataKuliahId);
        if (! $detail) {
            return response()->json([
                'status' => 'error',
                'message' => 'Mata kuliah ini tidak tercatat pada KRS Anda.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Detail RPS berhasil diambil.',
            'data' => $detail,
        ]);
    }

    /** Hak akses membaca KRS sendiri (dimiliki peran mahasiswa) menjadi syarat membuka RPS dari KRS. */
    private function tolakTanpaAkses(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if ($user && ($user->hasPermission(self::PERMISSION_BACA) || $user->isAdmin())) {
            return null;
        }

        return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki akses melihat RPS dari KRS.'], 403);
    }

    private function mahasiswaLogin(Request $request): ?Mahasiswa
    {
        $user = $request->user();

        return $user ? Mahasiswa::where('user_id', $user->id)->first() : null;
    }

    private function tidakDitemukan(): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
    }
}
