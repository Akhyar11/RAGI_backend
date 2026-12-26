<?php

namespace App\Models\Sikeu;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class H2hRequestLog extends Model
{
    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_VALIDATION_ERROR = 'validation_error';

    public const OUTCOME_AUTH_ERROR = 'auth_error';

    public const OUTCOME_BANK_ERROR = 'bank_error';

    public const OUTCOME_SERVER_ERROR = 'server_error';

    protected $table = 'sikeu_h2h_request_logs';

    protected $fillable = [
        'action',
        'kode_bank',
        'kode_biller',
        'kode_channel',
        'kode_terminal',
        'nomor_pembayaran',
        'id_tagihan',
        'id_transaksi',
        'nomor_jurnal_pembukuan',
        'tagihan_id',
        'http_status',
        'rc',
        'msg',
        'outcome',
        'ip_address',
        'duration_ms',
        'request_payload',
        'response_payload',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'response_payload' => 'array',
        'http_status' => 'integer',
        'duration_ms' => 'integer',
        'tagihan_id' => 'integer',
    ];

    public static function recordFromHttp(
        Request $request,
        array $responsePayload,
        int $httpStatus,
        string $outcome,
        ?int $durationMs = null,
        ?int $tagihanId = null,
    ): void {
        try {
            if (! Schema::hasTable('sikeu_h2h_request_logs')) {
                return;
            }

            $input = $request->all();
            $idTagihan = $input['idTagihan'] ?? ($responsePayload['idTagihan'] ?? null);
            $nomorPembayaran = $input['nomorPembayaran'] ?? ($responsePayload['nomorPembayaran'] ?? null);
            $rc = isset($responsePayload['rc']) ? (string) $responsePayload['rc'] : null;
            $msg = isset($responsePayload['msg'])
                ? mb_substr((string) $responsePayload['msg'], 0, 255)
                : (isset($responsePayload['message']) ? mb_substr((string) $responsePayload['message'], 0, 255) : null);

            self::create([
                'action' => isset($input['action']) ? mb_substr(strtolower((string) $input['action']), 0, 30) : null,
                'kode_bank' => isset($input['kodeBank']) ? mb_substr((string) $input['kodeBank'], 0, 20) : null,
                'kode_biller' => isset($input['kodeBiller']) ? mb_substr((string) $input['kodeBiller'], 0, 20) : null,
                'kode_channel' => isset($input['kodeChannel']) ? mb_substr((string) $input['kodeChannel'], 0, 50) : null,
                'kode_terminal' => isset($input['kodeTerminal']) ? mb_substr((string) $input['kodeTerminal'], 0, 50) : null,
                'nomor_pembayaran' => $nomorPembayaran !== null ? mb_substr((string) $nomorPembayaran, 0, 60) : null,
                'id_tagihan' => $idTagihan !== null ? mb_substr((string) $idTagihan, 0, 40) : null,
                'id_transaksi' => isset($input['idTransaksi']) ? mb_substr((string) $input['idTransaksi'], 0, 100) : null,
                'nomor_jurnal_pembukuan' => isset($input['nomorJurnalPembukuan']) ? mb_substr((string) $input['nomorJurnalPembukuan'], 0, 100) : null,
                'tagihan_id' => $tagihanId,
                'http_status' => $httpStatus,
                'rc' => $rc !== null ? mb_substr($rc, 0, 10) : null,
                'msg' => $msg,
                'outcome' => $outcome,
                'ip_address' => $request->ip(),
                'duration_ms' => $durationMs,
                'request_payload' => $input,
                'response_payload' => $responsePayload,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menyimpan log request H2H BTNS: '.$e->getMessage());
        }
    }
}
