<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spmb\Cbt\AutosaveCbtJawabanRequest;
use App\Http\Requests\Spmb\Cbt\GabungCbtUjianRequest;
use App\Models\Spmb\CbtAttempt;
use App\Services\Spmb\SpmbCbtRunnerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SpmbCbtPesertaController extends Controller
{
    public function __construct(
        protected SpmbCbtRunnerService $runnerService
    ) {}

    public function listUjianSaya(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', CbtAttempt::class);

        $result = $this->runnerService->listUjianUntukPeserta((int) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar ujian CBT peserta berhasil diambil.',
            'data' => $result,
        ]);
    }

    public function gabungUjian(GabungCbtUjianRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', CbtAttempt::class);

        $ujian = $this->runnerService->gabungUjian(
            (int) $request->user()->id,
            $request->validated('kode_akses')
        );

        return response()->json([
            'status' => 'success',
            'message' => "Ujian \"{$ujian->judul}\" berhasil ditambahkan.",
            'data' => ['id' => $ujian->id, 'judul' => $ujian->judul],
        ]);
    }

    public function mulaiAttempt(Request $request, int $ujianId): JsonResponse
    {
        Gate::authorize('viewAny', CbtAttempt::class);

        $attempt = $this->runnerService->mulaiAttempt((int) $request->user()->id, $ujianId);

        return response()->json([
            'status' => 'success',
            'message' => 'Sesi ujian CBT berhasil dimulai.',
            'data' => $attempt,
        ]);
    }

    public function getSoalAttempt(Request $request, int $attemptId): JsonResponse
    {
        $attempt = CbtAttempt::findOrFail($attemptId);
        Gate::authorize('view', $attempt);

        $data = $this->runnerService->getSoalAttempt((int) $request->user()->id, $attemptId);

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar soal ujian CBT berhasil diambil.',
            'data' => $data,
        ]);
    }

    public function autosaveAttempt(AutosaveCbtJawabanRequest $request, int $attemptId): JsonResponse
    {
        $attempt = CbtAttempt::findOrFail($attemptId);
        Gate::authorize('update', $attempt);

        $result = $this->runnerService->autosaveAttempt(
            (int) $request->user()->id,
            $attemptId,
            $request->validated('jawaban')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Jawaban ujian CBT berhasil disimpan sementara.',
            'data' => $result,
        ]);
    }

    public function submitAttempt(Request $request, int $attemptId): JsonResponse
    {
        $attempt = CbtAttempt::findOrFail($attemptId);
        Gate::authorize('update', $attempt);

        $result = $this->runnerService->submitAttempt((int) $request->user()->id, $attemptId);

        return response()->json([
            'status' => 'success',
            'message' => 'Ujian CBT berhasil dikumpulkan.',
            'data' => $result,
        ]);
    }
}
