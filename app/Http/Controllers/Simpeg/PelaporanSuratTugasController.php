<?php

namespace App\Http\Controllers\Simpeg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simpeg\StorePelaporanSuratTugasRequest;
use App\Http\Requests\Simpeg\UpdatePelaporanSuratTugasRequest;
use App\Http\Requests\Simpeg\VerifyPelaporanSuratTugasRequest;
use App\Models\Simpeg\SuratTugas;
use App\Services\Simpeg\PelaporanSuratTugasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PelaporanSuratTugasController extends Controller
{
    public function __construct(
        protected PelaporanSuratTugasService $service
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission('simpeg.surat_tugas.read') && ! $user->hasPermission('simpeg.surat_tugas.manage') && ! $user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat daftar pelaporan surat tugas.',
            ], 403);
        }

        $paginated = $this->service->list($request->all(), $user);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pelaporan surat tugas berhasil diambil',
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'sort_by' => (string) $request->input('sort_by', 'created_at'),
                'sort_order' => strtolower((string) $request->input('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc',
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission('simpeg.surat_tugas.read') && ! $user->hasPermission('simpeg.surat_tugas.manage') && ! $user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk melihat detail pelaporan surat tugas.',
            ], 403);
        }

        $pelaporan = $this->service->getById($id, $user);

        return response()->json([
            'status' => 'success',
            'message' => 'Detail pelaporan surat tugas berhasil diambil',
            'data' => $pelaporan,
        ]);
    }

    public function store(StorePelaporanSuratTugasRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $fileSuratTugas = $request->file('file_surat_tugas');
        $fileLpj = $request->file('file_lpj');
        unset($validated['file_surat_tugas'], $validated['file_lpj']);

        $pelaporan = $this->service->create($validated, $fileSuratTugas, $fileLpj, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Pelaporan kegiatan dan LPJ berhasil dikirim untuk diverifikasi Admin SIMPEG',
            'data' => $pelaporan,
        ], 201);
    }

    public function update(UpdatePelaporanSuratTugasRequest $request, int $id): JsonResponse
    {
        $pelaporan = SuratTugas::findOrFail($id);
        $validated = $request->validated();
        $validated['sync_anggota'] = $request->boolean('sync_anggota');
        $fileSuratTugas = $request->file('file_surat_tugas');
        $fileLpj = $request->file('file_lpj');
        unset($validated['file_surat_tugas'], $validated['file_lpj']);

        $updated = $this->service->update($pelaporan, $validated, $fileSuratTugas, $fileLpj, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Pelaporan surat tugas berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    public function verify(VerifyPelaporanSuratTugasRequest $request, int $id): JsonResponse
    {
        $pelaporan = SuratTugas::findOrFail($id);
        $verified = $this->service->verify($pelaporan, $request->validated(), $request->user());

        $msg = $verified->status === SuratTugas::STATUS_PELAPORAN_SELESAI
            ? 'Pelaporan surat tugas dan LPJ berhasil diverifikasi.'
            : 'Pelaporan surat tugas ditolak / dikembalikan untuk revisi.';

        return response()->json([
            'status' => 'success',
            'message' => $msg,
            'data' => $verified,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasPermission('simpeg.surat_tugas.delete')
            && ! $user->hasPermission('simpeg.surat_tugas.create')
            && ! $user->hasPermission('simpeg.surat_tugas.manage')
            && ! $user->isAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki hak akses untuk menghapus pelaporan surat tugas.',
            ], 403);
        }

        $pelaporan = SuratTugas::findOrFail($id);
        $this->service->delete($pelaporan, $user);

        return response()->json([
            'status' => 'success',
            'message' => 'Pelaporan surat tugas berhasil dihapus',
            'data' => null,
        ]);
    }
}
