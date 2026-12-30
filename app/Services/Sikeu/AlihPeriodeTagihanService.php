<?php

namespace App\Services\Sikeu;

use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Memindahkan seluruh dana terbayar dari tagihan lama ke tagihan periode baru
 * milik mahasiswa yang sama, sekaligus membatalkan tagihan asal (dan jurnal
 * penerbitannya bila ada) agar tidak terjadi piutang dobel.
 */
class AlihPeriodeTagihanService
{
    public function transfer(int $sourceTagihanId, int $targetTagihanId, string $alasan, User $actor): array
    {
        return DB::transaction(function () use ($sourceTagihanId, $targetTagihanId, $alasan, $actor): array {
            if ($sourceTagihanId === $targetTagihanId) {
                throw new DomainException('Tagihan asal dan tagihan tujuan tidak boleh sama.');
            }

            $today = now()->toDateString();
            $periodeTutup = PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
                ->where('tanggal_mulai', '<=', $today)
                ->where('tanggal_selesai', '>=', $today)
                ->first();

            if ($periodeTutup) {
                throw new DomainException(
                    "Periode akuntansi \"{$periodeTutup->nama_periode}\" sudah ditutup. Alih periode tagihan tidak dapat diproses."
                );
            }

            $orderedIds = [$sourceTagihanId, $targetTagihanId];
            sort($orderedIds);
            $locked = TagihanMahasiswa::with('details')
                ->whereIn('id', $orderedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var TagihanMahasiswa|null $source */
            $source = $locked->get($sourceTagihanId);
            /** @var TagihanMahasiswa|null $target */
            $target = $locked->get($targetTagihanId);

            if (! $source) {
                throw new NotFoundHttpException('Tagihan asal tidak ditemukan.');
            }
            if (! $target) {
                throw new NotFoundHttpException('Tagihan tujuan tidak ditemukan.');
            }

            if ($source->status === TagihanMahasiswa::STATUS_BATAL || $target->status === TagihanMahasiswa::STATUS_BATAL) {
                throw new DomainException('Tagihan berstatus batal tidak dapat diproses untuk alih periode.');
            }

            $sameStudent = ($source->mahasiswa_id && (int) $source->mahasiswa_id === (int) $target->mahasiswa_id)
                || ($source->calon_mahasiswa_id && (int) $source->calon_mahasiswa_id === (int) $target->calon_mahasiswa_id);

            if (! $sameStudent) {
                throw new DomainException('Alih periode tagihan hanya dapat dilakukan antar tagihan milik mahasiswa yang sama.');
            }

            $nominal = round((float) $source->total_bayar, 2);
            if ($nominal <= 0) {
                throw new DomainException("Tagihan asal #{$source->nomor_tagihan} belum memiliki pembayaran yang dapat dialihkan.");
            }

            $targetBersih = max(0, (float) $target->total_tagihan + (float) ($target->total_denda ?? 0) - (float) $target->total_potongan);
            $targetSisa = max(0, $targetBersih - (float) $target->total_bayar);

            if ($targetSisa <= 0) {
                throw new DomainException("Tagihan tujuan #{$target->nomor_tagihan} sudah lunas.");
            }

            if ($nominal > ($targetSisa + 0.01)) {
                throw new DomainException(
                    'Nominal terbayar tagihan asal (Rp '
                    .number_format($nominal, 0, ',', '.')
                    .') melebihi sisa tagihan tujuan (Rp '
                    .number_format($targetSisa, 0, ',', '.')
                    .'). Gunakan menu Alihkan Pembayaran untuk pemindahan sebagian.'
                );
            }

            $auditEntries = [];

            // 1. Kosongkan alokasi & batalkan tagihan asal agar tidak menjadi piutang dobel.
            $oldSourceValues = $source->getOriginal();
            $detailSnapshot = [];
            foreach ($source->details->sortByDesc('id') as $detail) {
                $detailSnapshot[$detail->id] = $detail->getOriginal();
            }
            DetailTagihan::kurangi($source, $nominal);
            foreach ($source->details as $detail) {
                $changes = $detail->getChanges();
                if (! empty($changes)) {
                    $auditEntries[] = [
                        'action' => 'update',
                        'table' => $detail->getTable(),
                        'record_id' => (int) $detail->id,
                        'old_values' => $detailSnapshot[$detail->id] ?? [],
                        'new_values' => $changes,
                    ];
                }
            }

            $existingNote = trim((string) ($source->catatan_approval ?? ''));
            $transferNote = 'Dialihkan penuh ke tagihan #'.$target->nomor_tagihan
                .' (Rp '.number_format($nominal, 0, ',', '.').'). Alasan: '.$alasan;

            $source->update([
                'total_bayar' => 0,
                'status' => TagihanMahasiswa::STATUS_BATAL,
                'catatan_approval' => $existingNote !== '' ? $existingNote.' | '.$transferNote : $transferNote,
            ]);
            $auditEntries[] = [
                'action' => 'update',
                'table' => $source->getTable(),
                'record_id' => (int) $source->id,
                'old_values' => $oldSourceValues,
                'new_values' => $source->getChanges(),
            ];

            // Batalkan jurnal penerbitan tagihan asal bila ada (Dr Pendapatan / Cr Piutang).
            // Kas tidak diubah karena uang yang sudah diterima hanya dipindahkan alokasinya.
            $jurnalBatal = JurnalSikeuService::jurnalPembatalanTagihan($source);
            if ($jurnalBatal) {
                $auditEntries[] = [
                    'action' => 'create',
                    'table' => $jurnalBatal->getTable(),
                    'record_id' => (int) $jurnalBatal->id,
                    'old_values' => null,
                    'new_values' => $jurnalBatal->getAttributes(),
                ];
            }

            // 2. Tandai catatan pada riwayat pembayaran asli agar jejak kuitansi tetap jelas.
            $sourcePayments = Pembayaran::where('tagihan_id', $source->id)
                ->where('status', Pembayaran::STATUS_SUCCESS)
                ->lockForUpdate()
                ->get();
            foreach ($sourcePayments as $sp) {
                $oldSpValues = $sp->getOriginal();
                $spNote = trim((string) ($sp->catatan ?? ''));
                $suffix = '[Dialihkan ke #'.$target->nomor_tagihan.']';
                if (! str_contains($spNote, $suffix)) {
                    $sp->update([
                        'catatan' => $spNote !== '' ? $spNote.' '.$suffix : $suffix,
                    ]);
                    $auditEntries[] = [
                        'action' => 'update',
                        'table' => $sp->getTable(),
                        'record_id' => (int) $sp->id,
                        'old_values' => $oldSpValues,
                        'new_values' => $sp->getChanges(),
                    ];
                }
            }

            // 3. Alokasikan penuh ke tagihan tujuan & catat transaksi PENGALIHAN_DANA.
            $oldTargetValues = $target->getOriginal();
            $targetDetailSnapshot = [];
            foreach ($target->details->sortBy('id') as $detail) {
                $targetDetailSnapshot[$detail->id] = $detail->getOriginal();
            }
            DetailTagihan::alokasikan($target, $nominal);
            foreach ($target->details as $detail) {
                $changes = $detail->getChanges();
                if (! empty($changes)) {
                    $auditEntries[] = [
                        'action' => 'update',
                        'table' => $detail->getTable(),
                        'record_id' => (int) $detail->id,
                        'old_values' => $targetDetailSnapshot[$detail->id] ?? [],
                        'new_values' => $changes,
                    ];
                }
            }

            $newTargetBayar = round((float) $target->total_bayar + $nominal, 2);
            $newTargetStatus = $newTargetBayar >= ($targetBersih - 0.01)
                ? TagihanMahasiswa::STATUS_LUNAS
                : TagihanMahasiswa::STATUS_SEBAGIAN;

            $target->update([
                'total_bayar' => $newTargetBayar,
                'status' => $newTargetStatus,
            ]);
            $auditEntries[] = [
                'action' => 'update',
                'table' => $target->getTable(),
                'record_id' => (int) $target->id,
                'old_values' => $oldTargetValues,
                'new_values' => $target->getChanges(),
            ];

            $kodeTrx = 'ALIH-PRD-'.date('YmdHis').'-'.strtoupper(Str::random(4));
            $pembayaran = Pembayaran::create([
                'tagihan_id' => $target->id,
                'virtual_account_id' => null,
                'kode_transaksi' => $kodeTrx,
                'jumlah_bayar' => $nominal,
                'waktu_bayar' => now(),
                'channel_bayar' => Pembayaran::CHANNEL_PENGALIHAN_DANA,
                'bank_pengirim' => Pembayaran::BANK_PENGIRIM_INTERNAL,
                'catatan' => 'Alih periode penuh dari tagihan #'.$source->nomor_tagihan.' ('.$alasan.')',
                'status' => Pembayaran::STATUS_SUCCESS,
                'diverifikasi_oleh' => $actor->id,
            ]);
            $auditEntries[] = [
                'action' => 'create',
                'table' => $pembayaran->getTable(),
                'record_id' => (int) $pembayaran->id,
                'old_values' => null,
                'new_values' => $pembayaran->getChanges(),
            ];

            return [
                'source_tagihan' => $source->fresh(),
                'target_tagihan' => $target->fresh(),
                'pembayaran' => $pembayaran,
                'nominal_dialihkan' => $nominal,
                'sisa_target' => max(0, round($targetBersih - $newTargetBayar, 2)),
                'jurnal_pembatalan_id' => $jurnalBatal?->id,
                'audit_entries' => $auditEntries,
            ];
        });
    }
}
