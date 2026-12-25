<?php

namespace App\Http\Controllers\Sikeu;

use App\Exceptions\Sikeu\H2hBankException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sikeu\H2hBankRequest;
use App\Models\Sikeu\PaymentGatewayConfig;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Services\AuditLogService;
use App\Services\Sikeu\BsnH2hService;
use App\Services\Sikeu\H2hBankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class H2hBankController extends Controller
{
    private const NUMERIC_CHANNELS = ['6010', '6011', '6014', '6017', '7000'];

    private const INQUIRY_STRING_CHANNELS = ['ATM', 'TELLER', 'IBANK', 'FLAGGINGTOOLS'];

    public function __construct(private H2hBankService $h2hBankService) {}

    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => 'Berhasil Akses POLINUS-API H2H Native RAG Via BTNS',
            'data' => [
                'rc' => 'OK',
                'msg' => 'Berhasil Akses POLINUS-API H2H Native RAG Via BTNS',
                'system' => 'RAG Unified Core SIKEU',
                'timestamp' => now()->toIso8601String(),
            ],
            'rc' => 'OK',
            'msg' => 'Berhasil Akses POLINUS-API H2H Native RAG Via BTNS',
            'system' => 'RAG Unified Core SIKEU',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function handleBtns(H2hBankRequest $request): JsonResponse
    {
        $action = strtolower((string) $request->input('action'));
        Log::info('H2H BTNS request', [
            'action' => $action,
            'id_transaksi' => $request->input('idTransaksi'),
        ]);

        if ((string) $request->input('kodeBank') !== 'BTNS') {
            return $this->errorResponse('Collecting Agent (Bank) tidak dikenal', '31', 400);
        }

        try {
            $this->assertSupportedChannel((string) $request->input('kodeChannel'), $action);

            if ($action === 'inquiry') {
                $gateway = PaymentGatewayConfig::where('gateway_name', PaymentGatewayConfig::H2H)->first();
                if (! BsnH2hService::isEnabled()
                    || (BsnH2hService::isNativeMode() && ! $gateway)) {
                    throw new H2hBankException('Kanal H2H BTNS belum dikonfigurasi atau sedang tidak aktif', '31', 400);
                }
            }

            return match ($action) {
                'inquiry' => $this->handleInquiry($request),
                'payment' => $this->handlePayment($request),
                'reversal' => $this->handleReversal($request),
                default => $this->errorResponse('Salah format message - action tidak dikenal', '30', 400),
            };
        } catch (H2hBankException $exception) {
            return $this->errorResponse($exception->getMessage(), $exception->responseCode, $exception->httpStatus);
        } catch (Throwable $exception) {
            Log::error('H2H BTNS request failed', [
                'action' => $action,
                'id_transaksi' => $request->input('idTransaksi'),
                'exception' => $exception,
            ]);

            return $this->errorResponse('Database problem - gagal memproses transaksi', '91', 500);
        }
    }

    private function handleInquiry(H2hBankRequest $request): JsonResponse
    {
        $payload = $this->h2hBankService->inquiry($request->validated());
        $audit = $payload['_audit'];
        unset($payload['_audit']);

        $this->recordAudit(
            'update',
            'sikeu_tagihan_mahasiswa',
            $audit['record_id'],
            $audit['old_values'],
            $audit['new_values'],
            $request,
        );

        return $this->successResponse('Inquiry Success', $payload);
    }

    private function handlePayment(H2hBankRequest $request): JsonResponse
    {
        $result = $this->h2hBankService->applyPayment($request->validated());
        $payment = $result['payment'];
        $tagihan = $result['tagihan'];
        $identity = $this->resolveIdentity($tagihan);
        $message = $result['already_processed'] ? 'Payment Success (Already Processed)' : 'Payment Success';

        if (! $result['already_processed']) {
            $this->recordAudit('create', 'sikeu_pembayaran', (int) $payment->id, null, $payment->toArray(), $request);
            $this->recordAudit(
                'update',
                'sikeu_tagihan_mahasiswa',
                (int) $tagihan->id,
                $result['old_tagihan'],
                $tagihan->getChanges(),
                $request,
            );
        }

        $payload = [
            'nomorPembayaran' => (string) $request->input('nomorPembayaran'),
            'idPelanggan' => (string) $request->input('nomorPembayaran'),
            'nama' => $identity['nama'],
            'idTagihan' => (string) $request->input('idTagihan'),
            'totalNominal' => (string) (int) round($result['gross']),
            'rc' => '00',
            'msg' => $message,
            'informasi' => [
                ['label_key' => 'NIM', 'label_value' => $identity['nim']],
                ['label_key' => 'Program Studi', 'label_value' => $identity['prodi']],
            ],
            'rincian' => array_values(array_filter([
                ['kode_rincian' => 'Pembayaran tagihan', 'nominal' => (string) (int) round($result['principal'])],
                $result['fee'] > 0
                    ? ['kode_rincian' => 'Biaya Administrasi H2H', 'nominal' => (string) (int) round($result['fee'])]
                    : null,
            ])),
        ];

        return $this->successResponse($message, $payload);
    }

    private function handleReversal(H2hBankRequest $request): JsonResponse
    {
        $result = $this->h2hBankService->reversePayment($request->validated());
        $payment = $result['payment'];
        $tagihan = $result['tagihan'];
        $reversal = $result['reversal'];
        $identity = $this->resolveIdentity($tagihan);

        if (! empty($result['audit_entries'])) {
            foreach ($result['audit_entries'] as $entry) {
                $this->recordAudit(
                    $entry['action'],
                    $entry['table'],
                    (int) $entry['record_id'],
                    $entry['old_values'],
                    $entry['new_values'],
                    $request,
                );
            }
        } else {
            $this->recordAudit('create', 'sikeu_h2h_reversals', (int) $reversal->id, null, $reversal->toArray(), $request);
            $this->recordAudit(
                'update',
                'sikeu_pembayaran',
                (int) $payment->id,
                $result['old_payment'],
                $result['new_payment'],
                $request,
            );
            $this->recordAudit(
                'update',
                'sikeu_tagihan_mahasiswa',
                (int) $tagihan->id,
                $result['old_tagihan'],
                $tagihan->getChanges(),
                $request,
            );
        }

        $payload = [
            'rc' => '00',
            'msg' => 'Reversal Success',
            'nomorPembayaran' => (string) $request->input('nomorPembayaran'),
            'idPelanggan' => (string) $request->input('nomorPembayaran'),
            'idTagihan' => (string) $request->input('idTagihan'),
            'nama' => $identity['nama'],
            'informasi' => [
                ['label_key' => 'NIM', 'label_value' => $identity['nim']],
                ['label_key' => 'Program Studi', 'label_value' => $identity['prodi']],
            ],
            'rincian' => array_values(array_filter([
                ['kode_rincian' => 'Pembayaran tagihan', 'nominal' => (string) (int) round($result['principal'])],
                $result['fee'] > 0
                    ? ['kode_rincian' => 'Biaya Administrasi H2H', 'nominal' => (string) (int) round($result['fee'])]
                    : null,
            ])),
            'totalNominal' => (string) (int) round($result['gross']),
        ];

        return $this->successResponse('Reversal Success', $payload);
    }

    private function assertSupportedChannel(string $channel, string $action): void
    {
        $normalized = strtoupper(trim($channel));

        $allowed = $action === 'inquiry'
            ? array_merge(self::NUMERIC_CHANNELS, self::INQUIRY_STRING_CHANNELS)
            : self::NUMERIC_CHANNELS;

        if (! in_array($normalized, $allowed, true)) {
            throw new H2hBankException('Delivery channel tidak didukung', '58', 400);
        }
    }

    private function resolveIdentity(TagihanMahasiswa $tagihan): array
    {
        $tagihan->loadMissing(['calonMahasiswa', 'mahasiswa.programStudi', 'tipeTagihanMahasiswa']);
        if ($tagihan->calon_mahasiswa_id && $tagihan->calonMahasiswa) {
            return [
                'nama' => (string) $tagihan->calonMahasiswa->nama_lengkap,
                'nim' => (string) $tagihan->calonMahasiswa->no_pendaftaran,
                'prodi' => 'PMB - Calon Mahasiswa',
            ];
        }

        return [
            'nama' => (string) ($tagihan->mahasiswa?->nama_lengkap
                ?? $tagihan->tipeTagihanMahasiswa?->nama_mahasiswa
                ?? ('Mahasiswa #'.$tagihan->mahasiswa_id)),
            'nim' => trim((string) ($tagihan->mahasiswa?->nim ?? $tagihan->tipeTagihanMahasiswa?->nim ?? ''), "'\" "),
            'prodi' => (string) ($tagihan->mahasiswa?->programStudi?->nama
                ?? $tagihan->mahasiswa?->programStudi?->nama_prodi
                ?? 'Politeknik Indonusa Surakarta'),
        ];
    }

    private function successResponse(string $message, array $payload): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $payload,
        ] + $payload);
    }

    private function errorResponse(string $message, string $responseCode, int $httpStatus): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'rc' => $responseCode,
            'msg' => $message,
        ], $httpStatus);
    }

    private function recordAudit(
        string $action,
        string $table,
        int $recordId,
        ?array $oldValues,
        ?array $newValues,
        Request $request,
    ): void {
        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: $action,
                tableName: $table,
                recordId: $recordId,
                oldValues: $oldValues,
                newValues: $newValues,
                request: $request,
            );
        } catch (Throwable $exception) {
            Log::warning('Gagal mencatat audit log transaksi H2H', [
                'table' => $table,
                'record_id' => $recordId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
