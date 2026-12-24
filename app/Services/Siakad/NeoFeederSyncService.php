<?php

namespace App\Services\Siakad;

use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPenugasan;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\TahunAkademik;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Krs;
use App\Models\Siakad\NilaiMahasiswa;
use App\Models\Siakad\FeederSyncLog;
use App\Models\Siakad\FeederMapping;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\RiwayatPendidikanPegawai;
use App\Services\Simpeg\PegawaiService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NeoFeederSyncService
{
    protected NeoFeederService $feederService;

    public function __construct(NeoFeederService $feederService)
    {
        $this->feederService = $feederService;
    }

    /**
     * Batch Push Biodata Mahasiswa ke Neo Feeder (InsertBiodataMahasiswa / UpdateBiodataMahasiswa)
     */
    public function syncBatchBiodataMahasiswa($userId = null)
    {
        $mahasiswas = Mahasiswa::with(['programStudi', 'user'])->get();
        $total = $mahasiswas->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'biodata_mahasiswa',
            'sync_type' => 'push',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($mahasiswas as $mhs) {
            try {
                $countryCode = $this->getFeederCountryCode($mhs);
                $record = [
                    'nama_mahasiswa' => $mhs->nama_lengkap,
                    'jenis_kelamin' => $mhs->jenis_kelamin ?: 'L',
                    'tempat_lahir' => $mhs->tempat_lahir ?: 'Indonesia',
                    'tanggal_lahir' => $mhs->tanggal_lahir?->format('Y-m-d') ?: '2004-01-01',
                    'id_agama' => $this->mapAgama($mhs->agama),
                    'nik' => $mhs->nik ?: ($countryCode === 'ID' ? '3201' . str_pad($mhs->id, 12, '0', STR_PAD_LEFT) : null),
                    'nisn' => $mhs->nisn,
                    'kewarganegaraan' => $countryCode ?: null,
                    'jalan' => $mhs->alamat ?: 'Jl. Kampus Terpadu No. 1',
                    'rt' => $mhs->rt,
                    'rw' => $mhs->rw,
                    'dusun' => $mhs->dusun,
                    'kelurahan' => $mhs->kelurahan ?: 'Kelurahan Kampus',
                    'kode_pos' => $mhs->kode_pos ?: '12345',
                    'id_jenis_tinggal' => $this->mapJenisTinggal($mhs->jenis_tinggal),
                    'id_alat_transportasi' => $this->mapTransportasi($mhs->alat_transportasi),
                    'telepon' => $mhs->telepon,
                    'handphone' => $mhs->telepon,
                    'email' => $mhs->email ?: ($mhs->user?->email ?: $mhs->nim . '@campus.ac.id'),
                    'penerima_kps' => 0,
                    'nama_ibu_kandung' => $mhs->nama_ibu_kandung ?: 'Ibu Mahasiswa',
                    'nik_ibu' => $mhs->nik_ibu,
                    'nama_ayah' => $mhs->nama_ayah,
                    'nik_ayah' => $mhs->nik_ayah,
                    'nama_wali' => $mhs->nama_wali,
                ];

                $action = $mhs->id_feeder_biodata ? 'UpdateBiodataMahasiswa' : 'InsertBiodataMahasiswa';
                $payload = ['record' => $record];
                if ($mhs->id_feeder_biodata) {
                    $payload['key'] = ['id_mahasiswa' => $mhs->id_feeder_biodata];
                }

                $res = $this->feederService->request($action, $payload);
                if (isset($res['error_code']) && $res['error_code'] !== 0) {
                    throw new \RuntimeException($res['error_desc'] ?? 'Gagal sinkronisasi biodata mahasiswa ke Neo Feeder');
                }
                $feederId = $res['data']['id_feeder'] ?? $mhs->id_feeder_biodata;
                if (empty($feederId)) {
                    throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Biodata yang valid');
                }

                $mhs->update([
                    'id_feeder_biodata' => $feederId,
                    'id_feeder' => $feederId,
                ]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'biodata_mahasiswa', 'local_id' => $mhs->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                        'error_message' => null,
                    ]
                );

                $success++;
                $details[] = ['nim' => $mhs->nim, 'nama' => $mhs->nama_lengkap, 'status' => 'success', 'feeder_id' => $feederId];
            } catch (\Exception $e) {
                $failed++;
                $details[] = ['nim' => $mhs->nim, 'nama' => $mhs->nama_lengkap, 'status' => 'failed', 'error' => $e->getMessage()];

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'biodata_mahasiswa', 'local_id' => $mhs->id],
                    [
                        'sync_status' => 'failed',
                        'error_message' => $e->getMessage(),
                    ]
                );
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Batch Push Riwayat Pendidikan Mahasiswa ke Neo Feeder (InsertRiwayatPendidikanMahasiswa)
     */
    public function syncBatchRiwayatPendidikanMahasiswa($userId = null)
    {
        $mahasiswas = Mahasiswa::with(['programStudi', 'konversiTransfer.details'])->get();
        $total = $mahasiswas->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'riwayat_pendidikan_mahasiswa',
            'sync_type' => 'push',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($mahasiswas as $mhs) {
            try {
                $bioFeederId = $mhs->id_feeder_biodata ?: $mhs->id_feeder;
                if (empty($bioFeederId)) {
                    throw new \RuntimeException("Mahasiswa {$mhs->nama_lengkap} ({$mhs->nim}) belum memiliki ID Biodata di Feeder. Sinkronkan biodata mahasiswa terlebih dahulu.");
                }
                $isTransfer = (bool) ($mhs->konversi_id || $mhs->konversiTransfer);

                $record = [
                    'id_mahasiswa' => $bioFeederId,
                    'nim' => $mhs->nim,
                    'id_jenis_daftar' => $isTransfer ? 2 : 1, // 1: Peserta Didik Baru, 2: Pindahan/Transfer
                    'id_jalur_daftar' => $this->mapJalurDaftar($mhs->jalur_masuk),
                    'id_periode_masuk' => (string)($mhs->angkatan ?: 2026) . '1',
                    'tanggal_daftar' => $mhs->tanggal_masuk?->format('Y-m-d') ?: now()->format('Y-m-d'),
                    'id_prodi' => $mhs->programStudi?->kode_prodi_dikti ?? '55201',
                    'id_pembiayaan' => 1, // 1: Mandiri
                    'biaya_masuk' => 0,
                    'sks_diakui' => $mhs->konversiTransfer?->details?->sum('sks_asal') ?? 0,
                ];

                $idPtAsal = $mhs->id_perguruan_tinggi_asal ?? $mhs->konversiTransfer?->id_perguruan_tinggi_asal ?? null;
                if (!empty($idPtAsal)) {
                    $record['id_perguruan_tinggi_asal'] = $idPtAsal;
                }
                $idProdiAsal = $mhs->id_prodi_asal ?? $mhs->konversiTransfer?->id_prodi_asal ?? null;
                if (!empty($idProdiAsal)) {
                    $record['id_prodi_asal'] = $idProdiAsal;
                }

                $action = $mhs->id_feeder_riwayat ? 'UpdateRiwayatPendidikanMahasiswa' : 'InsertRiwayatPendidikanMahasiswa';
                $payload = ['record' => $record];
                if ($mhs->id_feeder_riwayat) {
                    $payload['key'] = ['id_registrasi_mahasiswa' => $mhs->id_feeder_riwayat];
                }

                $res = $this->feederService->request($action, $payload);
                if (isset($res['error_code']) && $res['error_code'] !== 0) {
                    throw new \RuntimeException($res['error_desc'] ?? 'Gagal sinkronisasi riwayat pendidikan ke Neo Feeder');
                }
                $feederId = $res['data']['id_feeder'] ?? $mhs->id_feeder_riwayat;
                if (empty($feederId)) {
                    throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Riwayat Pendidikan yang valid');
                }

                $mhs->update(['id_feeder_riwayat' => $feederId]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'riwayat_pendidikan_mahasiswa', 'local_id' => $mhs->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                        'error_message' => null,
                    ]
                );

                $success++;
                $details[] = ['nim' => $mhs->nim, 'nama' => $mhs->nama_lengkap, 'status' => 'success', 'feeder_id' => $feederId];
            } catch (\Exception $e) {
                $failed++;
                $details[] = ['nim' => $mhs->nim, 'nama' => $mhs->nama_lengkap, 'status' => 'failed', 'error' => $e->getMessage()];

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'riwayat_pendidikan_mahasiswa', 'local_id' => $mhs->id],
                    [
                        'sync_status' => 'failed',
                        'error_message' => $e->getMessage(),
                    ]
                );
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Batch Push Data Mahasiswa ke Neo Feeder (Orkestrasi Biodata + Riwayat Pendidikan)
     */
    public function syncBatchMahasiswa($userId = null)
    {
        $bioLog = $this->syncBatchBiodataMahasiswa($userId);
        $riwayatLog = $this->syncBatchRiwayatPendidikanMahasiswa($userId);

        return $bioLog;
    }

    /**
     * Sync Single Profil Mahasiswa Langsung ke Neo Feeder (Biodata + Riwayat)
     */
    public function syncSingleMahasiswa($mahasiswaId, $userId = null)
    {
        $mhs = Mahasiswa::with(['programStudi', 'user', 'konversiTransfer.details'])->findOrFail($mahasiswaId);
        $countryCode = $this->getFeederCountryCode($mhs);

        // 1. Sync Biodata
        $bioRecord = [
            'nama_mahasiswa' => $mhs->nama_lengkap,
            'jenis_kelamin' => $mhs->jenis_kelamin ?: 'L',
            'tempat_lahir' => $mhs->tempat_lahir ?: 'Indonesia',
            'tanggal_lahir' => $mhs->tanggal_lahir?->format('Y-m-d') ?: '2004-01-01',
            'id_agama' => $this->mapAgama($mhs->agama),
            'nik' => $mhs->nik ?: ($countryCode === 'ID' ? '3201' . str_pad($mhs->id, 12, '0', STR_PAD_LEFT) : null),
            'nisn' => $mhs->nisn,
            'kewarganegaraan' => $countryCode ?: null,
            'jalan' => $mhs->alamat ?: 'Jl. Kampus Terpadu No. 1',
            'rt' => $mhs->rt,
            'rw' => $mhs->rw,
            'dusun' => $mhs->dusun,
            'kelurahan' => $mhs->kelurahan ?: 'Kelurahan Kampus',
            'kode_pos' => $mhs->kode_pos ?: '12345',
            'id_jenis_tinggal' => $this->mapJenisTinggal($mhs->jenis_tinggal),
            'id_alat_transportasi' => $this->mapTransportasi($mhs->alat_transportasi),
            'telepon' => $mhs->telepon,
            'handphone' => $mhs->telepon,
            'email' => $mhs->email ?: ($mhs->user?->email ?: $mhs->nim . '@campus.ac.id'),
            'nama_ibu_kandung' => $mhs->nama_ibu_kandung ?: 'Ibu Mahasiswa',
            'nik_ibu' => $mhs->nik_ibu,
            'nama_ayah' => $mhs->nama_ayah,
            'nik_ayah' => $mhs->nik_ayah,
            'nama_wali' => $mhs->nama_wali,
        ];

        $bioAction = $mhs->id_feeder_biodata ? 'UpdateBiodataMahasiswa' : 'InsertBiodataMahasiswa';
        $bioPayload = ['record' => $bioRecord];
        if ($mhs->id_feeder_biodata) {
            $bioPayload['key'] = ['id_mahasiswa' => $mhs->id_feeder_biodata];
        }

        $resBio = $this->feederService->request($bioAction, $bioPayload);
        if (isset($resBio['error_code']) && $resBio['error_code'] !== 0) {
            throw new \RuntimeException($resBio['error_desc'] ?? 'Gagal sinkronisasi biodata mahasiswa ke Neo Feeder');
        }
        $bioFeederId = $resBio['data']['id_feeder'] ?? $mhs->id_feeder_biodata;
        if (empty($bioFeederId)) {
            throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Biodata yang valid');
        }

        // 2. Sync Riwayat Pendidikan
        $isTransfer = (bool) ($mhs->konversi_id || $mhs->konversiTransfer);
        $riwayatRecord = [
            'id_mahasiswa' => $bioFeederId,
            'nim' => $mhs->nim,
            'id_jenis_daftar' => $isTransfer ? 2 : 1,
            'id_jalur_daftar' => $this->mapJalurDaftar($mhs->jalur_masuk),
            'id_periode_masuk' => (string)($mhs->angkatan ?: 2026) . '1',
            'tanggal_daftar' => $mhs->tanggal_masuk?->format('Y-m-d') ?: now()->format('Y-m-d'),
            'id_prodi' => $mhs->programStudi?->kode_prodi_dikti ?? '55201',
            'id_pembiayaan' => 1,
            'biaya_masuk' => 0,
            'sks_diakui' => $mhs->konversiTransfer?->details?->sum('sks_asal') ?? 0,
        ];

        $idPtAsal = $mhs->id_perguruan_tinggi_asal ?? $mhs->konversiTransfer?->id_perguruan_tinggi_asal ?? null;
        if (!empty($idPtAsal)) {
            $riwayatRecord['id_perguruan_tinggi_asal'] = $idPtAsal;
        }
        $idProdiAsal = $mhs->id_prodi_asal ?? $mhs->konversiTransfer?->id_prodi_asal ?? null;
        if (!empty($idProdiAsal)) {
            $riwayatRecord['id_prodi_asal'] = $idProdiAsal;
        }

        $riwayatAction = $mhs->id_feeder_riwayat ? 'UpdateRiwayatPendidikanMahasiswa' : 'InsertRiwayatPendidikanMahasiswa';
        $riwayatPayload = ['record' => $riwayatRecord];
        if ($mhs->id_feeder_riwayat) {
            $riwayatPayload['key'] = ['id_registrasi_mahasiswa' => $mhs->id_feeder_riwayat];
        }

        $resRiwayat = $this->feederService->request($riwayatAction, $riwayatPayload);
        if (isset($resRiwayat['error_code']) && $resRiwayat['error_code'] !== 0) {
            throw new \RuntimeException($resRiwayat['error_desc'] ?? 'Gagal sinkronisasi riwayat pendidikan ke Neo Feeder');
        }
        $riwayatFeederId = $resRiwayat['data']['id_feeder'] ?? $mhs->id_feeder_riwayat;
        if (empty($riwayatFeederId)) {
            throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Riwayat Pendidikan yang valid');
        }

        $mhs->update([
            'id_feeder_biodata' => $bioFeederId,
            'id_feeder_riwayat' => $riwayatFeederId,
            'id_feeder' => $bioFeederId,
        ]);

        FeederMapping::updateOrCreate(
            ['entity_type' => 'biodata_mahasiswa', 'local_id' => $mhs->id],
            ['feeder_id' => $bioFeederId, 'sync_status' => 'synced', 'last_synced_at' => now()]
        );

        FeederMapping::updateOrCreate(
            ['entity_type' => 'riwayat_pendidikan_mahasiswa', 'local_id' => $mhs->id],
            ['feeder_id' => $riwayatFeederId, 'sync_status' => 'synced', 'last_synced_at' => now()]
        );

        return [
            'id_feeder_biodata' => $bioFeederId,
            'id_feeder_riwayat' => $riwayatFeederId,
            'synced_at' => now()->toIso8601String(),
        ];
    }

    private function getFeederCountryCode(Mahasiswa $mahasiswa): string
    {
        $code = strtoupper(trim((string) $mahasiswa->kode_negara_kewarganegaraan));
        if (preg_match('/^[A-Z]{2}$/', $code)) {
            return $code;
        }

        $nationality = strtoupper(trim((string) $mahasiswa->kewarganegaraan));
        return $nationality === 'WNA' || str_contains($nationality, 'ASING') ? '' : 'ID';
    }

    /**
     * Batch Pencocokan Biodata Dosen ke Neo Feeder (DetailBiodataDosen by NIDN)
     * Catatan: Sesuai regulasi PDDikti, penambahan dosen baru dilarang via Web Service (Error 300).
     * Dosen harus didaftarkan di SISTER/PDDikti pusat, lalu dicocokkan NIDN-nya di sini untuk mengambil id_dosen (UUID).
     */
    public function syncBatchDosen($userId = null)
    {
        $dosens = Dosen::with('programStudi')->get();
        $total = $dosens->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'dosen',
            'sync_type' => 'pull',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($dosens as $d) {
            try {
                if (empty($d->nidn)) {
                    // Dosen baru ber-NIP lokal yang belum memiliki NIDN: lewati secara aman tanpa error
                    $details[] = [
                        'nip' => $d->nip ?: '-',
                        'nama' => $d->nama_lengkap,
                        'status' => 'skipped',
                        'message' => 'Belum memiliki NIDN (hanya aktif lokal dengan NIP: ' . ($d->nip ?: '-') . '). Dilewati dari sinkronisasi Feeder.'
                    ];
                    continue;
                }

                $res = $this->feederService->request('DetailBiodataDosen', [
                    'filter' => "nidn = '{$d->nidn}'",
                    'order' => 'nidn',
                    'limit' => 1,
                    'offset' => 0,
                ]);

                $feederId = null;
                if (isset($res['data'])) {
                    if (is_array($res['data']) && isset($res['data'][0])) {
                        $feederId = $res['data'][0]['id_dosen'] ?? $res['data'][0]['id_ptk'] ?? null;
                    } elseif (is_array($res['data'])) {
                        $feederId = $res['data']['id_dosen'] ?? $res['data']['id_feeder'] ?? null;
                    }
                }

                if (empty($feederId) && (!isset($res['error_code']) || $res['error_code'] != 0)) {
                    $errMsg = $res['error_desc'] ?? 'Tidak ditemukan ID Dosen di PDDikti Feeder';
                    throw new \Exception($errMsg);
                }

                if (empty($feederId)) {
                    throw new \Exception("NIDN {$d->nidn} tidak ditemukan di PDDikti Feeder. Pastikan dosen sudah terdaftar di SISTER.");
                }

                $d->update(['id_feeder' => $feederId]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'dosen', 'local_id' => $d->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                        'error_message' => null,
                    ]
                );

                $success++;
                $details[] = ['nidn' => $d->nidn, 'nama' => $d->nama_lengkap, 'status' => 'success', 'feeder_id' => $feederId];
            } catch (\Exception $e) {
                $failed++;
                FeederMapping::updateOrCreate(
                    ['entity_type' => 'dosen', 'local_id' => $d->id],
                    [
                        'sync_status' => 'failed',
                        'last_synced_at' => now(),
                        'error_message' => $e->getMessage(),
                    ]
                );
                $details[] = ['nidn' => $d->nidn, 'nama' => $d->nama_lengkap, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Sinkronisasi Daftar Program Studi Resmi dari Neo Feeder (GetProdi)
     */
    public function syncProgramStudiFromFeeder($userId = null)
    {
        $log = \App\Models\Siakad\FeederSyncLog::create([
            'entity_type' => 'prodi',
            'sync_type' => 'pull',
            'total_records' => 0,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);
        try {
            $res = $this->feederService->request('GetProdi', ['limit' => 100]);
            $items = $res['data'] ?? [];
            $success = 0;
            $failed = 0;
            $details = [];
            if (isset($items[0])) {
                foreach ($items as $p) {
                    try {
                        $idFeeder = $p['id_prodi'] ?? null;
                        $kode = $p['kode_program_studi'] ?? '';
                        $nama = $p['nama_program_studi'] ?? '';
                        $jenjang = $p['nama_jenjang_pendidikan'] ?? 'D4';
                        $status = ($p['status'] ?? 'A') === 'A';
                        $namaLengkap = (str_starts_with($nama, $jenjang . ' ')) ? $nama : "{$jenjang} {$nama}";

                        MasterProgramStudi::updateOrCreate(
                            ['kode_prodi' => $kode],
                            [
                                'nama' => $namaLengkap,
                                'jenjang' => $jenjang,
                                'id_feeder' => $idFeeder,
                                'kode_prodi_dikti' => $kode,
                                'is_active' => $status,
                            ]
                        );
                        $success++;
                        $details[] = ['kode_prodi' => $kode, 'nama' => $namaLengkap, 'status' => 'success'];
                    } catch (\Exception $e) {
                        $failed++;
                        $details[] = ['kode_prodi' => $p['kode_program_studi'] ?? '-', 'status' => 'failed', 'error' => $e->getMessage()];
                    }
                }
            }
            $log->update([
                'total_records' => $success + $failed,
                'success_count' => $success,
                'failed_count' => $failed,
                'status' => $failed === 0 ? 'success' : 'partial',
                'details' => $details,
                'completed_at' => now(),
            ]);
        } catch (\Exception $e) {
            $log->update([
                'status' => 'failed',
                'details' => [['status' => 'failed', 'error' => $e->getMessage()]],
                'completed_at' => now(),
            ]);
            Log::warning("Gagal sync prodi feeder: " . $e->getMessage());
        }

        return $log;
    }

    /**
     * Konversi Nama Gelar Akademik Resmi DIKTI ke Singkatan Baku Indonesia
     */
    public function abbreviateAcademicDegree($namaGelar, $jenjang = null, $bidangStudi = null): array
    {
        $namaGelar = trim((string)$namaGelar);
        $jenjang = strtoupper(trim((string)$jenjang));
        $bidang = strtolower(trim((string)$bidangStudi));

        $knownMap = [
            'Magister Kesehatan' => ['belakang' => 'M.Kes.'],
            'Magister Manajemen' => ['belakang' => 'M.M.'],
            'Magister Pendidikan' => ['belakang' => 'M.Pd.'],
            'Magister Komputer' => ['belakang' => 'M.Kom.'],
            'Sarjana Komputer' => ['belakang' => 'S.Kom.'],
            'Ahli Madya' => ['belakang' => 'A.Md.'],
            'Ahli Madya Pariwisata' => ['belakang' => 'A.Md.Par.'],
            'Doktor' => ['depan' => 'Dr.'],
            'Dr' => ['depan' => 'Dr.'],
            'Doktorandes' => ['depan' => 'Drs.'],
            'Doktoranda' => ['depan' => 'Dra.'],
            'Insinyur' => ['depan' => 'Ir.'],
            'Dokter' => ['depan' => 'dr.'],
            'Sarjana Ilmu Komunikasi' => ['belakang' => 'S.I.Kom.'],
            'Magister Ilmu Komunikasi' => ['belakang' => 'M.I.Kom.'],
            'Magister Sains' => ['belakang' => 'M.Si.'],
            'Sarjana Sains' => ['belakang' => 'S.Si.'],
            'Sarjana Pendidikan Islam' => ['belakang' => 'S.Pd.I.'],
            'Magister Pendidikan Islam' => ['belakang' => 'M.Pd.I.'],
            'Sarjana Ekonomi' => ['belakang' => 'S.E.'],
            'Sarjana Akuntansi' => ['belakang' => 'S.Ak.'],
            'Magister Akuntansi' => ['belakang' => 'M.Ak.'],
            'Sarjana Teknik' => ['belakang' => 'S.T.'],
            'Magister Teknik' => ['belakang' => 'M.T.'],
            'Degree of Master of Public Health' => ['belakang' => 'M.P.H.'],
            'Master of Public Health' => ['belakang' => 'M.P.H.'],
            'Master of Public Health (Extension)' => ['belakang' => 'M.P.H.'],
            'Master of Science' => ['belakang' => 'M.Sc.'],
            'Msc' => ['belakang' => 'M.Sc.'],
            'Master of Science, Technology, And Health' => ['belakang' => 'M.Sc.'],
            'Sarjana Ilmu Sosial' => ['belakang' => 'S.Sos.'],
            'Sarjana Pendidikan' => ['belakang' => 'S.Pd.'],
            'Megister Manajemen Pariwisata' => ['belakang' => 'M.Par.'],
            'Magister Pariwisata' => ['belakang' => 'M.Par.'],
            'Sarjana Pariwisata' => ['belakang' => 'S.Par.'],
            'Sarjana Sastra' => ['belakang' => 'S.S.'],
            'Sarjana Sains Terapan' => ['belakang' => 'S.S.T.'],
            'Sarjana Sains Terapan Pariwisata' => ['belakang' => 'S.Tr.Par.'],
            'Sarjana Sains Terapan Fisioterapi' => ['belakang' => 'S.Tr.Ft.'],
            'Sarjana Terapan Pariwisata' => ['belakang' => 'S.Tr.Par.'],
            'Sarjana Terapan Analis Kesehatan' => ['belakang' => 'S.Tr.A.K.'],
            'Sarjana Kesehatan Masyarakat' => ['belakang' => 'S.K.M.'],
            'Magister Kesehatan Masyarakat' => ['belakang' => 'M.K.M.'],
            'Magister of Arts' => ['belakang' => 'M.A.'],
            'Master of Arts' => ['belakang' => 'M.A.'],
            'Magister Ilmu Hukum' => ['belakang' => 'M.H.'],
            'Sarjana Hukum' => ['belakang' => 'S.H.'],
            'Sarjana Pertanian' => ['belakang' => 'S.P.'],
            'Doctor of Philosophy' => ['belakang' => 'Ph.D.'],
            'Doctor of Philosophy (Information Technology)' => ['belakang' => 'Ph.D.'],
            'Doctor' => ['depan' => 'Dr.'],
            'Magister of Engineering' => ['belakang' => 'M.Eng.'],
            'Master of Computer Science' => ['belakang' => 'M.C.S.'],
            'Master of Pharmaceutical Sciences' => ['belakang' => 'M.Pharm.'],
            'Master of Pharmacy' => ['belakang' => 'M.Pharm.'],
            'Sarjana Humaniora' => ['belakang' => 'S.Hum.'],
            'Sarjana Rekam Medis' => ['belakang' => 'S.R.M.'],
            'Magister Biomedik' => ['belakang' => 'M.Biomed.'],
            'Sarjana Farmasi' => ['belakang' => 'S.Farm.'],
            'Sarjana Kedokteran' => ['belakang' => 'S.Ked.'],
            'Magister Imunologi' => ['belakang' => 'M.Imun.'],
            'Apoteker' => ['depan' => 'Apt.'],
        ];

        if (isset($knownMap[$namaGelar])) {
            return $knownMap[$namaGelar];
        }

        // Fallback pencocokan pola kata spesifik (Dilarang singkatan generik liar seperti S. atau M.)
        if (preg_match('/^sarjana terapan/i', $namaGelar)) {
            return ['belakang' => 'S.Tr.'];
        }
        if (preg_match('/^doktor/i', $namaGelar) || preg_match('/^doctor/i', $namaGelar)) {
            return ['depan' => 'Dr.'];
        }

        // Fallback jika nama gelar kosong tapi ada jenjang & bidang studi
        if ($namaGelar === '-' || empty($namaGelar)) {
            if ($jenjang === 'S1') {
                if (str_contains($bidang, 'farmasi')) return ['belakang' => 'S.Farm.'];
                if (str_contains($bidang, 'komputer') || str_contains($bidang, 'informatika')) return ['belakang' => 'S.Kom.'];
                if (str_contains($bidang, 'teknik')) return ['belakang' => 'S.T.'];
                if (str_contains($bidang, 'ekonomi')) return ['belakang' => 'S.E.'];
                if (str_contains($bidang, 'hukum')) return ['belakang' => 'S.H.'];
                if (str_contains($bidang, 'pendidikan')) return ['belakang' => 'S.Pd.'];
            } elseif ($jenjang === 'S2') {
                if (str_contains($bidang, 'farmasi')) return ['belakang' => 'M.Farm.'];
                if (str_contains($bidang, 'komputer') || str_contains($bidang, 'informatika')) return ['belakang' => 'M.Kom.'];
                if (str_contains($bidang, 'kesehatan')) return ['belakang' => 'M.Kes.'];
                if (str_contains($bidang, 'manajemen')) return ['belakang' => 'M.M.'];
                if (str_contains($bidang, 'teknik')) return ['belakang' => 'M.T.'];
                if (str_contains($bidang, 'hukum')) return ['belakang' => 'M.H.'];
                if (str_contains($bidang, 'pendidikan')) return ['belakang' => 'M.Pd.'];
                if (str_contains($bidang, 'sains')) return ['belakang' => 'M.Si.'];
            } elseif ($jenjang === 'S3') {
                return ['depan' => 'Dr.'];
            } elseif ($jenjang === 'PROFESI') {
                if (str_contains($bidang, 'apoteker') || str_contains($bidang, 'farmasi')) return ['depan' => 'Apt.'];
                if (str_contains($bidang, 'dokter')) return ['depan' => 'dr.'];
            }
        }

        return [];
    }

    /**
     * Menghitung bobot hierarki jenjang pendidikan resmi Indonesia (D1 s.d. S3)
     */
    public function getJenjangHierarchyWeight(?string $jenjang): int
    {
        $j = strtoupper(trim((string)$jenjang));
        return match (true) {
            str_contains($j, 'S3') || str_contains($j, 'DOKTOR') || str_contains($j, 'SUBSPESIALIS') || str_contains($j, 'SP-2') || str_contains($j, 'SP2') => 10,
            str_contains($j, 'S2') || str_contains($j, 'MAGISTER') || str_contains($j, 'MASTER') => 8,
            str_contains($j, 'SP-1') || str_contains($j, 'SP1') || str_contains($j, 'SPESIALIS') => 7,
            str_contains($j, 'PROFESI') => 6,
            str_contains($j, 'S1') || str_contains($j, 'SARJANA') || str_contains($j, 'D4') => 5,
            str_contains($j, 'D3') || str_contains($j, 'AHLI MADYA') => 4,
            str_contains($j, 'D2') || str_contains($j, 'AHLI MUDA') => 3,
            str_contains($j, 'D1') || str_contains($j, 'AHLI PRATAMA') => 2,
            str_contains($j, 'SMA') || str_contains($j, 'SMK') || str_contains($j, 'MA') => 1,
            default => 5,
        };
    }

    /**
     * Menyusun Gelar Depan dan Gelar Belakang secara Otomatis dari Riwayat Pendidikan
     */
    public function resolveAcademicTitlesForDosen(array $educationList): array
    {
        $frontTitles = [];
        $backTitles = [];

        // Urutkan jenjang dari terendah ke tertinggi untuk penyusunan gelar
        usort($educationList, function ($a, $b) {
            $wA = $this->getJenjangHierarchyWeight($a['nama_jenjang_pendidikan'] ?? '');
            $wB = $this->getJenjangHierarchyWeight($b['nama_jenjang_pendidikan'] ?? '');
            if ($wA === $wB) {
                $yA = !empty($a['tahun_lulus']) ? (int)$a['tahun_lulus'] : 0;
                $yB = !empty($b['tahun_lulus']) ? (int)$b['tahun_lulus'] : 0;
                return $yA <=> $yB;
            }
            return $wA <=> $wB;
        });

        foreach ($educationList as $edu) {
            $abbr = $this->abbreviateAcademicDegree(
                $edu['nama_gelar_akademik'] ?? '',
                $edu['nama_jenjang_pendidikan'] ?? '',
                $edu['nama_bidang_studi'] ?? ''
            );

            if (!empty($abbr['depan']) && !in_array($abbr['depan'], $frontTitles, true)) {
                $frontTitles[] = $abbr['depan'];
            }
            if (!empty($abbr['belakang']) && !in_array($abbr['belakang'], $backTitles, true)) {
                $backTitles[] = $abbr['belakang'];
            }
        }

        return [
            'gelar_depan' => !empty($frontTitles) ? implode(' ', $frontTitles) : null,
            'gelar_belakang' => !empty($backTitles) ? implode(', ', $backTitles) : null,
        ];
    }

    /**
     * Tarik / Import Seluruh Data Dosen dari Neo Feeder (GetListDosen)
     * Mengambil daftar dosen resmi kampus yang tercatat di PDDikti dan menyimpannya ke database lokal.
     * Jika dosen sudah ada (berdasarkan NIDN), update id_feeder tanpa menimpa NIP lokal yang sudah ada.
     */
    public function pullBatchDosenFromFeeder($userId = null, ?string $progressId = null)
    {
        set_time_limit(0);

        $log = FeederSyncLog::create([
            'entity_type' => 'dosen',
            'sync_type' => 'pull',
            'total_records' => 0,
            'status' => 'processing',
            'created_count' => 0,
            'updated_count' => 0,
            'sso_created_count' => 0,
            'sso_updated_count' => 0,
            'synced_by' => $userId,
        ]);

        $success = 0;
        $failed = 0;
        $created = 0;
        $updated = 0;
        $ssoCreated = 0;
        $ssoUpdated = 0;
        $details = [];
        $processedDosen = [];
        $processedSso = [];

        try {
            $sourceTotal = null;
            try {
                $countResponse = $this->feederService->request('GetCountDosen', ['filter' => '']);
                if ((int) ($countResponse['error_code'] ?? -1) === 0) {
                    $rawCount = $countResponse['data'] ?? null;
                    if (is_numeric($rawCount) && (int) $rawCount >= 0) {
                        $sourceTotal = (int) $rawCount;
                    } elseif (is_array($rawCount)) {
                        foreach (['count', 'total', 'jumlah', 'total_data', 'total_records', 'total_count'] as $countKey) {
                            if (isset($rawCount[$countKey]) && is_numeric($rawCount[$countKey]) && (int) $rawCount[$countKey] >= 0) {
                                $sourceTotal = (int) $rawCount[$countKey];
                                break;
                            }
                        }
                    }
                } else {
                    Log::notice('Neo Feeder menolak GetCountDosen; progress sinkronisasi dosen menggunakan mode indeterminate.');
                }
            } catch (\Throwable $countException) {
                Log::notice('Action GetCountDosen tidak tersedia; progress sinkronisasi dosen menggunakan mode indeterminate.');
            }

            $log->update(['total_records' => $sourceTotal ?? 0]);
            if ($progressId !== null) {
                cache()->put('siakad-dosen-pddikti-sync:' . $progressId, array_merge(
                    cache()->get('siakad-dosen-pddikti-sync:' . $progressId, []),
                    [
                        'phase' => 'reading',
                        'processed' => 0,
                        'total' => $sourceTotal,
                        'phase_processed' => 0,
                        'phase_total' => $sourceTotal,
                        'work_processed' => 0,
                        'work_total' => $sourceTotal,
                        'progress' => $sourceTotal === null ? null : ($sourceTotal === 0 ? 100 : 0),
                        'message' => $sourceTotal === null
                            ? 'Membaca daftar dosen dari Neo Feeder; total belum tersedia.'
                            : "Menyiapkan pembacaan {$sourceTotal} dosen dari PDDIKTI.",
                    ]
                ), now()->addHours(2));
            }
            // 1. Sinkronisasi Program Studi Resmi dari Neo Feeder
            try {
                $this->syncProgramStudiFromFeeder();
            } catch (\Throwable $e) {
                Log::warning("Gagal fetch prodi feeder: " . $e->getMessage());
            }

            $offset = 0;
            $limit = 500;
            $page = 0;
            $maxPages = 100;
            $processed = 0;
            do {
                if ($sourceTotal === 0) {
                    $batchCount = 0;
                    break;
                }
                if ($page >= $maxPages) {
                    throw new \RuntimeException('Daftar dosen PDDIKTI melampaui batas 100 halaman; sinkronisasi dihentikan.');
                }

                $res = $this->feederService->request('GetListDosen', [
                    'order' => 'nama_dosen',
                    'limit' => $limit,
                    'offset' => $offset,
                ]);
                if ((int) ($res['error_code'] ?? -1) !== 0) {
                    throw new \RuntimeException('Neo Feeder menolak permintaan GetListDosen.');
                }
                $dosenItems = $res['data'] ?? [];
                if (!is_array($dosenItems)) {
                    throw new \RuntimeException('Respons GetListDosen tidak valid.');
                }
                if ($dosenItems !== [] && !array_is_list($dosenItems)) {
                    $dosenItems = [$dosenItems];
                }
                if ($dosenItems === []) {
                    if ($sourceTotal !== null && $processed < $sourceTotal) {
                        throw new \RuntimeException('GetListDosen berakhir sebelum seluruh jumlah dari GetCountDosen terbaca. Sinkronisasi tidak dinyatakan selesai.');
                    }
                    break;
                }

                $dosenIds = array_values(array_filter(array_map(
                    static fn ($item) => is_array($item) ? ($item['id_dosen'] ?? null) : null,
                    $dosenItems
                )));
                $homebaseMap = $this->fetchDosenHomebaseMap($dosenIds);
                $riwayatByDosen = $this->fetchDosenEducationMap($dosenIds);

            DB::transaction(function () use ($dosenItems, $homebaseMap, $riwayatByDosen, &$success, &$failed, &$created, &$updated, &$ssoCreated, &$ssoUpdated, &$details, &$processedDosen, &$processedSso): void {
            foreach ($dosenItems as $item) {
                try {
                    DB::transaction(function () use (
                        $item,
                        $homebaseMap,
                        $riwayatByDosen,
                        &$success,
                        &$created,
                        &$updated,
                        &$ssoCreated,
                        &$ssoUpdated,
                        &$details,
                        &$processedDosen,
                        &$processedSso
                    ) {
                        $idDosen = $item['id_dosen'] ?? $item['id_feeder'] ?? null;
                        $nidn = $this->sanitizeDosenIdentifier($item['nidn'] ?? null);
                        $nuptk = $this->sanitizeDosenIdentifier($item['nuptk'] ?? null);
                        $namaDosen = $item['nama_dosen'] ?? 'Dosen Feeder';
                        $nipDikti = $this->sanitizeDosenIdentifier($item['nip'] ?? null);
                        $nidnLookup = $this->normalizeDosenIdentifier($nidn);
                        $nuptkLookup = $this->normalizeDosenIdentifier($nuptk);
                        $nipLookup = $this->normalizeDosenIdentifier($nipDikti);

                        // Parse gender: normalisasi 'L'/'P', jangan dipaksa default 'L'
                        $rawJk = !empty($item['jenis_kelamin']) ? strtoupper(trim($item['jenis_kelamin'])) : null;
                        $jenisKelaminFeeder = in_array($rawJk, ['L', 'P'], true) ? $rawJk : null;

                        $agama = !empty($item['nama_agama']) ? trim($item['nama_agama']) : ($item['agama'] ?? null);

                        // Parse tanggal keluar dari Feeder
                        $tanggalKeluar = null;
                        $rawTglKeluar = $item['tanggal_keluar'] ?? $item['tgl_keluar'] ?? $item['tgl_ptk_keluar'] ?? $item['tanggal_sk_keluar'] ?? null;
                        if (!empty($rawTglKeluar)) {
                            try {
                                $tanggalKeluar = \Carbon\Carbon::parse($rawTglKeluar)->format('Y-m-d');
                            } catch (\Throwable $e) {
                                $tanggalKeluar = null;
                            }
                        }

                        // Analisis status keaktifan riil PDDikti
                        $rawStatusAktif = strtolower(trim((string)(
                            $item['nama_status_aktif'] ??
                            $item['id_status_aktif'] ??
                            $item['nama_alasan_keluar'] ??
                            $item['id_alasan_keluar'] ?? ''
                        )));
                        $idStatusAktif = strtoupper(trim((string)($item['id_status_aktif'] ?? '1')));

                        if (
                            in_array($idStatusAktif, ['P', 'PENSIUN'], true) ||
                            str_contains($rawStatusAktif, 'pensiun')
                        ) {
                            $simpegStatus = 'pensiun';
                            $isActive = false;
                            $statusAktif = 'Pensiun';
                        } elseif (
                            in_array($idStatusAktif, ['M', 'MENINGGAL', 'WAFAT'], true) ||
                            str_contains($rawStatusAktif, 'meninggal') ||
                            str_contains($rawStatusAktif, 'wafat')
                        ) {
                            $simpegStatus = 'meninggal';
                            $isActive = false;
                            $statusAktif = 'Meninggal';
                        } elseif (
                            in_array($idStatusAktif, ['C', 'CUTI'], true) ||
                            str_contains($rawStatusAktif, 'cuti')
                        ) {
                            $simpegStatus = 'non_aktif';
                            $isActive = false;
                            $statusAktif = 'Cuti';
                        } elseif (
                            in_array($idStatusAktif, ['N', 'K', 'KELUAR', '0'], true) ||
                            str_contains($rawStatusAktif, 'keluar') ||
                            str_contains($rawStatusAktif, 'dikeluarkan') ||
                            str_contains($rawStatusAktif, 'mengundurkan') ||
                            str_contains($rawStatusAktif, 'tidak aktif')
                        ) {
                            $simpegStatus = 'non_aktif';
                            $isActive = false;
                            $statusAktif = !empty($item['nama_status_aktif']) ? trim($item['nama_status_aktif']) : 'Keluar';
                        } else {
                            $simpegStatus = 'aktif';
                            $isActive = true;
                            $statusAktif = !empty($item['nama_status_aktif']) ? trim($item['nama_status_aktif']) : 'Aktif';
                        }

                        $tanggalLahir = null;
                        if (!empty($item['tanggal_lahir'])) {
                            try {
                                $tanggalLahir = \Carbon\Carbon::parse($item['tanggal_lahir'])->format('Y-m-d');
                            } catch (\Exception $e) {
                                $tanggalLahir = null;
                            }
                        }

                        $tempatLahir = !empty($item['tempat_lahir']) ? trim($item['tempat_lahir']) : null;
                        $nik = !empty($item['nik']) ? trim($item['nik']) : null;
                        $telepon = !empty($item['telepon']) ? trim($item['telepon']) : null;
                        $handphone = !empty($item['handphone']) ? trim($item['handphone']) : null;
                        $email = !empty($item['email']) ? trim($item['email']) : null;

                        if (empty($idDosen)) {
                            throw new \Exception("Record dosen tidak memiliki id_dosen");
                        }

                        // Match padded and canonical values; conflicting legacy rows must not create another record.
                        $dosenLokal = $this->findUniqueRecordByNormalizedIdentifiers(
                            Dosen::class,
                            ['nidn' => $nidnLookup, 'nuptk' => $nuptkLookup, 'nip' => $nipLookup],
                            'dosen'
                        );
                        if (!$dosenLokal && empty($nidnLookup) && empty($nuptkLookup) && empty($nipLookup) && !empty($idDosen)) {
                            $dosenLokal = Dosen::withTrashed()->where('id_feeder', $idDosen)->first();
                        }

                        $dosenWasExisting = $dosenLokal !== null;
                        if ($dosenLokal && $dosenLokal->trashed()) {
                            $dosenLokal->restore();
                        }

                        // Tentukan jenis kelamin final (prioritas: Feeder valid -> Dosen lokal existing -> null)
                        $finalJenisKelamin = $jenisKelaminFeeder ?: ($dosenLokal?->jenis_kelamin ?? null);

                        // 2. Pemetaan Gelar Otomatis dari Riwayat Pendidikan Feeder
                        $titles = ['gelar_depan' => null, 'gelar_belakang' => null];
                        if (isset($riwayatByDosen[$idDosen])) {
                            $titles = $this->resolveAcademicTitlesForDosen($riwayatByDosen[$idDosen]);
                        }

                        // Proteksi Overwrite Buta: Jika dosen lokal memiliki feeder_raw sebelumnya dan nama lokal berbeda,
                        // berarti ada perbaikan/koreksi manual oleh admin lokal yang TIDAK BOLEH ditimpa secara buta!
                        $localNameWasEdited = $dosenLokal !== null &&
                            !empty($dosenLokal->feeder_raw) &&
                            !empty($dosenLokal->feeder_raw['nama_dosen']) &&
                            $dosenLokal->nama_lengkap !== $dosenLokal->feeder_raw['nama_dosen'];

                        $namaDosenFinal = ($localNameWasEdited && !empty($dosenLokal?->nama_lengkap))
                            ? $dosenLokal->nama_lengkap
                            : ($namaDosen ?: ($dosenLokal?->nama_lengkap ?? 'Dosen'));

                        // Proteksi gelar: jika lokal sudah diisi (misal verifikasi ijazah kampus), jangan ditimpa jika kosong di Feeder
                        $localGelarDepanEdited = !empty($dosenLokal?->feeder_raw) &&
                            isset($dosenLokal->feeder_raw['gelar_depan']) &&
                            $dosenLokal->gelar_depan !== $dosenLokal->feeder_raw['gelar_depan'];
                        $gelarDepanFinal = ($localGelarDepanEdited || !empty($dosenLokal?->gelar_depan))
                            ? $dosenLokal->gelar_depan
                            : $titles['gelar_depan'];

                        $localGelarBelakangEdited = !empty($dosenLokal?->feeder_raw) &&
                            isset($dosenLokal->feeder_raw['gelar_belakang']) &&
                            $dosenLokal->gelar_belakang !== $dosenLokal->feeder_raw['gelar_belakang'];
                        $gelarBelakangFinal = ($localGelarBelakangEdited || !empty($dosenLokal?->gelar_belakang))
                            ? $dosenLokal->gelar_belakang
                            : $titles['gelar_belakang'];

                        $tempatLahirFinal = !empty($dosenLokal?->tempat_lahir)
                            ? $dosenLokal->tempat_lahir
                            : $tempatLahir;

                        $tanggalLahirFinal = !empty($dosenLokal?->tanggal_lahir)
                            ? $dosenLokal->tanggal_lahir
                            : $tanggalLahir;

                        $agamaFinal = !empty($dosenLokal?->agama)
                            ? $dosenLokal->agama
                            : $agama;

                        $teleponFinal = !empty($dosenLokal?->telepon)
                            ? $dosenLokal->telepon
                            : $telepon;

                        $handphoneFinal = !empty($dosenLokal?->handphone)
                            ? $dosenLokal->handphone
                            : $handphone;

                        $emailFinal = !empty($dosenLokal?->email)
                            ? $dosenLokal->email
                            : $email;

                        $dataToSave = [
                            'nama_lengkap' => $namaDosenFinal,
                            'gelar_depan' => $gelarDepanFinal,
                            'gelar_belakang' => $gelarBelakangFinal,
                            'nidn' => $nidn ?: $this->sanitizeDosenIdentifier($dosenLokal?->nidn),
                            'nuptk' => $nuptk ?: $this->sanitizeDosenIdentifier($dosenLokal?->nuptk),
                            'nip' => $nipDikti ?? $this->sanitizeDosenIdentifier($dosenLokal?->nip),
                            'tanggal_lahir' => $tanggalLahirFinal,
                            'agama' => $agamaFinal,
                            'status_aktif' => $statusAktif,
                            'is_active' => $isActive,
                            'id_feeder' => $idDosen,
                            'feeder_raw' => $item,
                        ];
                        if ($finalJenisKelamin) $dataToSave['jenis_kelamin'] = $finalJenisKelamin;
                        if (!empty($tempatLahirFinal)) $dataToSave['tempat_lahir'] = $tempatLahirFinal;
                        if (!empty($nik)) $dataToSave['nik'] = $dosenLokal?->nik ?: $nik;
                        if (!empty($teleponFinal)) $dataToSave['telepon'] = $teleponFinal;
                        if (!empty($handphoneFinal)) $dataToSave['handphone'] = $handphoneFinal;
                        if (!empty($emailFinal)) $dataToSave['email'] = $emailFinal;

                        // 1. Pemetaan Homebase Program Studi Spesifik (Exact match, NO LIKE %...% dan NO random fallback)
                        // Jika dosen lokal sudah memiliki homebase prodi, jangan ditimpa secara buta
                        if (!empty($dosenLokal?->program_studi_id)) {
                            $dataToSave['program_studi_id'] = $dosenLokal->program_studi_id;
                        } elseif (isset($homebaseMap[$idDosen])) {
                            $hb = $homebaseMap[$idDosen];
                            $idProdiFeeder = $hb['id_prodi'] ?? null;
                            $namaProdiFeeder = !empty($hb['nama_program_studi']) ? trim($hb['nama_program_studi']) : null;

                            $prodiTarget = null;
                            if ($idProdiFeeder) {
                                $prodiTarget = MasterProgramStudi::where('id_feeder', $idProdiFeeder)->first();
                            }
                            if (!$prodiTarget && $namaProdiFeeder) {
                                $prodiTarget = MasterProgramStudi::where('nama', $namaProdiFeeder)->first();
                            }
                            if ($prodiTarget) {
                                $dataToSave['program_studi_id'] = $prodiTarget->id;
                            }
                        }

                        if ($dosenLokal) {
                            // Pertahankan NIP lokal jika tersedia, dalam format kanonis.
                            $dosenLokal->update($dataToSave);
                        } else {
                            // Buat data dosen baru di database lokal
                            $dataToSave['nip'] = $nipDikti;
                            $dosenLokal = Dosen::create($dataToSave);
                        }
                        // Sinkronisasi otomatis ke Modul SIMPEG menggunakan NIP PDDIKTI jika tersedia.
                        $invalidPlaceholders = ['-', '--', '0', 'N/A', 'none', '', ' '];
                        $localNip = (!empty($dosenLokal->nip) && !in_array(trim($dosenLokal->nip), $invalidPlaceholders, true))
                            ? trim($dosenLokal->nip)
                            : null;
                        $feederNip = (!empty($nipDikti) && !in_array(trim($nipDikti), $invalidPlaceholders, true))
                            ? trim($nipDikti)
                            : null;
                        $nipFinal = $feederNip ?? $localNip;
                        $nikFinal = (!empty($dosenLokal->nik) && !in_array(trim($dosenLokal->nik), $invalidPlaceholders, true)) ? trim($dosenLokal->nik) : (!empty($nik) && !in_array(trim($nik), $invalidPlaceholders, true) ? trim($nik) : null);

                        // Keep the linked employee when it agrees with identifier matches; reject split identity records.
                        $pegawaiLinked = null;
                        if (!empty($dosenLokal->pegawai_id)) {
                            $pegawaiLinked = Pegawai::withTrashed()->find($dosenLokal->pegawai_id);
                        }
                        $pegawaiByIdentifier = $this->findUniqueRecordByNormalizedIdentifiers(
                            Pegawai::class,
                            [
                                'nidn' => $this->normalizeDosenIdentifier($nidn ?: $dosenLokal->nidn),
                                'nuptk' => $this->normalizeDosenIdentifier($nuptk ?: $dosenLokal->nuptk),
                                'nip' => $this->normalizeDosenIdentifier($nipFinal),
                            ],
                            'pegawai'
                        );
                        if ($pegawaiLinked && $pegawaiByIdentifier && $pegawaiLinked->id !== $pegawaiByIdentifier->id) {
                            throw new \RuntimeException('Konflik identitas dosen: record SIAKAD terhubung ke pegawai yang berbeda dari hasil pencocokan NIDN/NUPTK/NIP.');
                        }
                        $pegawai = $pegawaiLinked ?? $pegawaiByIdentifier;
                        if (!$pegawai && $nikFinal) {
                            $pegawai = Pegawai::withTrashed()->where('nik', $nikFinal)->first();
                        }

                        if ($pegawai && $pegawai->trashed()) {
                            $pegawai->restore();
                        }

                        // Penentuan status_kepegawaian dinamis dari Feeder (tidak hardcode tetap_yayasan)
                        $feederIkatan = strtolower(trim((string)(
                            $item['status_kepegawaian'] ??
                            $item['nama_status_kepegawaian'] ??
                            $item['nama_ikatan_kerja'] ??
                            $item['id_ikatan_kerja'] ??
                            $item['ikatan_kerja'] ?? ''
                        )));

                        $statusKepegawaian = null;
                        if (str_contains($feederIkatan, 'dosen luar') || str_contains($feederIkatan, 'dosen_luar')) {
                            $statusKepegawaian = 'dosen_luar';
                        } elseif (str_contains($feederIkatan, 'pns') || str_contains($feederIkatan, 'dpk')) {
                            $statusKepegawaian = 'pns';
                        } elseif (str_contains($feederIkatan, 'kontrak') || str_contains($feederIkatan, 'perjanjian kerja') || str_contains($feederIkatan, 'tidak tetap')) {
                            $statusKepegawaian = 'kontrak';
                        } elseif (str_contains($feederIkatan, 'non pns') || str_contains($feederIkatan, 'non_pns')) {
                            $statusKepegawaian = 'non_pns';
                        } elseif (str_contains($feederIkatan, 'tetap') || str_contains($feederIkatan, 'yayasan')) {
                            $statusKepegawaian = 'tetap_yayasan';
                        }

                        if (!$statusKepegawaian) {
                            $statusKepegawaian = $pegawai?->status_kepegawaian ?? 'tetap_yayasan';
                        }

                        $finalPegawaiGender = $finalJenisKelamin ?: ($pegawai?->jenis_kelamin ?? null);

                        // Proteksi overwrite untuk entitas Pegawai SIMPEG
                        $localPegawaiNameWasEdited = $pegawai !== null &&
                            !empty($dosenLokal?->feeder_raw) &&
                            !empty($dosenLokal->feeder_raw['nama_dosen']) &&
                            $pegawai->nama_lengkap !== $dosenLokal->feeder_raw['nama_dosen'];

                        $namaPegawaiFinal = ($localPegawaiNameWasEdited && !empty($pegawai?->nama_lengkap))
                            ? $pegawai->nama_lengkap
                            : $namaDosenFinal;

                        $pegawaiData = [
                            'nama_lengkap' => $namaPegawaiFinal,
                            'gelar_depan' => !empty($pegawai?->gelar_depan) ? $pegawai->gelar_depan : $gelarDepanFinal,
                            'gelar_belakang' => !empty($pegawai?->gelar_belakang) ? $pegawai->gelar_belakang : $gelarBelakangFinal,
                            'jenis_pegawai' => 'dosen',
                            'status_kepegawaian' => $statusKepegawaian,
                            'status' => $simpegStatus,
                            'is_active' => $isActive,
                        ];
                        if ($finalPegawaiGender) $pegawaiData['jenis_kelamin'] = $finalPegawaiGender;
                        $pegawaiData['nidn'] = $nidn ?: $this->sanitizeDosenIdentifier($pegawai?->nidn);
                        $pegawaiData['nuptk'] = $nuptk ?: $this->sanitizeDosenIdentifier($pegawai?->nuptk);
                        $pegawaiData['nip'] = $nipFinal ?: $this->sanitizeDosenIdentifier($pegawai?->nip);
                        if ($nikFinal) $pegawaiData['nik'] = $nikFinal;
                        if ($tanggalLahirFinal) $pegawaiData['tanggal_lahir'] = $tanggalLahirFinal;
                        if (!empty($tempatLahirFinal)) $pegawaiData['tempat_lahir'] = $tempatLahirFinal;
                        if ($agamaFinal) $pegawaiData['agama'] = $agamaFinal;

                        $teleponPegawaiFinal = !empty($pegawai?->telepon)
                            ? $pegawai->telepon
                            : (!empty($handphoneFinal) ? $handphoneFinal : $teleponFinal);
                        if (!empty($teleponPegawaiFinal)) $pegawaiData['telepon'] = $teleponPegawaiFinal;
                        if ($tanggalKeluar) $pegawaiData['tanggal_keluar'] = $tanggalKeluar;

                        if ($pegawai) {
                            $pegawai->update($pegawaiData);
                        } else {
                            $pegawai = Pegawai::create($pegawaiData);
                        }

                        if ($pegawai && $dosenLokal->pegawai_id !== $pegawai->id) {
                            $dosenLokal->update(['pegawai_id' => $pegawai->id]);
                        }

                        // Akun baru hanya dibuat untuk dosen aktif; untuk dosen nonaktif hanya cari/perbarui akun lama.
                        $identifierUsername = $nidn ?? $nuptk ?? $nipDikti;
                        $pegawaiService = app(PegawaiService::class);
                        $user = $isActive
                            ? $pegawaiService->ensureSsoUserForPegawai($pegawai, [
                                'email' => !empty($item['email']) ? trim($item['email']) : null,
                                'username' => $identifierUsername,
                            ])
                            : $pegawaiService->updateExistingSsoUserForPegawai($pegawai, [
                                'username' => $identifierUsername,
                            ]);
                        $ssoStatus = $user === null
                            ? 'not_created_inactive'
                            : ($user->wasRecentlyCreated
                                ? 'created'
                                : ($user->wasChanged() ? 'updated' : 'unchanged'));

                        if ($user !== null && $dosenLokal->user_id !== $user->id) {
                            $dosenLokal->update(['user_id' => $user->id]);
                        }

                        // 3. Masukkan Data Riwayat Sekolah ke SIMPEG (simpeg_riwayat_pendidikan_pegawai)
                        if ($pegawai && isset($riwayatByDosen[$idDosen])) {
                            $eduList = $riwayatByDosen[$idDosen];

                            // Urutkan riwayat pendidikan: Jenjang tertinggi (S3 > S2 > S1 > D3) & tahun terbaru lebih dulu
                            usort($eduList, function ($a, $b) {
                                $wA = $this->getJenjangHierarchyWeight($a['nama_jenjang_pendidikan'] ?? '');
                                $wB = $this->getJenjangHierarchyWeight($b['nama_jenjang_pendidikan'] ?? '');
                                if ($wA === $wB) {
                                    $yA = !empty($a['tahun_lulus']) ? (int)$a['tahun_lulus'] : 0;
                                    $yB = !empty($b['tahun_lulus']) ? (int)$b['tahun_lulus'] : 0;
                                    return $yB <=> $yA;
                                }
                                return $wB <=> $wA;
                            });

                            // Reset semua flag is_pendidikan_terakhir sebelumnya untuk pegawai ini
                            RiwayatPendidikanPegawai::where('pegawai_id', $pegawai->id)->update(['is_pendidikan_terakhir' => false]);

                            foreach ($eduList as $idx => $edu) {
                                $jenjang = strtolower($edu['nama_jenjang_pendidikan'] ?? 's1');
                                $institusi = $edu['nama_perguruan_tinggi'] ?? 'Perguruan Tinggi';
                                $prodiEdu = !empty($edu['nama_bidang_studi']) ? trim($edu['nama_bidang_studi']) : null;
                                $tahunLulus = !empty($edu['tahun_lulus']) ? (int)$edu['tahun_lulus'] : null;

                                $abbr = $this->abbreviateAcademicDegree(
                                    $edu['nama_gelar_akademik'] ?? '',
                                    $edu['nama_jenjang_pendidikan'] ?? '',
                                    $edu['nama_bidang_studi'] ?? ''
                                );
                                $singkatan = $abbr['belakang'] ?? ($abbr['depan'] ?? null);

                                // Kunci pencarian unik menyertakan program_studi dan tahun_lulus agar tidak menimpa S2 ganda
                                $searchCriteria = [
                                    'pegawai_id' => $pegawai->id,
                                    'jenjang' => $jenjang,
                                    'nama_institusi' => $institusi,
                                ];
                                if ($prodiEdu) {
                                    $searchCriteria['program_studi'] = $prodiEdu;
                                }
                                if ($tahunLulus) {
                                    $searchCriteria['tahun_lulus'] = $tahunLulus;
                                }

                                RiwayatPendidikanPegawai::updateOrCreate(
                                    $searchCriteria,
                                    [
                                        'program_studi' => $prodiEdu,
                                        'bidang_ilmu' => $prodiEdu,
                                        'gelar_akademik' => $edu['nama_gelar_akademik'] ?? null,
                                        'singkatan_gelar' => $singkatan,
                                        'tahun_lulus' => $tahunLulus,
                                        'is_pendidikan_terakhir' => ($idx === 0),
                                    ]
                                );
                            }
                        }

                        FeederMapping::updateOrCreate(
                            ['entity_type' => 'dosen', 'local_id' => $dosenLokal->id],
                            [
                                'feeder_id' => $idDosen,
                                'raw_data' => $item,
                                'sync_status' => 'synced',
                                'last_synced_at' => now(),
                                'error_message' => null,
                            ]
                        );

                        $counterKey = (string) $dosenLokal->id;
                        if (!isset($processedDosen[$counterKey])) {
                            $processedDosen[$counterKey] = true;
                            $dosenWasExisting ? $updated++ : $created++;
                        }
                        if (!isset($processedSso[$counterKey])) {
                            $processedSso[$counterKey] = true;
                            if ($ssoStatus === 'created') {
                                $ssoCreated++;
                            } elseif ($ssoStatus === 'updated') {
                                $ssoUpdated++;
                            }
                        }
                        $success++;
                        if (count($details) < 100) {
                            $details[] = [
                                'nidn' => $nidn ?: '-',
                                'nama' => $namaDosen,
                                'status' => $dosenWasExisting ? 'updated' : 'created',
                                'status_sso' => $ssoStatus,
                                'username_identifier' => $nidn ? 'nidn' : ($nuptk ? 'nuptk' : ($nipDikti ? 'nip' : null)),
                                'feeder_id' => $idDosen,
                            ];
                        }
                    });
                } catch (\Throwable $e) {
                    $failed++;
                    if (count($details) < 100) {
                        $details[] = [
                            'nama' => $item['nama_dosen'] ?? 'N/A',
                            'status' => 'failed',
                            // Galat database memuat SQL: hanya masuk log server.
                            'error' => $e instanceof \PDOException ? 'Gagal disimpan. Detail ada di log server.' : $e->getMessage(),
                        ];
                    }
                    try {
                        Log::error("Gagal sinkronisasi data dosen feeder: " . $e->getMessage(), [
                            'trace' => $e->getTraceAsString(),
                        ]);
                    } catch (\Throwable $logEx) {
                        // ignore log write failure if disk or permissions issue
                    }
                }
            }
            }, 3);

                $batchCount = count($dosenItems);
                $processed += $batchCount;
                $log->update([
                    'total_records' => $sourceTotal ?? $processed,
                    'success_count' => $success,
                    'failed_count' => $failed,
                    'created_count' => $created,
                    'updated_count' => $updated,
                    'sso_created_count' => $ssoCreated,
                    'sso_updated_count' => $ssoUpdated,
                    'details' => $details,
                ]);
                if ($progressId !== null) {
                    $progress = cache()->get('siakad-dosen-pddikti-sync:' . $progressId, []);
                    cache()->put('siakad-dosen-pddikti-sync:' . $progressId, array_merge($progress, [
                        'status' => 'running',
                        'phase' => 'reading',
                        'processed' => $processed,
                        'total' => $sourceTotal,
                        'phase_processed' => $processed,
                        'phase_total' => $sourceTotal,
                        'work_processed' => $processed,
                        'work_total' => $sourceTotal,
                        'progress' => $sourceTotal === null ? null : min(99, (int) floor(($processed / max(1, $sourceTotal)) * 100)),
                        'message' => $sourceTotal === null
                            ? "Batch dosen tersimpan; {$processed} record telah diproses."
                            : "Batch dosen tersimpan: {$processed} dari {$sourceTotal}.",
                        'result' => [
                            'source_total' => $sourceTotal ?? $processed,
                            'synced' => $success,
                            'failed' => $failed,
                            'created' => $created,
                            'updated' => $updated,
                            'sso_created' => $ssoCreated,
                            'sso_updated' => $ssoUpdated,
                            'status' => 'processing',
                            'sync_log_id' => $log->id,
                        ],
                    ]), now()->addHours(2));
                }

                $offset += $limit;
                $page++;
                unset($dosenItems, $homebaseMap, $riwayatByDosen, $dosenIds, $res);
                gc_collect_cycles();
            } while (($sourceTotal !== null && $offset < $sourceTotal) || ($sourceTotal === null && $batchCount === $limit));

            if ($sourceTotal !== null && $processed !== $sourceTotal) {
                throw new \RuntimeException('Jumlah GetListDosen tidak sama dengan GetCountDosen; sinkronisasi tidak dinyatakan selesai.');
            }

            $log->update(['total_records' => $sourceTotal ?? $processed]);

            $log->update([
                'success_count' => $success,
                'failed_count' => $failed,
                'created_count' => $created,
                'updated_count' => $updated,
                'sso_created_count' => $ssoCreated,
                'sso_updated_count' => $ssoUpdated,
                'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
                'details' => $details,
                'completed_at' => now(),
            ]);

            return $log;
        } catch (\Exception $e) {
            $log->update([
                'total_records' => $sourceTotal ?? ($success + $failed),
                'success_count' => $success,
                'failed_count' => max(1, $failed),
                'created_count' => $created,
                'updated_count' => $updated,
                'sso_created_count' => $ssoCreated,
                'sso_updated_count' => $ssoUpdated,
                'status' => 'failed',
                'details' => array_slice(array_merge($details, [['error' => $e->getMessage()]]), 0, 100),
                'completed_at' => now(),
            ]);
            return $log;
        }
    }

    private function normalizeDosenIdentifier(?string $value): ?string
    {
        return app(PegawaiService::class)->normalizeIdentifier($value);
    }

    private function sanitizeDosenIdentifier(?string $value): ?string
    {
        return app(PegawaiService::class)->sanitizeIdentifier($value);
    }

    private function findUniqueRecordByNormalizedIdentifiers(string $modelClass, array $identifiers, string $entity)
    {
        foreach ($identifiers as $field => $identifier) {
            if ($identifier === null) {
                continue;
            }

            $query = $modelClass::withTrashed()->where(function ($query) use ($field, $identifier) {
                $query->where($field, $identifier);
                if (ctype_digit($identifier)) {
                    $identifierLength = strlen($identifier);
                    $query->orWhere(function ($query) use ($field, $identifier, $identifierLength) {
                        $query->whereRaw('LENGTH(' . $field . ') >= ?', [$identifierLength])
                            ->whereRaw('SUBSTR(' . $field . ', -' . $identifierLength . ') = ?', [$identifier]);
                    });
                }
            });

            $matches = [];
            foreach ($query->get() as $record) {
                if ($this->normalizeDosenIdentifier($record->{$field}) === $identifier) {
                    $matches[$record->getKey()] = $record;
                }
            }

            if (count($matches) > 1) {
                throw new \RuntimeException('Konflik identitas ' . $entity . ': ' . strtoupper($field) . ' yang sama setelah normalisasi ditemukan pada beberapa record lokal. Sinkronisasi record ini dibatalkan agar tidak membuat duplikasi.');
            }
            if ($matches !== []) {
                return reset($matches);
            }
        }

        return null;
    }

    private function fetchDosenHomebaseMap(array $dosenIds): array
    {
        $validDosenIds = array_values(array_filter(
            array_map(static fn ($id): string => is_string($id) ? trim($id) : '', $dosenIds),
            static fn (string $id): bool => Str::isUuid($id)
        ));
        $idSet = array_fill_keys($validDosenIds, true);
        if ($idSet === []) {
            return [];
        }

        $homebaseMap = [];
        $offset = 0;
        $limit = 500;
        $quotedIds = array_map(static fn (string $id): string => "'{$id}'", array_keys($idSet));
        $filter = "a_sp_homebase = '1' and tgl_ptk_keluar is null and id_dosen in (" . implode(',', $quotedIds) . ')';
        for ($page = 0; $page < 100; $page++) {
            $response = $this->feederService->request('GetListPenugasanDosen', [
                'filter' => $filter,
                'order' => 'id_tahun_ajaran desc',
                'limit' => $limit,
                'offset' => $offset,
            ]);
            if ((int) ($response['error_code'] ?? -1) !== 0) {
                throw new \RuntimeException('Neo Feeder menolak permintaan GetListPenugasanDosen.');
            }
            $rows = $response['data'] ?? [];
            if (!is_array($rows)) {
                throw new \RuntimeException('Respons GetListPenugasanDosen tidak valid.');
            }
            if ($rows !== [] && !array_is_list($rows)) {
                $rows = [$rows];
            }
            foreach ($rows as $row) {
                $dosenId = (string) ($row['id_dosen'] ?? '');
                if ($dosenId !== '' && isset($idSet[$dosenId]) && !isset($homebaseMap[$dosenId])) {
                    $homebaseMap[$dosenId] = $row;
                }
            }
            if (count($rows) < $limit || count($homebaseMap) >= count($idSet)) {
                return $homebaseMap;
            }
            $offset += $limit;
        }

        throw new \RuntimeException('Daftar penugasan dosen melampaui batas 100 halaman.');
    }

    private function fetchDosenEducationMap(array $dosenIds): array
    {
        $dosenIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): string => is_string($id) ? trim($id) : '', $dosenIds),
            static fn (string $id): bool => Str::isUuid($id)
        )));
        if ($dosenIds === []) {
            return [];
        }

        $quotedIds = array_map(static fn (string $id): string => "'{$id}'", $dosenIds);
        $filter = 'id_dosen in (' . implode(',', $quotedIds) . ')';
        $educationByDosen = [];
        $offset = 0;
        $limit = 500;

        for ($page = 0; $page < 100; $page++) {
            $response = $this->feederService->request('GetRiwayatPendidikanDosen', [
                'filter' => $filter,
                'limit' => $limit,
                'offset' => $offset,
            ]);
            if ((int) ($response['error_code'] ?? -1) !== 0) {
                throw new \RuntimeException('Neo Feeder menolak permintaan GetRiwayatPendidikanDosen.');
            }
            $rows = $response['data'] ?? [];
            if (!is_array($rows)) {
                throw new \RuntimeException('Respons GetRiwayatPendidikanDosen tidak valid.');
            }
            if ($rows !== [] && !array_is_list($rows)) {
                $rows = [$rows];
            }
            foreach ($rows as $row) {
                $dosenId = (string) ($row['id_dosen'] ?? '');
                if ($dosenId !== '') {
                    $educationByDosen[$dosenId][] = $row;
                }
            }
            if (count($rows) < $limit) {
                return $educationByDosen;
            }
            $offset += $limit;
        }

        throw new \RuntimeException('Riwayat pendidikan dosen melampaui batas 100 halaman untuk satu batch.');
    }

    /**
     * Batch Push Data Mata Kuliah ke Neo Feeder
     */
    public function syncBatchMataKuliah($userId = null)
    {
        $mks = MataKuliah::with('kurikulum.programStudi')->get();
        $total = $mks->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'mata_kuliah',
            'sync_type' => 'push',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($mks as $mk) {
            try {
                $record = [
                    'kode_mata_kuliah' => $mk->kode_mk,
                    'nama_mata_kuliah' => $mk->nama,
                    'sks_mata_kuliah' => $mk->total_sks,
                    'sks_tatap_muka' => $mk->sks_teori,
                    'sks_praktek' => $mk->sks_praktik,
                    'id_prodi' => $mk->kurikulum?->programStudi?->kode_prodi_dikti ?? '55201',
                ];

                $res = $this->feederService->request('InsertMataKuliah', ['record' => $record]);
                if (isset($res['error_code']) && $res['error_code'] !== 0) {
                    throw new \RuntimeException($res['error_desc'] ?? 'Gagal sinkronisasi mata kuliah ke Neo Feeder');
                }
                $feederId = $res['data']['id_feeder'] ?? null;
                if (empty($feederId)) {
                    throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Mata Kuliah yang valid');
                }

                $mk->update(['id_feeder' => $feederId]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'mata_kuliah', 'local_id' => $mk->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                    ]
                );

                $success++;
                $details[] = ['kode_mk' => $mk->kode_mk, 'nama' => $mk->nama, 'status' => 'success'];
            } catch (\Exception $e) {
                $failed++;
                $details[] = ['kode_mk' => $mk->kode_mk, 'nama' => $mk->nama, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : 'partial',
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Batch Push Data Kelas & Nilai
     */
    public function syncBatchKelasNilai($userId = null)
    {
        $kelasList = Kelas::with(['mataKuliah', 'krsDetails.nilaiMahasiswa'])->get();
        $total = $kelasList->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'kelas',
            'sync_type' => 'push',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($kelasList as $k) {
            try {
                $mkFeederId = $k->mataKuliah?->id_feeder;
                if (empty($mkFeederId)) {
                    throw new \RuntimeException("Mata kuliah {$k->mataKuliah?->nama} belum disinkronkan ke Neo Feeder. Sinkronkan mata kuliah terlebih dahulu.");
                }

                $record = [
                    'nama_kelas_kuliah' => $k->nama_kelas,
                    'id_mata_kuliah' => $mkFeederId,
                    'kapasitas' => $k->kapasitas,
                ];

                $res = $this->feederService->request('InsertKelasKuliah', ['record' => $record]);
                if (isset($res['error_code']) && $res['error_code'] !== 0) {
                    throw new \RuntimeException($res['error_desc'] ?? 'Gagal sinkronisasi kelas ke Neo Feeder');
                }
                $feederId = $res['data']['id_feeder'] ?? null;
                if (empty($feederId)) {
                    throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Kelas yang valid');
                }
                $k->update(['id_feeder' => $feederId]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'kelas', 'local_id' => $k->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                    ]
                );

                $success++;
                $details[] = ['kode_kelas' => $k->kode_kelas, 'nama_kelas' => $k->nama_kelas, 'status' => 'success'];
            } catch (\Exception $e) {
                $failed++;
                $details[] = ['kode_kelas' => $k->kode_kelas, 'nama_kelas' => $k->nama_kelas, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : 'partial',
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Batch Pencocokan Penugasan Dosen PT (GetListPenugasanDosen)
     * Mengambil id_registrasi_dosen berdasarkan NIDN, Program Studi, dan Tahun Ajaran.
     */
    public function syncBatchPenugasanDosen($userId = null)
    {
        // Auto-generate penugasan awal dari siakad_dosen jika tabel siakad_dosen_penugasan masih kosong
        $activeTa = TahunAkademik::where('is_active', true)->first() ?: TahunAkademik::latest()->first();
        if ($activeTa) {
            $dosens = Dosen::whereNotNull('program_studi_id')->get();
            foreach ($dosens as $dsn) {
                DosenPenugasan::firstOrCreate([
                    'dosen_id' => $dsn->id,
                    'program_studi_id' => $dsn->program_studi_id,
                    'tahun_akademik_id' => $activeTa->id,
                ], [
                    'nomor_surat_tugas' => 'ST/' . ($activeTa->tahun_mulai ?? date('Y')) . '/' . str_pad($dsn->id, 4, '0', STR_PAD_LEFT),
                    'tanggal_surat_tugas' => now()->toDateString(),
                    'is_homebase' => true,
                ]);
            }
        }

        $penugasanList = DosenPenugasan::with(['dosen', 'programStudi', 'tahunAkademik'])->get();
        $total = $penugasanList->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'penugasan_dosen',
            'sync_type' => 'pull',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($penugasanList as $p) {
            try {
                $dosen = $p->dosen;
                if (!$dosen || empty($dosen->nidn)) {
                    throw new \Exception("Dosen " . ($dosen?->nama_lengkap ?? 'N/A') . " belum memiliki NIDN untuk dicek penugasannya");
                }

                $idProdi = $p->programStudi?->kode_prodi_dikti ?: ($p->programStudi?->kode_prodi ?: '55201');
                $idTahunAjaran = $p->tahunAkademik?->tahun_mulai 
                    ? (string) $p->tahunAkademik->tahun_mulai 
                    : substr($p->tahunAkademik?->kode ?? date('Y'), 0, 4);

                $res = $this->feederService->request('GetListPenugasanDosen', [
                    'filter' => "nidn = '{$dosen->nidn}' and id_prodi = '{$idProdi}' and id_tahun_ajaran = '{$idTahunAjaran}'",
                    'order' => 'nidn',
                    'limit' => 1,
                    'offset' => 0,
                ]);

                $idReg = null;
                if (isset($res['data'])) {
                    if (is_array($res['data']) && isset($res['data'][0])) {
                        $idReg = $res['data'][0]['id_registrasi_dosen'] ?? $res['data'][0]['id_reg_ptk'] ?? null;
                    } elseif (is_array($res['data'])) {
                        $idReg = $res['data']['id_registrasi_dosen'] ?? $res['data']['id_feeder'] ?? null;
                    }
                }

                if (empty($idReg) && (!isset($res['error_code']) || $res['error_code'] != 0)) {
                    $errMsg = $res['error_desc'] ?? 'Penugasan dosen tidak ditemukan di Feeder';
                    throw new \Exception($errMsg);
                }

                if (empty($idReg)) {
                    throw new \Exception("Penugasan Dosen {$dosen->nama_lengkap} di TA {$idTahunAjaran} belum terbit di PDDikti Feeder");
                }

                $p->update([
                    'id_feeder' => $idReg,
                    'sync_status' => 'synced',
                    'last_synced_at' => now(),
                ]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'penugasan_dosen', 'local_id' => $p->id],
                    [
                        'feeder_id' => $idReg,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                        'error_message' => null,
                    ]
                );

                $success++;
                $details[] = [
                    'dosen' => $dosen->nama_lengkap,
                    'prodi' => $p->programStudi?->nama,
                    'ta' => $idTahunAjaran,
                    'status' => 'success',
                    'id_registrasi_dosen' => $idReg,
                ];
            } catch (\Exception $e) {
                $failed++;
                $p->update([
                    'sync_status' => 'failed',
                    'last_synced_at' => now(),
                ]);
                FeederMapping::updateOrCreate(
                    ['entity_type' => 'penugasan_dosen', 'local_id' => $p->id],
                    [
                        'sync_status' => 'failed',
                        'last_synced_at' => now(),
                        'error_message' => $e->getMessage(),
                    ]
                );
                $details[] = [
                    'dosen' => $p->dosen?->nama_lengkap ?? 'N/A',
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    /**
     * Batch Push Data Ajar Dosen ke Kelas Kuliah (InsertDosenPengajarKelasKuliah)
     * Menggunakan parameter resmi: id_registrasi_dosen, id_kelas_kuliah, sks_substansi_total,
     * rencana_minggu_pertemuan, realisasi_minggu_pertemuan, id_jenis_evaluasi.
     */
    public function syncBatchAjarDosen($userId = null)
    {
        $pengampuList = DosenPengampu::with(['kelas.mataKuliah', 'kelas.tahunAkademik', 'dosen', 'penugasan'])->get();
        $total = $pengampuList->count();
        $success = 0;
        $failed = 0;
        $details = [];

        $log = FeederSyncLog::create([
            'entity_type' => 'ajar_dosen',
            'sync_type' => 'push',
            'total_records' => $total,
            'status' => 'processing',
            'synced_by' => $userId,
        ]);

        foreach ($pengampuList as $dp) {
            try {
                $kelas = $dp->kelas;
                if (!$kelas || empty($kelas->id_feeder)) {
                    throw new \Exception("Kelas perkuliahan (" . ($kelas?->nama_kelas ?? 'N/A') . ") belum disinkronkan ke Neo Feeder.");
                }

                // Cari penugasan dosen terkait
                $penugasan = $dp->penugasan;
                if (!$penugasan) {
                    $penugasan = DosenPenugasan::where('dosen_id', $dp->dosen_id)
                        ->where('program_studi_id', $kelas->program_studi_id)
                        ->first();
                }

                $idRegistrasiDosen = $penugasan?->id_feeder;
                if (empty($idRegistrasiDosen)) {
                    $idRegistrasiDosen = $dp->dosen?->id_feeder;
                }

                if (empty($idRegistrasiDosen)) {
                    $dp->update([
                        'sync_status' => 'pending',
                        'last_synced_at' => now(),
                    ]);
                    $details[] = [
                        'dosen' => $dp->dosen?->nama_lengkap ?? 'N/A',
                        'kelas' => $kelas->nama_kelas,
                        'status' => 'skipped',
                        'message' => 'Dosen pengampu belum memiliki NIDN / belum terdaftar di Feeder (hanya aktif lokal dengan NIP). Rekomendasi: Daftarkan NIDN atau gunakan dosen ber-NIDN sebagai pengampu pelaporan.'
                    ];
                    continue;
                }

                $sksTotal = (float) ($dp->sks_substansi_total ?: ($kelas->mataKuliah?->total_sks ?? 3));
                $rencana = (int) ($dp->rencana_minggu_pertemuan ?: 16);
                $realisasi = (int) ($dp->realisasi_minggu_pertemuan ?: 16);
                $evaluasi = (int) ($dp->jenis_evaluasi_id ?: 1);

                $record = [
                    'id_registrasi_dosen' => $idRegistrasiDosen,
                    'id_kelas_kuliah' => $kelas->id_feeder,
                    'sks_substansi_total' => $sksTotal,
                    'rencana_minggu_pertemuan' => $rencana,
                    'realisasi_minggu_pertemuan' => $realisasi,
                    'id_jenis_evaluasi' => $evaluasi,
                ];

                $action = $dp->id_feeder ? 'UpdateDosenPengajarKelasKuliah' : 'InsertDosenPengajarKelasKuliah';
                $payload = ['record' => $record];
                if ($dp->id_feeder) {
                    $payload['key'] = ['id_aktivitas_mengajar' => $dp->id_feeder];
                }

                $res = $this->feederService->request($action, $payload);
                if (isset($res['error_code']) && $res['error_code'] !== 0) {
                    throw new \RuntimeException($res['error_desc'] ?? 'Gagal sinkronisasi aktivitas ajar dosen ke Neo Feeder');
                }
                $feederId = $res['data']['id_aktivitas_mengajar'] 
                    ?? $res['data']['id_ajar'] 
                    ?? $res['data']['id_feeder'] 
                    ?? $dp->id_feeder;
                if (empty($feederId)) {
                    throw new \RuntimeException('Neo Feeder tidak mengembalikan ID Aktivitas Mengajar yang valid');
                }

                $dp->update([
                    'penugasan_id' => $penugasan?->id,
                    'sks_substansi_total' => $sksTotal,
                    'rencana_minggu_pertemuan' => $rencana,
                    'realisasi_minggu_pertemuan' => $realisasi,
                    'jenis_evaluasi_id' => $evaluasi,
                    'id_feeder' => $feederId,
                    'sync_status' => 'synced',
                    'last_synced_at' => now(),
                ]);

                FeederMapping::updateOrCreate(
                    ['entity_type' => 'ajar_dosen', 'local_id' => $dp->id],
                    [
                        'feeder_id' => $feederId,
                        'sync_status' => 'synced',
                        'last_synced_at' => now(),
                        'error_message' => null,
                    ]
                );

                $success++;
                $details[] = [
                    'dosen' => $dp->dosen?->nama_lengkap,
                    'kelas' => $kelas->nama_kelas,
                    'mata_kuliah' => $kelas->mataKuliah?->nama,
                    'status' => 'success',
                    'id_aktivitas_mengajar' => $feederId,
                ];
            } catch (\Exception $e) {
                $failed++;
                $dp->update([
                    'sync_status' => 'failed',
                    'last_synced_at' => now(),
                ]);
                FeederMapping::updateOrCreate(
                    ['entity_type' => 'ajar_dosen', 'local_id' => $dp->id],
                    [
                        'sync_status' => 'failed',
                        'last_synced_at' => now(),
                        'error_message' => $e->getMessage(),
                    ]
                );
                $details[] = [
                    'dosen' => $dp->dosen?->nama_lengkap ?? 'N/A',
                    'kelas' => $dp->kelas?->nama_kelas ?? 'N/A',
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $log->update([
            'success_count' => $success,
            'failed_count' => $failed,
            'status' => $failed === 0 ? 'success' : ($success > 0 ? 'partial' : 'failed'),
            'details' => $details,
            'completed_at' => now(),
        ]);

        return $log;
    }

    private function mapAgama($agama)
    {
        $map = [
            'Islam' => 1,
            'Kristen' => 2,
            'Katolik' => 3,
            'Hindu' => 4,
            'Buddha' => 5,
            'Konghucu' => 6
        ];
        return $map[$agama] ?? 1;
    }

    private function mapJenisTinggal($jt)
    {
        $map = [
            'Bersama Orang Tua' => 1,
            'Wali' => 2,
            'Kost' => 3,
            'Asrama' => 4,
            'Panti Asuhan' => 5,
            'Lainnya' => 99,
        ];
        return $map[$jt] ?? 1;
    }

    private function mapTransportasi($t)
    {
        $map = [
            'Jalan Kaki' => 1,
            'Angkutan Umum' => 2,
            'Mobil Pribadi' => 3,
            'Sepeda Motor' => 4,
            'Sepeda' => 5,
            'Lainnya' => 99,
        ];
        return $map[$t] ?? 4;
    }

    private function mapJalurDaftar($jalur)
    {
        $map = [
            'SNMPTN' => 1,
            'SNBP' => 1,
            'SBMPTN' => 2,
            'SNBT' => 2,
            'Mandiri' => 3,
            'Prestasi' => 4,
            'Beasiswa' => 5,
            'Kerjasama' => 6,
            'Transfer' => 7,
            'Pindahan' => 7,
        ];
        return $map[$jalur] ?? 3;
    }

    /**
     * Ambil referensi Perguruan Tinggi dari Neo Feeder (GetAllPT)
     */
    public function getReferensiPT(string $filter = '', int $limit = 50, int $offset = 0)
    {
        return $this->feederService->request('GetAllPT', [
            'filter' => $filter,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    /**
     * Ambil referensi Program Studi dari Neo Feeder (GetAllProdi)
     */
    public function getReferensiProdi(string $filter = '', int $limit = 50, int $offset = 0)
    {
        return $this->feederService->request('GetAllProdi', [
            'filter' => $filter,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}
