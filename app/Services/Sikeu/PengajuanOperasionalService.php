<?php

namespace App\Services\Sikeu;

use App\Models\Sikeu\ApprovalHistoryPencairan;
use App\Models\Sikeu\LaporanBuktiPelaksanaan;
use App\Models\Sikeu\LpjDetail;
use App\Models\Sikeu\PengajuanItem;
use App\Models\Sikeu\PengajuanPencairanKas;
use App\Models\Sikeu\TransaksiKasUnit;
use App\Models\Sikeu\UnitKas;
use App\Models\Simpeg\GajiPegawai;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PengajuanOperasionalService
{
    protected function simpanFile($file, string $folder): string
    {
        return app(\App\Services\Storage\FileStorageService::class)->store($file, $folder, private: true);
    }

    protected function statusAwal(string $kategori): string
    {
        // Barang: pengaju -> sarpras dulu. Non-barang: langsung keuangan.
        return $kategori === 'pengadaan_barang' ? 'pending_sarpras' : 'pending_keuangan';
    }

    public function create(array $data, ?Request $request = null): PengajuanPencairanKas
    {
        $pengajuan = DB::transaction(function () use ($data, $request) {
            $kategori = $data['kategori_pengajuan'] ?? 'pengadaan_barang';

            $items = $data['items'] ?? [];
            $nominal = 0;
            if ($kategori === 'pengadaan_barang') {
                foreach ($items as $it) {
                    $nominal += (float) $it['qty'] * (float) $it['harga_satuan'];
                }
            } else {
                $nominal = (float) ($data['nominal_diajukan'] ?? 0);
            }

            if ($nominal <= 0) {
                throw new \InvalidArgumentException('Total pengajuan harus lebih dari nol.');
            }

            $lampiranPath = null;
            if ($request && $request->hasFile('file_lampiran')) {
                $lampiranPath = $this->simpanFile($request->file('file_lampiran'), 'sikeu/pengajuan_operasional');
            }

            $pengajuan = PengajuanPencairanKas::create([
                'nomor_pengajuan' => 'PO-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                'unit_kas_id' => $data['unit_kas_id'] ?? null,
                'fakultas_id' => $data['fakultas_id'],
                'ruangan_id' => $data['ruangan_id'] ?? null,
                'pemohon_id' => auth()->id(),
                'judul_pengajuan' => $data['judul_pengajuan'],
                'deskripsi' => $data['deskripsi'],
                'nominal_diajukan' => $nominal,
                'nominal_disetujui' => 0,
                'parent_pengajuan_id' => $data['parent_pengajuan_id'] ?? null,
                'referensi_eksternal' => $data['referensi_eksternal'] ?? null,
                'jenis_pengajuan' => $data['jenis_pengajuan'] ?? 'operasional',
                'kategori_pengajuan' => $kategori,
                'nama_bank_penerima' => $data['nama_bank_penerima'] ?? null,
                'nomor_rekening_penerima' => $data['nomor_rekening_penerima'] ?? null,
                'nama_rekening_penerima' => $data['nama_rekening_penerima'] ?? null,
                'file_lampiran' => $lampiranPath,
                'status' => $this->statusAwal($kategori),
            ]);

            if ($kategori === 'pengadaan_barang') {
                foreach ($items as $it) {
                    $qty = (float) $it['qty'];
                    $harga = (float) $it['harga_satuan'];
                    PengajuanItem::create([
                        'pengajuan_id' => $pengajuan->id,
                        'nama_barang' => $it['nama_barang'],
                        'qty' => $qty,
                        'satuan' => $it['satuan'] ?? 'pcs',
                        'harga_satuan' => $harga,
                        'subtotal' => $qty * $harga,
                        'keterangan' => $it['keterangan'] ?? null,
                    ]);
                }
            }

            return $pengajuan;
        });

        // Audit log di luar transaksi: kegagalan audit tidak boleh me-rollback pengajuan.
        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'create',
                    tableName: 'sikeu_pengajuan_pencairan_kas',
                    recordId: $pengajuan->id,
                    newValues: $pengajuan->toArray(),
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog pengajuan operasional dilewati: ' . $e->getMessage());
            }
        }

        return $pengajuan->load(['items', 'fakultas', 'ruangan', 'unitKas']);
    }

    /**
     * Batch penggajian SIMPEG → satu dokumen antrean terpadu (trial).
     * Idempoten per periode via unique (sumber_type, sumber_id): pengajuan ulang
     * menyinkronkan ulang rincian + nominal, bukan membuat dokumen ganda.
     * Rute non-barang: pending_keuangan -> pending_direktur -> disetujui.
     */
    public function buatBatchGaji(string $periode, ?Request $request = null): PengajuanPencairanKas
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
            throw new \InvalidArgumentException('Format periode harus YYYY-MM.');
        }

        $pengajuan = DB::transaction(function () use ($periode, $request) {
            $rows = GajiPegawai::with('pegawai')
                ->where('periode_bulan_tahun', $periode)
                ->whereIn('status_transfer', ['draft', 'cancelled'])
                ->lockForUpdate()
                ->orderBy('pegawai_id')
                ->get();

            if ($rows->isEmpty()) {
                throw new \InvalidArgumentException("Tidak ada slip gaji draft periode {$periode} untuk diajukan.");
            }

            $total = (float) $rows->sum('gaji_bersih');
            if ($total <= 0) {
                throw new \InvalidArgumentException("Total gaji bersih periode {$periode} nol, batch dibatalkan.");
            }

            $batch = PengajuanPencairanKas::firstOrNew([
                'sumber_type' => PengajuanPencairanKas::SUMBER_GAJI_SIMPEG,
                'sumber_id' => $periode,
            ]);
            if (!$batch->exists) {
                $batch->nomor_pengajuan = 'GAJI-' . str_replace('-', '', $periode) . '-' . strtoupper(Str::random(4));
                $batch->judul_pengajuan = "Penggajian Pegawai Periode {$periode}";
                $batch->jenis_pengajuan = 'lainnya';
                $batch->kategori_pengajuan = 'non_barang';
                $batch->pemohon_id = auth()->id();
            }
            $batch->deskripsi = "Batch penggajian SIMPEG periode {$periode} ({$rows->count()} pegawai). Rincian per pegawai pada items.";
            $batch->nominal_diajukan = $total;
            $batch->nominal_disetujui = 0;
            $batch->status = 'pending_keuangan';
            $batch->catatan_penolakan = null;
            $batch->save();

            // Susun ulang rincian per pegawai agar pengajuan ulang selalu sinkron.
            PengajuanItem::where('pengajuan_id', $batch->id)->delete();
            foreach ($rows as $gaji) {
                $nama = $gaji->pegawai?->nama_lengkap ?? "Pegawai #{$gaji->pegawai_id}";
                $nip = $gaji->pegawai?->nip ?? '-';
                PengajuanItem::create([
                    'pengajuan_id' => $batch->id,
                    'gaji_pegawai_id' => $gaji->id,
                    'nama_barang' => "{$nama} ({$nip})",
                    'qty' => 1,
                    'satuan' => 'orang',
                    'harga_satuan' => (float) $gaji->gaji_bersih,
                    'subtotal' => (float) $gaji->gaji_bersih,
                    'keterangan' => "Slip #{$gaji->id} periode {$periode}",
                ]);
                $gaji->update([
                    'status_transfer' => 'submitted_to_sikeu',
                    'submitted_at' => now(),
                ]);
            }

            $bundles = \App\Models\Simpeg\PresensiPeriode::where('bulan_tahun', $periode)
                ->orWhere('nama_periode', 'like', "%{$periode}%")
                ->get();
            foreach ($bundles as $b) {
                $oldBundleValues = $b->getOriginal();
                $b->update(['status_pembayaran' => 'submitted_to_sikeu']);
                $newBundleValues = $b->getChanges();
                try {
                    AuditLogService::record(
                        module: 'SIKEU',
                        action: 'update',
                        tableName: 'simpeg_presensi_periode',
                        recordId: $b->id,
                        oldValues: $oldBundleValues,
                        newValues: $newBundleValues,
                        request: $request
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('AuditLog submit presensi ke SIKEU gagal: ' . $e->getMessage());
                }
            }

            return $batch->fresh(['items', 'unitKas']);
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'create',
                    tableName: 'sikeu_pengajuan_pencairan_kas',
                    recordId: $pengajuan->id,
                    newValues: ['sumber_type' => $pengajuan->sumber_type, 'sumber_id' => $pengajuan->sumber_id, 'nominal' => (float) $pengajuan->nominal_diajukan],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog batch gaji dilewati: ' . $e->getMessage());
            }
        }

        return $pengajuan->load(['items.gajiPegawai.pegawai', 'unitKas']);
    }

    /**
     * Pencairan batch gaji: kas didebet sekali (total bersih), jurnal akrual
     * diterbitkan per pegawai via JurnalSikeuService, slip ditandai paid.
     */
    protected function cairkanBatchGaji(PengajuanPencairanKas $pengajuan, array $data, ?Request $request = null): PengajuanPencairanKas
    {
        $unitKas = UnitKas::find((int) ($data['unit_kas_id'] ?? $pengajuan->unit_kas_id ?? 0));
        if (!$unitKas || !$unitKas->status) {
            throw new \InvalidArgumentException('Pilih unit kas sumber dana yang aktif untuk pencairan gaji.');
        }
        if (\App\Services\Sikeu\TutupKasService::isTerkunci((int) $unitKas->id, (string) ($data['tanggal_pencairan'] ?? now()->toDateString()))) {
            throw new \RuntimeException('Unit kas sudah tutup buku pada tanggal pencairan. Pencairan gaji tidak diizinkan.');
        }

        $items = PengajuanItem::with('gajiPegawai.pegawai')
            ->where('pengajuan_id', $pengajuan->id)
            ->whereNotNull('gaji_pegawai_id')
            ->get();
        if ($items->isEmpty()) {
            throw new \RuntimeException('Batch gaji tidak memiliki rincian pegawai.');
        }

        $total = (float) $items->sum('subtotal');
        $nominal = (float) ($data['nominal_cair'] ?? $pengajuan->nominal_disetujui);
        if (abs($nominal - $total) > 0.01) {
            throw new \InvalidArgumentException('Nominal cair batch gaji harus sama dengan total gaji bersih.');
        }

        $saldoSebelum = (float) $unitKas->saldo_saat_ini;
        if ($nominal > $saldoSebelum) {
            throw ValidationException::withMessages([
                'nominal' => ['Saldo unit kas tidak mencukupi untuk pencairan gaji ini.'],
            ]);
        }
        $unitKas->decrement('saldo_saat_ini', $nominal);

        TransaksiKasUnit::create([
            'unit_kas_id' => $unitKas->id,
            'pengajuan_pencairan_id' => $pengajuan->id,
            'kode_transaksi' => 'CAIR-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
            'jenis_transaksi' => 'kredit_pengeluaran',
            'nominal' => $nominal,
            'saldo_sebelum' => $saldoSebelum,
            'saldo_sesudah' => $saldoSebelum - $nominal,
            'keterangan' => 'Pencairan batch gaji: ' . $pengajuan->nomor_pengajuan,
            'tanggal_transaksi' => $data['tanggal_pencairan'] ?? now()->toDateString(),
        ]);

        $buktiPath = $pengajuan->bukti_pencairan_path;
        if ($request && $request->hasFile('bukti_pencairan')) {
            $buktiPath = $this->simpanFile($request->file('bukti_pencairan'), 'sikeu/pencairan_gaji');
        }

        foreach ($items as $item) {
            $gaji = $item->gajiPegawai;
            if (!$gaji || $gaji->status_transfer === 'paid') {
                continue;
            }
            $jurnal = \App\Services\Sikeu\JurnalSikeuService::jurnalGajiPegawai($gaji, $unitKas);
            $gaji->update([
                'status_transfer' => 'paid',
                'tanggal_transfer' => $data['tanggal_pencairan'] ?? now()->toDateString(),
                'jurnal_id' => $jurnal->id,
            ]);

            try {
                app(\App\Services\Simpeg\SuratPeringatanService::class)->checkAndGenerateSpForGaji($gaji);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal memproses SP keterlambatan saat pencairan batch: ' . $e->getMessage());
            }
        }

        $pengajuan->update([
            'unit_kas_id' => $unitKas->id,
            'status' => 'dicairkan',
            'tanggal_pencairan' => $data['tanggal_pencairan'] ?? now()->toDateString(),
            'bukti_pencairan_path' => $buktiPath,
            'kanal' => $pengajuan->kanal ?? $unitKas?->kanal,
            'referensi_eksternal' => $data['referensi_eksternal'] ?? $pengajuan->referensi_eksternal,
        ]);

        $bundles = \App\Models\Simpeg\PresensiPeriode::where('bulan_tahun', $pengajuan->sumber_id)
            ->orWhere('nama_periode', 'like', "%{$pengajuan->sumber_id}%")
            ->get();
        foreach ($bundles as $b) {
            $oldBundleValues = $b->getOriginal();
            $b->update([
                'status_pembayaran' => 'paid',
                'is_locked' => true,
            ]);
            $newBundleValues = $b->getChanges();
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'update',
                    tableName: 'simpeg_presensi_periode',
                    recordId: $b->id,
                    oldValues: $oldBundleValues,
                    newValues: $newBundleValues,
                    request: $request
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog presensi cair gagal: ' . $e->getMessage());
            }
        }

        return $pengajuan->fresh(['items.gajiPegawai.pegawai', 'unitKas']);
    }

    /**
     * Approval bertahap. Urutan barang: pending_sarpras -> pending_keuangan -> pending_direktur -> disetujui.
     * Non-barang: pending_keuangan -> pending_direktur -> disetujui.
     */
    public function approve(PengajuanPencairanKas $pengajuan, string $aksi, ?string $catatan, ?Request $request = null, array $extra = []): PengajuanPencairanKas
    {
        $tahapSaatIni = $pengajuan->status;
        $roleMap = [
            'pending_sarpras' => 'sarpras',
            'pending_keuangan' => 'keuangan',
            'pending_direktur' => 'direktur',
        ];

        if (!isset($roleMap[$tahapSaatIni])) {
            throw new \RuntimeException("Pengajuan status '{$tahapSaatIni}' tidak dapat di-approval.");
        }

        $role = $roleMap[$tahapSaatIni];

        $pengajuan = DB::transaction(function () use ($pengajuan, $aksi, $catatan, $tahapSaatIni, $role) {
            $userId = auth()->id();

            ApprovalHistoryPencairan::create([
                'pengajuan_id' => $pengajuan->id,
                'user_id' => $userId,
                'role_approver' => $role,
                'status_action' => $aksi === 'approve' ? 'approved' : 'rejected',
                'catatan' => $catatan,
            ]);

            if ($aksi === 'reject') {
                $pengajuan->update([
                    'status' => 'ditolak',
                    'catatan_penolakan' => $catatan,
                ]);
                // Batch gaji yang ditolak: kembalikan slip ke draft agar SIMPEG
                // bisa koreksi lalu mengajukan ulang periode yang sama.
                if ($pengajuan->sumber_type === PengajuanPencairanKas::SUMBER_GAJI_SIMPEG) {
                    $gajiIds = PengajuanItem::where('pengajuan_id', $pengajuan->id)
                        ->whereNotNull('gaji_pegawai_id')
                        ->pluck('gaji_pegawai_id')
                        ->all();
                    if (!empty($gajiIds)) {
                        GajiPegawai::whereIn('id', $gajiIds)->update([
                            'status_transfer' => 'draft',
                            'submitted_at' => null,
                        ]);
                    }
                    $bundles = \App\Models\Simpeg\PresensiPeriode::where('bulan_tahun', $pengajuan->sumber_id)
                        ->orWhere('nama_periode', 'like', "%{$pengajuan->sumber_id}%")
                        ->get();
                    foreach ($bundles as $b) {
                        $oldBundleValues = $b->getOriginal();
                        $b->update(['status_pembayaran' => 'draft']);
                        $newBundleValues = $b->getChanges();
                        try {
                            AuditLogService::record(
                                module: 'SIKEU',
                                action: 'update',
                                tableName: 'simpeg_presensi_periode',
                                recordId: $b->id,
                                oldValues: $oldBundleValues,
                                newValues: $newBundleValues,
                                request: $request
                            );
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('AuditLog reset presensi reject gagal: ' . $e->getMessage());
                        }
                    }
                }
            } else {
                if ($tahapSaatIni === 'pending_sarpras') {
                    $pengajuan->update([
                        'approved_sarpras_by' => $userId,
                        'approved_sarpras_at' => now(),
                        'status' => 'pending_keuangan',
                    ]);
                } elseif ($tahapSaatIni === 'pending_keuangan') {
                    $updateData = [
                        'approved_keuangan_by' => $userId,
                        'approved_keuangan_at' => now(),
                        'status' => 'pending_direktur',
                    ];
                    if (!empty($extra['unit_kas_id'])) {
                        $unitKas = UnitKas::find((int) $extra['unit_kas_id']);
                        if (!$unitKas || !$unitKas->status) {
                            throw new \InvalidArgumentException('Unit kas sumber dana tidak valid / tidak aktif.');
                        }
                        $updateData['unit_kas_id'] = $unitKas->id;
                    }
                    if (isset($extra['nominal_disetujui']) && $extra['nominal_disetujui'] !== '' && $extra['nominal_disetujui'] !== null) {
                        $updateData['nominal_disetujui'] = (float) $extra['nominal_disetujui'];
                    }
                    $pengajuan->update($updateData);
                } elseif ($tahapSaatIni === 'pending_direktur') {
                    $pengajuan->update([
                        'approved_direktur_by' => $userId,
                        'approved_direktur_at' => now(),
                        'nominal_disetujui' => ((float) $pengajuan->nominal_disetujui) > 0 ? $pengajuan->nominal_disetujui : $pengajuan->nominal_diajukan,
                        'status' => 'disetujui',
                    ]);
                }
            }

            return $pengajuan->fresh(['items', 'fakultas', 'ruangan', 'unitKas', 'historyApproval']);
        });

        // Audit log di luar transaksi agar tidak me-rollback approval.
        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: $aksi,
                tableName: 'sikeu_pengajuan_pencairan_kas',
                recordId: $pengajuan->id,
                oldValues: ['status' => $tahapSaatIni],
                newValues: [
                    'status' => $pengajuan->status,
                    'role' => $role,
                    'unit_kas_id' => $pengajuan->unit_kas_id,
                ],
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog approval pengajuan dilewati: ' . $e->getMessage());
        }

        return $pengajuan->fresh(['items', 'fakultas', 'ruangan', 'unitKas', 'historyApproval']);
    }

    /**
     * Pencairan manual oleh keuangan setelah disetujui direktur.
     */
    public function cairkan(PengajuanPencairanKas $pengajuan, array $data, ?Request $request = null): PengajuanPencairanKas
    {
        $pengajuan = DB::transaction(function () use ($pengajuan, $data, $request) {
            if ($pengajuan->status !== 'disetujui') {
                throw new \RuntimeException('Pencairan hanya untuk pengajuan berstatus disetujui.');
            }

            // Batch gaji: satu kas keluar + jurnal akrual per pegawai (tanpa jurnal operasional umum).
            if ($pengajuan->sumber_type === PengajuanPencairanKas::SUMBER_GAJI_SIMPEG) {
                return $this->cairkanBatchGaji($pengajuan, $data, $request);
            }

            $nominal = (float) ($data['nominal_cair'] ?? $pengajuan->nominal_disetujui);
            if ($nominal <= 0 || $nominal > (float) $pengajuan->nominal_disetujui) {
                throw new \InvalidArgumentException('Nominal cair tidak valid.');
            }

            $buktiPath = $pengajuan->bukti_pencairan_path;
            if ($request && $request->hasFile('bukti_pencairan')) {
                $buktiPath = $this->simpanFile($request->file('bukti_pencairan'), 'sikeu/pencairan_operasional');
            }

            // Keuangan wajib menentukan sumber dana saat pencairan
            // (pengaju boleh kosongkan unit kas; kolom DB sudah nullable).
            $unitKasId = !empty($data['unit_kas_id']) ? (int) $data['unit_kas_id'] : (int) ($pengajuan->unit_kas_id ?? 0);
            if ($unitKasId <= 0) {
                throw new \InvalidArgumentException('Tentukan unit kas sumber dana pencairan.');
            }
            $unitKas = UnitKas::find($unitKasId);
            if (!$unitKas || !$unitKas->status) {
                throw new \InvalidArgumentException('Sumber dana pencairan tidak valid / tidak aktif.');
            }
            if (\App\Services\Sikeu\TutupKasService::isTerkunci((int) $unitKas->id, (string) ($data['tanggal_pencairan'] ?? now()->toDateString()))) {
                throw new \RuntimeException('Unit kas sudah tutup buku pada tanggal pencairan. Pencairan tidak diizinkan.');
            }
            $pengajuan->unit_kas_id = $unitKas->id;

            $saldoSebelum = (float) $unitKas->saldo_saat_ini;
            if ($nominal > $saldoSebelum) {
                // Pengecekan saldo memakai ValidationException agar client
                // menerima 422 dengan pesan pada field, bukan 500.
                throw ValidationException::withMessages([
                    'nominal' => ['Saldo unit kas tidak mencukupi untuk pencairan operasional ini.'],
                ]);
            }
            $unitKas->decrement('saldo_saat_ini', $nominal);

            TransaksiKasUnit::create([
                'unit_kas_id' => $unitKas->id,
                'pengajuan_pencairan_id' => $pengajuan->id,
                'kode_transaksi' => 'CAIR-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                'jenis_transaksi' => 'kredit_pengeluaran',
                'nominal' => $nominal,
                'saldo_sebelum' => $saldoSebelum,
                'saldo_sesudah' => $saldoSebelum - $nominal,
                'keterangan' => 'Pencairan operasional: ' . $pengajuan->nomor_pengajuan,
                'tanggal_transaksi' => $data['tanggal_pencairan'] ?? now()->toDateString(),
            ]);

            // Jurnal akrual pencairan: Dr Beban Operasional / Cr Kas kanal unit kas.
            // Reimbursement (RMB-*) memakai jenis_sumber 'reimbursement' (JRN-RMB)
            // agar terpisah dari pencairan biasa dan bisa difilter di akuntansi.
            $akunKasCair = \App\Services\Sikeu\JurnalSikeuService::akunKasUnit($unitKas, '101.01');
            $isReimbursement = ($pengajuan->jenis_pengajuan === 'reimbursement') || !empty($pengajuan->parent_pengajuan_id);
            if ($isReimbursement) {
                $parentNomor = $pengajuan->parent?->nomor_pengajuan
                    ?? $pengajuan->referensi_eksternal
                    ?? '-';
                \App\Services\Sikeu\JurnalSikeuService::jurnalReimbursement(
                    $pengajuan->id,
                    $nominal,
                    'Reimbursement ' . $pengajuan->nomor_pengajuan . ' atas ' . $parentNomor . ' - ' . $pengajuan->judul_pengajuan,
                    $unitKas
                );
            } else {
                AutoJournalService::recordDisbursementJournal(
                    'OPERASIONAL',
                    $pengajuan->id,
                    $nominal,
                    'Pencairan operasional ' . $pengajuan->nomor_pengajuan . ' - ' . $pengajuan->judul_pengajuan,
                    '502.01',
                    $akunKasCair->kode_akun
                );
            }

            $pengajuan->update([
                'status' => 'dicairkan',
                'nama_bank_penerima' => $data['nama_bank_penerima'] ?? $pengajuan->nama_bank_penerima,
                'nomor_rekening_penerima' => $data['nomor_rekening_penerima'] ?? $pengajuan->nomor_rekening_penerima,
                'nama_rekening_penerima' => $data['nama_rekening_penerima'] ?? $pengajuan->nama_rekening_penerima,
                'tanggal_pencairan' => $data['tanggal_pencairan'] ?? now()->toDateString(),
                'bukti_pencairan_path' => $buktiPath,
                'kanal' => $pengajuan->kanal ?? $unitKas?->kanal,
                'referensi_eksternal' => $data['referensi_eksternal'] ?? $pengajuan->referensi_eksternal,
            ]);

            // Sinkronisasi status_pencairan ke SIMPEG jika ini adalah surat tugas
            if ($pengajuan->kanal === 'simpeg_surat_tugas') {
                \App\Models\Simpeg\SuratTugas::where('sikeu_pencairan_id', $pengajuan->id)
                    ->update(['status_pencairan' => 'dicairkan']);
            }

            // Sinkronisasi status ke SINAPRA jika ini adalah pengadaan barang
            if ($pengajuan->kanal === 'sinapra_pengadaan' || str_starts_with($pengajuan->referensi_eksternal ?? '', 'sinapra_pengadaan:')) {
                $query = \App\Models\PengajuanPengadaan::where('sikeu_pencairan_id', $pengajuan->id);
                if (str_starts_with($pengajuan->referensi_eksternal ?? '', 'sinapra_pengadaan:')) {
                    $parts = explode(':', $pengajuan->referensi_eksternal);
                    if (isset($parts[1]) && is_numeric($parts[1])) {
                        $query->orWhere('id', (int) $parts[1]);
                    }
                }
                $query->update([
                    'status' => 'proses_pengadaan',
                    'sikeu_pencairan_id' => $pengajuan->id,
                ]);
            }

            // Sinkronisasi status pencairan ke SIPPM jika ini adalah bundle Hibah Internal / Hibah Publikasi (SIPPM)
            if (
                $pengajuan->sumber_type === PengajuanPencairanKas::SUMBER_HIBAH_SIPPM
                || $pengajuan->kanal === 'sippm_hibah'
                || $pengajuan->kanal === 'sippm_hibah_publikasi'
            ) {
                $pencairanItems = \App\Models\Sippm\PencairanDanaHibah::with('kontrak')
                    ->where('sikeu_pengajuan_id', $pengajuan->id)
                    ->get();

                $monevService = app(\App\Services\Sippm\MonevHibahService::class);
                $actor = $request?->user();

                foreach ($pencairanItems as $pencairan) {
                    $pencairan->update([
                        'status' => 'cair',
                        'status_termin' => 'already_disburse',
                        'tgl_cair' => $data['tanggal_pencairan'] ?? now()->toDateString(),
                        'bukti_transfer' => $pengajuan->bukti_pencairan_path,
                    ]);

                    if ((int) $pencairan->termin_ke === 1 && $pencairan->kontrak) {
                        $monevService->ensureMonevForDisbursedProposal($pencairan->kontrak, $actor);
                    }
                }

                $hibahPublikasis = \App\Models\Sippm\HibahPublikasi::with('user')
                    ->where('sikeu_pengajuan_id', $pengajuan->id)
                    ->get();

                foreach ($hibahPublikasis as $hibahPub) {
                    $hibahPub->update([
                        'status' => \App\Models\Sippm\HibahPublikasi::STATUS_CAIR,
                        'tgl_cair' => $data['tanggal_pencairan'] ?? now()->toDateString(),
                        'bukti_transfer_path' => $pengajuan->bukti_pencairan_path,
                    ]);

                    $hibahPubId = $hibahPub->id;
                    DB::afterCommit(function () use ($hibahPubId): void {
                        try {
                            $hp = \App\Models\Sippm\HibahPublikasi::with('user')->find($hibahPubId);
                            if (! $hp || ! $hp->user) {
                                return;
                            }
                            $moduleId = \App\Models\Module::query()->where('code', 'sippm')->value('id');
                            $slug = $hp->jenis_hibah === \App\Models\Sippm\HibahPublikasi::JENIS_KEWAJIBAN_LK ? 'kewajiban-lk' : 'syarat-lk-gb';
                            $jenisLabel = \App\Models\Sippm\HibahPublikasi::JENIS_LABELS[$hp->jenis_hibah] ?? $hp->jenis_hibah;
                            $nominalStr = 'Rp ' . number_format((float) $hp->nominal_disetujui, 0, ',', '.');

                            app(\App\Services\Notifications\SystemNotificationService::class)->create($hp->user, [
                                'module_id' => $moduleId,
                                'type' => 'hibah_publikasi_cair',
                                'title' => "Dana {$jenisLabel} Dicairkan: {$hp->kode_pengajuan}",
                                'message' => "Dana {$jenisLabel} sebesar {$nominalStr} untuk \"{$hp->judul_publikasi_snapshot}\" telah dicairkan oleh SIKEU.",
                                'url' => "/sippm/hibah-publikasi/{$slug}/{$hp->id}",
                                'entity_type' => 'hibah_publikasi',
                                'entity_id' => $hp->id,
                                'priority' => 'high',
                                'dedup_key' => "hp_cair_{$hp->id}",
                            ]);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('Gagal mengirim notifikasi pencairan hibah publikasi: ' . $e->getMessage());
                        }
                    });
                }
            }

            return $pengajuan->fresh(['items', 'unitKas']);
        });

        try {
            AuditLogService::record(
                module: 'SIKEU',
                action: 'pencairan',
                tableName: 'sikeu_pengajuan_pencairan_kas',
                recordId: $pengajuan->id,
                newValues: [
                    'nominal' => (float) ($data['nominal_cair'] ?? $pengajuan->nominal_disetujui),
                    'unit_kas_id' => $pengajuan->unit_kas_id,
                ],
                request: $request,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog pencairan operasional dilewati: ' . $e->getMessage());
        }

        return $pengajuan;
    }

    /**
     * Buat pengajuan reimbursement atas selisih kurang bayar LPJ pengajuan asal.
     * Anak memakai nomor RMB-*, jenis 'reimbursement', kategori 'non_barang',
     * status awal 'pending_keuangan', ter-link via parent_pengajuan_id sehingga
     * keuangan bisa melacak LPJ mana yang belum diajukan reimburse-nya.
     */
    public function ajukanReimbursement(PengajuanPencairanKas $asal, array $data, ?Request $request = null): PengajuanPencairanKas
    {
        $pengajuan = DB::transaction(function () use ($asal, $data, $request) {
            $asal = $asal->fresh(['lpj']);
            $lpj = LaporanBuktiPelaksanaan::where('pengajuan_id', $asal->id)->latest('id')->first();

            $cair = (float) ($asal->nominal_disetujui ?: ($lpj?->nominal_dicairkan ?? 0));
            $realisasi = (float) ($lpj?->total_realisasi ?? $asal->total_realisasi);
            $kurang = $realisasi - $cair;
            if ($kurang <= 0) {
                throw new \RuntimeException('Pengajuan asal tidak memiliki selisih kurang bayar (realisasi tidak melebihi pencairan).');
            }

            $nominal = isset($data['nominal_diajukan']) && (float) $data['nominal_diajukan'] > 0
                ? (float) $data['nominal_diajukan']
                : $kurang;
            if ($nominal <= 0 || $nominal > $kurang + 0.009) {
                throw new \InvalidArgumentException('Nominal reimbursement tidak valid (maks Rp ' . number_format($kurang, 0, ',', '.') . ').');
            }

            $aktif = PengajuanPencairanKas::where('parent_pengajuan_id', $asal->id)
                ->whereNotIn('status', ['ditolak'])
                ->exists();
            if ($aktif) {
                throw new \RuntimeException('Sudah ada pengajuan reimbursement aktif untuk LPJ ini.');
            }

            $unitKasId = $data['unit_kas_id'] ?? $asal->unit_kas_id;
            $unitKas = $unitKasId ? UnitKas::find($unitKasId) : null;
            if ($unitKasId && (!$unitKas || !$unitKas->status)) {
                throw new \InvalidArgumentException('Unit kas pembayar reimbursement tidak valid / tidak aktif.');
            }

            $lampiranPath = null;
            if ($request && $request->hasFile('file_lampiran')) {
                $lampiranPath = app(\App\Services\Storage\FileStorageService::class)->store(
                    $request->file('file_lampiran'),
                    'sikeu/pengajuan_operasional',
                    private: true
                );
            }

            $anak = PengajuanPencairanKas::create([
                'nomor_pengajuan' => 'RMB-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                'unit_kas_id' => $unitKas?->id,
                'fakultas_id' => $asal->fakultas_id,
                'ruangan_id' => $asal->ruangan_id,
                'pemohon_id' => auth()->id() ?? $asal->pemohon_id,
                'judul_pengajuan' => 'Reimbursement: ' . $asal->judul_pengajuan,
                'deskripsi' => $data['deskripsi'] ?? ('Klaim kurang bayar LPJ ' . $asal->nomor_pengajuan . ' sebesar Rp ' . number_format($kurang, 0, ',', '.') . '.'),
                'nominal_diajukan' => $nominal,
                'nominal_disetujui' => 0,
                'parent_pengajuan_id' => $asal->id,
                'referensi_eksternal' => 'reimburse:' . $asal->nomor_pengajuan,
                'jenis_pengajuan' => 'reimbursement',
                'kategori_pengajuan' => 'non_barang',
                'nama_bank_penerima' => $data['nama_bank_penerima'] ?? $asal->nama_bank_penerima,
                'nomor_rekening_penerima' => $data['nomor_rekening_penerima'] ?? $asal->nomor_rekening_penerima,
                'nama_rekening_penerima' => $data['nama_rekening_penerima'] ?? $asal->nama_rekening_penerima,
                'kanal' => $asal->kanal,
                'file_lampiran' => $lampiranPath,
                'status' => 'pending_keuangan',
            ]);

            return $anak->fresh(['items', 'fakultas', 'ruangan', 'unitKas', 'parent']);
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'create',
                    tableName: 'sikeu_pengajuan_pencairan_kas',
                    recordId: $pengajuan->id,
                    newValues: $pengajuan->toArray(),
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog reimbursement dilewati: ' . $e->getMessage());
            }
        }

        return $pengajuan;
    }

    /**
     * Keuangan menentukan unit kas dan nominal panjar untuk pengajuan surat tugas SIMPEG (Tahap 3).
     */
    public function setujuiPanjarSimpeg(PengajuanPencairanKas $pengajuan, array $data, ?Request $request = null): PengajuanPencairanKas
    {
        $pengajuan = DB::transaction(function () use ($pengajuan, $data) {
            $unitKas = UnitKas::findOrFail($data['unit_kas_id']);
            if (!$unitKas->status) {
                throw new \InvalidArgumentException('Unit kas yang dipilih tidak aktif.');
            }

            $nominal = (float) $data['nominal_disetujui'];
            if ($nominal <= 0) {
                throw new \InvalidArgumentException('Nominal panjar disetujui harus lebih dari nol.');
            }

            $userId = auth()->id();

            $pengajuan->update([
                'unit_kas_id' => $unitKas->id,
                'nominal_disetujui' => $nominal,
                'status' => 'menunggu_konfirmasi_pegawai',
                'approved_keuangan_by' => $userId,
                'approved_keuangan_at' => now(),
            ]);

            // Catat history
            ApprovalHistoryPencairan::create([
                'pengajuan_id' => $pengajuan->id,
                'user_id' => $userId,
                'role_approver' => 'keuangan',
                'status_action' => 'approved',
                'catatan' => $data['catatan'] ?? 'Panjar disetujui dari kas: ' . $unitKas->nama_kas . ' sebesar Rp ' . number_format($nominal, 0, ',', '.'),
            ]);

            // Update item nominal disetujui
            PengajuanItem::where('pengajuan_id', $pengajuan->id)->update([
                'harga_satuan' => $nominal,
                'subtotal' => $nominal,
            ]);

            // Sinkronisasi ke modul SIMPEG: nominal_disetujui dan status_pencairan
            \App\Models\Simpeg\SuratTugas::where('sikeu_pencairan_id', $pengajuan->id)->update([
                'nominal_disetujui' => $nominal,
                'status_pencairan' => 'panjar_disetujui',
            ]);

            return $pengajuan->fresh(['items', 'unitKas', 'suratTugas.pegawai']);
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'approve_panjar_simpeg',
                    tableName: 'sikeu_pengajuan_pencairan_kas',
                    recordId: $pengajuan->id,
                    newValues: ['nominal_disetujui' => $pengajuan->nominal_disetujui, 'unit_kas_id' => $pengajuan->unit_kas_id],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog approve panjar dilewati: ' . $e->getMessage());
            }
        }

        return $pengajuan;
    }

    /**
     * Keuangan memverifikasi dan menutup transaksi pengajuan dinas SIMPEG setelah LPJ & selisih dana beres (Tahap 8).
     */
    public function tutupLpjSimpeg(PengajuanPencairanKas $pengajuan, array $data, ?Request $request = null): PengajuanPencairanKas
    {
        if (in_array($pengajuan->status, ['selesai', 'ditolak'], true)) {
            throw new \RuntimeException("Pengajuan berstatus '{$pengajuan->status}' tidak dapat ditutup ulang.");
        }

        $pengajuan = DB::transaction(function () use ($pengajuan, $data, $request) {
            $userId = auth()->id();

            // Hitung selisih realisasi belanja vs dana panjar
            $panjar = (float) ($pengajuan->nominal_disetujui ?? 0);
            $realisasi = (float) ($pengajuan->total_realisasi ?? 0);
            $selisih = $panjar - $realisasi; // > 0: lebih bayar (kembali ke kas), < 0: kurang bayar (reimburse dari SIKEU)

            if ($selisih < 0) {
                $tipePelunasan = 'reimbursement';
                $nominalPelunasan = isset($data['nominal_pelunasan']) && (float) $data['nominal_pelunasan'] > 0
                    ? (float) $data['nominal_pelunasan']
                    : abs($selisih);
            } elseif ($selisih > 0) {
                $tipePelunasan = 'pengembalian_lebih_bayar';
                $nominalPelunasan = isset($data['nominal_pelunasan']) && (float) $data['nominal_pelunasan'] > 0
                    ? (float) $data['nominal_pelunasan']
                    : $selisih;
            } else {
                $tipePelunasan = 'nihil';
                $nominalPelunasan = 0;
            }

            $buktiPelunasanPath = null;
            if ($request && $request->hasFile('file_bukti_pelunasan')) {
                $buktiPelunasanPath = $this->simpanFile($request->file('file_bukti_pelunasan'), 'sikeu/bukti_pelunasan');
            }

            $updatePengajuan = [
                'status' => 'selesai',
                'tipe_pelunasan' => $tipePelunasan,
                'nominal_pelunasan' => $nominalPelunasan,
            ];
            if ($buktiPelunasanPath) {
                $updatePengajuan['bukti_pelunasan_path'] = $buktiPelunasanPath;
            }
            $pengajuan->update($updatePengajuan);

            ApprovalHistoryPencairan::create([
                'pengajuan_id' => $pengajuan->id,
                'user_id' => $userId,
                'role_approver' => 'keuangan',
                'status_action' => 'approved',
                'catatan' => $data['catatan'] ?? 'LPJ perjalanan dinas telah diverifikasi dan kasbon ditutup (selesai).',
            ]);

            // Sinkronisasi ke SIMPEG
            $updateSurat = [
                'status_pencairan' => 'selesai',
                'status' => 'selesai',
                'tipe_pelunasan' => $tipePelunasan,
                'nominal_pelunasan' => $nominalPelunasan,
            ];
            if ($buktiPelunasanPath) {
                $updateSurat['bukti_pelunasan_path'] = $buktiPelunasanPath;
            }
            \App\Models\Simpeg\SuratTugas::where('sikeu_pencairan_id', $pengajuan->id)->update($updateSurat);

            return $pengajuan->fresh(['items', 'unitKas', 'suratTugas.pegawai']);
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'tutup_lpj_simpeg',
                    tableName: 'sikeu_pengajuan_pencairan_kas',
                    recordId: $pengajuan->id,
                    newValues: [
                        'status' => 'selesai',
                        'tipe_pelunasan' => $pengajuan->tipe_pelunasan,
                        'nominal_pelunasan' => $pengajuan->nominal_pelunasan,
                    ],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog tutup lpj dilewati: ' . $e->getMessage());
            }
        }

        return $pengajuan;
    }

    /**
     * LPJ oleh pengaju: upload nota, hitung sisa, opsi tambahan pembelian / bukti transfer kembali.
     */
    public function simpanLpj(PengajuanPencairanKas $pengajuan, array $data, ?Request $request = null): LaporanBuktiPelaksanaan
    {
        $lpj = DB::transaction(function () use ($pengajuan, $data, $request) {
            if (!in_array($pengajuan->status, ['dicairkan', 'lpj_pending'])) {
                throw new \RuntimeException('LPJ hanya untuk pengajuan yang sudah dicairkan.');
            }

            $nominalCair = (float) $pengajuan->nominal_disetujui;
            $realisasi = (float) $data['total_realisasi'];

            $tambahanTotal = 0;
            foreach (($data['tambahan'] ?? []) as $t) {
                $tambahanTotal += (float) $t['qty'] * (float) $t['harga_satuan'];
            }
            $totalPakai = $realisasi + $tambahanTotal;
            // Defisit (total realisasi melebihi nominal cair) diizinkan dan
            // dicatat sebagai sisa negatif = kurang bayar dasar reimbursement.
            $sisa = $nominalCair - $totalPakai;

            $metode = $data['metode_sisa'] ?? 'belum_ditentukan';
            if ($sisa > 0 && $metode === 'belum_ditentukan') {
                throw new \InvalidArgumentException('Sisa dana wajib memilih metode: kembali_transfer / pakai_lagi.');
            }
            if ($sisa <= 0) {
                // Defisit (kurang bayar) atau impas: tidak ada pengembalian sisa.
                $metode = 'belum_ditentukan';
            }

            $notaPath = null;
            if ($request && $request->hasFile('file_nota_kuitansi')) {
                $notaPath = $this->simpanFile($request->file('file_nota_kuitansi'), 'sikeu/lpj_operasional');
            }
            $kembaliPath = null;
            if ($request && $request->hasFile('bukti_pengembalian')) {
                $kembaliPath = $this->simpanFile($request->file('bukti_pengembalian'), 'sikeu/lpj_pengembalian');
            }
            if ($metode === 'kembali_transfer' && !$kembaliPath && !$request?->input('bukti_pengembalian_path')) {
                throw new \InvalidArgumentException('Bukti transfer pengembalian wajib diunggah.');
            }

            $lpj = LaporanBuktiPelaksanaan::updateOrCreate(
                ['pengajuan_id' => $pengajuan->id],
                [
                    'sumber_tipe' => 'pengajuan_pencairan',
                    'sumber_id' => $pengajuan->id,
                    'nomor_bukti' => 'LPJ-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                    'tanggal_pelaksanaan' => $data['tanggal_pelaksanaan'],
                    'total_realisasi' => $totalPakai,
                    'nominal_dicairkan' => $nominalCair,
                    'sisa_nominal' => $sisa,
                    'metode_sisa' => $metode,
                    'file_nota_kuitansi' => $notaPath ?? LaporanBuktiPelaksanaan::where('pengajuan_id', $pengajuan->id)->value('file_nota_kuitansi'),
                    'bukti_pengembalian_path' => $kembaliPath ?? LaporanBuktiPelaksanaan::where('pengajuan_id', $pengajuan->id)->value('bukti_pengembalian_path'),
                    'nomor_rekening_tujuan' => $data['nomor_rekening_tujuan'] ?? null,
                    'rincian_keterangan' => $data['rincian_keterangan'] ?? null,
                    'status_verifikasi' => 'pending',
                ]
            );

            // Sinkron rincian tambahan
            $lpj->details()->where('tipe', 'tambahan')->delete();
            $files = $request ? $request->file('tambahan_files', []) : [];
            foreach (($data['tambahan'] ?? []) as $idx => $t) {
                $buktiTambahan = null;
                if (is_array($files) && isset($files[$idx])) {
                    $buktiTambahan = $this->simpanFile($files[$idx], 'sikeu/lpj_tambahan');
                }
                LpjDetail::create([
                    'lpj_id' => $lpj->id,
                    'tipe' => 'tambahan',
                    'keterangan' => $t['keterangan'],
                    'qty' => (float) $t['qty'],
                    'satuan' => $t['satuan'] ?? 'pcs',
                    'harga_satuan' => (float) $t['harga_satuan'],
                    'subtotal' => (float) $t['qty'] * (float) $t['harga_satuan'],
                    'file_bukti_path' => $buktiTambahan,
                ]);
            }

            $pengajuan->update([
                'total_realisasi' => $totalPakai,
                'sisa_nominal' => $sisa,
                'status' => 'lpj_pending',
            ]);

            return $lpj->load('details');
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'lpj',
                    tableName: 'sikeu_laporan_bukti_pelaksanaan',
                    recordId: $lpj->id,
                    newValues: ['total' => (float) $lpj->total_realisasi, 'sisa' => (float) $lpj->sisa_nominal],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog LPJ operasional dilewati: ' . $e->getMessage());
            }
        }

        return $lpj->load('details');
    }

    /**
     * Verifikasi LPJ oleh keuangan: otomatis input jurnal realisasi.
     */
    public function verifikasiLpj(LaporanBuktiPelaksanaan $lpj, string $aksi, ?string $catatan, ?Request $request = null): LaporanBuktiPelaksanaan
    {
        $lpj = DB::transaction(function () use ($lpj, $aksi, $catatan) {
            $lpj->update([
                'status_verifikasi' => $aksi === 'approve' ? 'disetujui' : 'ditolak',
                'diverifikasi_oleh' => auth()->id(),
                'catatan_verifikasi' => $catatan,
            ]);

            $pengajuan = $lpj->pengajuan;
            if ($aksi === 'approve' && $pengajuan) {
                // Jurnal otomatis realisasi belanja
                JurnalSikeuService::jurnalRealisasiOperasional(
                    $pengajuan->id,
                    (float) $lpj->total_realisasi,
                    'Realisasi ' . $pengajuan->nomor_pengajuan . ' - ' . $pengajuan->judul_pengajuan
                );

                $pengajuan->update(['status' => 'selesai']);
            } elseif ($pengajuan) {
                $pengajuan->update(['status' => 'dicairkan']);
            }

            return $lpj->fresh(['details', 'pengajuan']);
        });

        if ($request) {
            try {
                AuditLogService::record(
                    module: 'SIKEU',
                    action: 'verifikasi_lpj',
                    tableName: 'sikeu_laporan_bukti_pelaksanaan',
                    recordId: $lpj->id,
                    newValues: ['status' => $lpj->status_verifikasi],
                    request: $request,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('AuditLog verifikasi LPJ dilewati: ' . $e->getMessage());
            }
        }

        return $lpj->fresh(['details', 'pengajuan']);
    }
}
