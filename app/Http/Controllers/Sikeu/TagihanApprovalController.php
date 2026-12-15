<?php

namespace App\Http\Controllers\Sikeu;

use App\Http\Controllers\Controller;
use App\Models\Sikeu\DispensasiTagihan;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\VirtualAccount;
use App\Services\AuditLogService;
use App\Services\Sikeu\JurnalSikeuService;
use App\Services\Sikeu\VaNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TagihanApprovalController extends Controller
{
    private function permissionDenied(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Anda tidak memiliki izin untuk memproses persetujuan SIKEU.',
        ], 403);
    }

    private function hasAnyPermission(Request $request, array $permissions): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * GET /api/v1/sikeu/approvals
     * List all pending external bills & dispensations requiring leadership approval.
     */
    public function index(Request $request)
    {
        if (! $this->hasAnyPermission($request, ['sikeu.approval.read'])) {
            return $this->permissionDenied();
        }

        $pendingTagihanQuery = TagihanMahasiswa::where('status_approval', 'pending')
            ->orWhere('status', 'pending_approval')
            ->orderBy('created_at', 'desc');

        $pendingDispensasiQuery = DispensasiTagihan::with(['tagihan'])
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc');

        $perPage = min(100, $request->integer('per_page', 20));

        if ($request->has('page') || $request->has('per_page')) {
            $tagihanPaginated = $pendingTagihanQuery->paginate($perPage, ['*'], 'page_tagihan');
            $dispensasiPaginated = $pendingDispensasiQuery->paginate($perPage, ['*'], 'page_dispensasi');

            return response()->json([
                'status' => 'success',
                'data' => [
                    'tagihan_pending' => $tagihanPaginated->items(),
                    'dispensasi_pending' => $dispensasiPaginated->items(),
                ],
                'meta' => [
                    'current_page' => $tagihanPaginated->currentPage(),
                    'per_page' => $perPage,
                    'tagihan' => [
                        'total' => $tagihanPaginated->total(),
                        'current_page' => $tagihanPaginated->currentPage(),
                        'last_page' => $tagihanPaginated->lastPage(),
                    ],
                    'dispensasi' => [
                        'total' => $dispensasiPaginated->total(),
                        'current_page' => $dispensasiPaginated->currentPage(),
                        'last_page' => $dispensasiPaginated->lastPage(),
                    ],
                ],
            ]);
        }

        $tagihanItems = $pendingTagihanQuery->get();
        $dispensasiItems = $pendingDispensasiQuery->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'tagihan_pending' => $tagihanItems,
                'dispensasi_pending' => $dispensasiItems,
            ],
            'meta' => [
                'total_tagihan_pending' => $tagihanItems->count(),
                'total_dispensasi_pending' => $dispensasiItems->count(),
                'total_all' => $tagihanItems->count() + $dispensasiItems->count(),
            ],
        ]);
    }

    /**
     * POST /api/v1/sikeu/approvals/tagihan/{id}/approve
     * Approve external bill.
     */
    public function approveTagihan(Request $request, $id)
    {
        if (! $this->hasAnyPermission($request, ['sikeu.approval.approve'])) {
            return $this->permissionDenied();
        }

        $tagihan = TagihanMahasiswa::findOrFail($id);

        if ($tagihan->status_approval === 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Tagihan sudah disetujui sebelumnya.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $tagihan->update([
                'status' => 'belum_bayar',
                'status_approval' => 'approved',
                'disetujui_oleh' => auth()->id() ?? 1,
                'tanggal_approval' => now(),
                'catatan_approval' => $request->input('catatan', 'Disetujui oleh pimpinan'),
            ]);

            // Generate VA if not created
            if ($tagihan->virtualAccounts()->count() === 0) {
                $mhsNim = $tagihan->mahasiswa?->nim ?? $tagihan->tipeTagihanMahasiswa?->nim ?? $tagihan->mahasiswa_id;
                $vaNumber = VaNumberService::generate($mhsNim);
                $sisaTagihan = max(0, (float) $tagihan->total_tagihan + (float) $tagihan->total_denda - (float) $tagihan->total_potongan - (float) $tagihan->total_bayar);
                VirtualAccount::create([
                    'tagihan_id' => $tagihan->id,
                    'va_number' => $vaNumber,
                    'bank_kode' => 'BNI',
                    'bank_nama' => 'Bank BNI',
                    'nominal' => $sisaTagihan,
                    'expired_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
                    'status' => 'aktif',
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Tagihan eksternal berhasil disetujui oleh pimpinan dan VA telah aktif.',
                'data' => $tagihan->fresh(['virtualAccounts']),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal meng-approve tagihan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/approvals/tagihan/{id}/reject
     * Reject external bill.
     */
    public function rejectTagihan(Request $request, $id)
    {
        if (! $this->hasAnyPermission($request, ['sikeu.approval.reject'])) {
            return $this->permissionDenied();
        }

        $tagihan = TagihanMahasiswa::findOrFail($id);

        if ($tagihan->status_approval === 'rejected') {
            return response()->json([
                'status' => 'error',
                'message' => 'Tagihan sudah ditolak sebelumnya.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $tagihan->update([
                'status' => 'batal',
                'status_approval' => 'rejected',
                'disetujui_oleh' => auth()->id() ?? 1,
                'tanggal_approval' => now(),
                'catatan_approval' => $request->input('catatan', 'Ditolak oleh pimpinan'),
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Tagihan eksternal ditolak oleh pimpinan.',
                'data' => $tagihan,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menolak tagihan: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/approvals/dispensasi/{id}/approve
     * Approve payment dispensation.
     */
    public function approveDispensasi(Request $request, $id)
    {
        if (! $this->hasAnyPermission($request, ['sikeu.dispensasi.approve', 'sikeu.approval.approve'])) {
            return $this->permissionDenied();
        }

        $dispensasi = DispensasiTagihan::with('tagihan')->findOrFail($id);

        if ($dispensasi->status === 'approved') {
            return response()->json([
                'status' => 'error',
                'message' => 'Dispensasi pembayaran sudah disetujui sebelumnya.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $dispensasi->update([
                'status' => 'approved',
                'disetujui_oleh' => auth()->id() ?? 1,
                'tanggal_persetujuan' => now(),
                'catatan_pimpinan' => $request->input('catatan', 'Dispensasi pembayaran disetujui oleh pimpinan.'),
                'signature_hash' => DispensasiTagihan::makeSignatureHash($dispensasi->id, $dispensasi->mahasiswa_id, $dispensasi->jatuh_tempo_baru),
            ]);

            // Update tagihan status and due date
            $tagihan = $dispensasi->tagihan;
            $tagihan->update([
                'status' => 'dispensasi',
                'jatuh_tempo' => $dispensasi->jatuh_tempo_baru ?? $tagihan->jatuh_tempo,
            ]);

            // Memorandum dispensasi (bernilai nol, tanpa efek saldo)
            JurnalSikeuService::memoDispensasi($dispensasi->fresh('tagihan'));

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'approve',
                tableName: 'sikeu_dispensasi_tagihan',
                recordId: $dispensasi->id,
                newValues: ['status' => 'approved', 'signature_hash' => $dispensasi->fresh()->signature_hash],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Permohonan dispensasi pembayaran disetujui oleh pimpinan. Status tagihan kini dispensasi (Unlock KRS).',
                'data' => $dispensasi->fresh(['tagihan']),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal meng-approve dispensasi: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /api/v1/sikeu/approvals/dispensasi/{id}/reject
     * Reject payment dispensation.
     */
    public function rejectDispensasi(Request $request, $id)
    {
        if (! $this->hasAnyPermission($request, ['sikeu.dispensasi.reject', 'sikeu.approval.reject'])) {
            return $this->permissionDenied();
        }

        $dispensasi = DispensasiTagihan::with('tagihan')->findOrFail($id);

        if ($dispensasi->status === 'rejected') {
            return response()->json([
                'status' => 'error',
                'message' => 'Dispensasi pembayaran sudah ditolak sebelumnya.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $dispensasi->update([
                'status' => 'rejected',
                'disetujui_oleh' => auth()->id() ?? 1,
                'tanggal_persetujuan' => now(),
                'catatan_pimpinan' => $request->input('catatan', 'Dispensasi pembayaran ditolak oleh pimpinan.'),
            ]);

            // Revert status tagihan kembali ke belum_bayar / sebagian jika tagihan berstatus dispensasi
            $tagihan = $dispensasi->tagihan;
            if ($tagihan && $tagihan->status === 'dispensasi') {
                $totalBersih = (float) ($tagihan->total_tagihan + $tagihan->total_denda - $tagihan->total_potongan);
                $newStatus = (float) $tagihan->total_bayar >= $totalBersih ? 'lunas' : ((float) $tagihan->total_bayar > 0 ? 'sebagian' : 'belum_bayar');
                $tagihan->update(['status' => $newStatus]);
            }

            DB::commit();

            AuditLogService::record(
                module: 'SIKEU',
                action: 'reject',
                tableName: 'sikeu_dispensasi_tagihan',
                recordId: $dispensasi->id,
                newValues: ['status' => 'rejected'],
                request: $request,
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Permohonan dispensasi pembayaran ditolak oleh pimpinan.',
                'data' => $dispensasi,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menolak dispensasi: '.$e->getMessage(),
            ], 500);
        }
    }
}
