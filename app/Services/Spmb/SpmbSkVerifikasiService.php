<?php

namespace App\Services\Spmb;

use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\SkVerifikasi;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Services\AuditLogService;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * QR keaslian SK Tanda Lulus. QR hanya memuat tautan bertoken acak; data surat disimpan di server
 * dan ditandatangani HMAC (APP_KEY) sehingga baris yang diubah langsung di database pun ditolak.
 */
class SpmbSkVerifikasiService
{
    public const TOKEN_PRATINJAU = 'PRATINJAU';

    /** Bila salah satu berbeda, surat lama pendaftar yang sama tidak berlaku lagi. */
    private const KOLOM_POKOK = ['nomor_sk', 'nama', 'program_studi', 'hasil'];

    /** Kolom yang membedakan satu QR dengan QR lain (tanggal tidak ikut: bisa jatuh ke hari cetak). */
    private const KOLOM_ISI = [...self::KOLOM_POKOK, 'no_pendaftaran', 'nama_penandatangan', 'jabatan_penandatangan'];

    /**
     * Catat surat yang dicetak lalu kembalikan URL validasinya. Isi yang sama memakai QR yang sama.
     *
     * @param  array<string, ?string>  $snapshot
     */
    public function urlUntuk(PendaftaranCalonMhs $pendaftaran, array $snapshot): string
    {
        // Pratinjau templat memakai pendaftar contoh yang tidak tersimpan: jangan dicatat.
        if (! $pendaftaran->exists) {
            return $this->url(self::TOKEN_PRATINJAU);
        }

        $hashIsi = hash('sha256', $this->kanonik(array_intersect_key($snapshot, array_flip(self::KOLOM_ISI))));

        $dicabut = [];

        $record = DB::transaction(function () use ($pendaftaran, $snapshot, $hashIsi, &$dicabut) {
            $dicabut = [];
            PendaftaranCalonMhs::whereKey($pendaftaran->id)->lockForUpdate()->first();

            $aktif = SkVerifikasi::where('pendaftaran_id', $pendaftaran->id)->whereNull('revoked_at')->get();

            $sama = $aktif->first(fn (SkVerifikasi $v) => $v->hash_isi === $hashIsi && $this->tandaTanganSah($v));
            if ($sama) {
                return $sama;
            }

            $pokok = array_flip(self::KOLOM_POKOK);
            $usang = $aktif->filter(fn (SkVerifikasi $v) => $this->kanonik(array_intersect_key($v->snapshot, $pokok))
                !== $this->kanonik(array_intersect_key($snapshot, $pokok)));
            foreach ($usang as $lama) {
                $nilaiLama = ['revoked_at' => $lama->getOriginal('revoked_at')];
                $lama->update(['revoked_at' => now()]);
                $dicabut[] = [$lama, $nilaiLama, Arr::only($lama->getChanges(), ['revoked_at'])];
            }

            $token = Str::random(40);

            return SkVerifikasi::create([
                'pendaftaran_id' => $pendaftaran->id,
                'token' => $token,
                'snapshot' => $snapshot,
                'hash_isi' => $hashIsi,
                'signature' => $this->tandaTangani($token, $pendaftaran->id, $snapshot, (string) config('app.key')),
            ]);
        });

        // Token dan tanda tangan sengaja tidak ikut dicatat.
        foreach ($dicabut as [$lama, $nilaiLama, $nilaiBaru]) {
            $this->catatAudit('update', $lama, $nilaiLama, $nilaiBaru);
        }
        if ($record->wasRecentlyCreated) {
            $this->catatAudit('create', $record, null, ['pendaftaran_id' => $record->pendaftaran_id, 'snapshot' => $record->snapshot]);
        }

        return $this->url($record->token);
    }

    private function catatAudit(string $aksi, SkVerifikasi $record, ?array $lama, ?array $baru): void
    {
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: $aksi,
                tableName: $record->getTable(),
                recordId: (int) $record->id,
                oldValues: $lama,
                newValues: $baru,
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit SK verifikasi SPMB: '.$e->getMessage());
        }
    }

    /** PNG (GD) agar tercetak andal di Dompdf. */
    public function qrDataUri(string $url): string
    {
        $png = (new Writer(new GDLibRenderer(360, 2)))->writeString($url);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /** Data surat bila QR masih sah; null bila tidak terdaftar, diubah, dicabut, atau status sudah berubah. */
    public function validasi(string $token): ?SkVerifikasi
    {
        $record = SkVerifikasi::with('pendaftaran.hasilSeleksi')->where('token', $token)->first();

        if (! $record || $record->revoked_at || ! $record->pendaftaran || ! $this->tandaTanganSah($record)) {
            return null;
        }

        if (($record->snapshot['hasil'] ?? null) === TemplateSuratSpmb::HASIL_DITERIMA && ! $this->masihLulus($record->pendaftaran)) {
            return null;
        }

        return $record;
    }

    private function masihLulus(PendaftaranCalonMhs $pendaftaran): bool
    {
        // Status gagal administrasi membatalkan surat walau hasil seleksi lama masih tercatat lulus.
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI) {
            return false;
        }

        return in_array($pendaftaran->status, [PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI, PendaftaranCalonMhs::STATUS_MAHASISWA_BARU], true)
            || $pendaftaran->hasilSeleksi?->status === HasilSeleksi::STATUS_LULUS;
    }

    private function tandaTanganSah(SkVerifikasi $v): bool
    {
        // APP_PREVIOUS_KEYS ikut dicek agar surat lama tetap sah setelah kunci dirotasi.
        foreach ([config('app.key'), ...config('app.previous_keys', [])] as $kunci) {
            if (hash_equals($this->tandaTangani($v->token, (int) $v->pendaftaran_id, $v->snapshot, (string) $kunci), $v->signature)) {
                return true;
            }
        }

        return false;
    }

    private function tandaTangani(string $token, int $pendaftaranId, array $snapshot, string $kunci): string
    {
        return hash_hmac('sha256', $token.'|'.$pendaftaranId.'|'.$this->kanonik($snapshot), $kunci);
    }

    /** Urutan kunci kolom JSON tidak dijamin database, jadi diurutkan sebelum di-hash. */
    private function kanonik(array $data): string
    {
        ksort($data);

        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function url(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/validasi-sk/'.$token;
    }
}
