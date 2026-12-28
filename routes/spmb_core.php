<?php

use App\Http\Controllers\API\Spmb\CalonMahasiswaController;
use App\Http\Controllers\API\Spmb\DaftarUlangController;
use App\Http\Controllers\API\Spmb\HasilSeleksiController;
use App\Http\Controllers\API\Spmb\LaporanSpmbController;
use App\Http\Controllers\API\Spmb\MasterSpmbController;
use App\Http\Controllers\API\Spmb\PendaftaranController;
use App\Http\Controllers\API\Spmb\PendaftaranImportController;
use App\Http\Controllers\API\Spmb\PendaftaranManualController;
use App\Http\Controllers\API\Spmb\PotonganCalonController;
use App\Http\Controllers\API\Spmb\SpmbKuotaProdiController;
use App\Http\Controllers\API\Spmb\SpmbSekolahMitraController;
use App\Http\Controllers\API\Spmb\MasterSekolahController;
use App\Http\Controllers\API\Spmb\SpmbKodeDiskonController;


/*
|--------------------------------------------------------------------------
| SPMB Core Routes — Alur Inti: Master -> Pendaftaran -> Verifikasi -> Daftar Ulang -> Konversi NIM
|--------------------------------------------------------------------------
| File ini dimuat oleh bootstrap/app.php dengan middleware auth:api dan prefix spmb.
| Agent pengembang: APPEND route baru di akhir file ini (jangan ubah route yang sudah ada).
|*/

// Master Data SPMB
Route::get('jalur', [MasterSpmbController::class, 'getJalurMasuk']);
Route::get('jalur/{id}', [MasterSpmbController::class, 'showJalurMasuk']);
Route::post('jalur', [MasterSpmbController::class, 'storeJalurMasuk']);
Route::put('jalur/{id}', [MasterSpmbController::class, 'updateJalurMasuk']);
Route::delete('jalur/{id}', [MasterSpmbController::class, 'destroyJalurMasuk']);

Route::get('sekolah-mitra', [SpmbSekolahMitraController::class, 'index']);
Route::post('sekolah-mitra', [SpmbSekolahMitraController::class, 'store']);

Route::get('gelombang', [MasterSpmbController::class, 'getGelombang']);
Route::get('gelombang/resolve', [MasterSpmbController::class, 'resolveGelombang']);
Route::get('gelombang/prodi-tersedia', [MasterSpmbController::class, 'prodiTersedia']);
Route::get('gelombang/{id}', [MasterSpmbController::class, 'showGelombang']);
Route::post('gelombang', [MasterSpmbController::class, 'storeGelombang']);
Route::put('gelombang/{id}', [MasterSpmbController::class, 'updateGelombang']);
Route::delete('gelombang/{id}', [MasterSpmbController::class, 'destroyGelombang']);



// Pendaftaran SPMB
Route::middleware('can:spmb.manage')->get('pendaftaran', [PendaftaranController::class, 'index']);

Route::middleware('can:spmb.manage')->get('pendaftaran/export', [PendaftaranImportController::class, 'export']);

// Calon Mahasiswa specific routes must be before {id} param route
Route::get('pendaftaran/me', [CalonMahasiswaController::class, 'myPendaftaran']);
Route::post('pendaftaran/biodata', [CalonMahasiswaController::class, 'storeBiodata']);
Route::post('pendaftaran/terbitkan-tagihan', [CalonMahasiswaController::class, 'issueRegistrationInvoice']);
Route::post('pendaftaran/batalkan-tagihan', [CalonMahasiswaController::class, 'batalkanTagihan']);
Route::post('pendaftaran/berkas', [CalonMahasiswaController::class, 'uploadBerkas']);
Route::post('pendaftaran/finalize', [CalonMahasiswaController::class, 'finalize']);
Route::post('pendaftaran/reissue-va', [CalonMahasiswaController::class, 'reissueVa']);
Route::post('pendaftaran/reset', [CalonMahasiswaController::class, 'resetPendaftaran']);
Route::middleware('can:spmb.manage')->post('pendaftaran/sync-external', [PendaftaranController::class, 'syncExternal']);

// Keputusan massal (diproses antrean di server). Harus sebelum pendaftaran/{id}.
Route::middleware('can:spmb.manage')->post('pendaftaran/keputusan-massal', [\App\Http\Controllers\API\Spmb\KeputusanMassalController::class, 'store']);
Route::middleware('can:spmb.manage')->get('pendaftaran/keputusan-massal/terakhir', [\App\Http\Controllers\API\Spmb\KeputusanMassalController::class, 'aktif']);
Route::middleware('can:spmb.manage')->get('pendaftaran/keputusan-massal/{id}', [\App\Http\Controllers\API\Spmb\KeputusanMassalController::class, 'show'])->whereNumber('id');
Route::get('pendaftaran/{id}', [PendaftaranController::class, 'show']);
Route::middleware('can:spmb.manage')->put('pendaftaran/{id}', [PendaftaranController::class, 'update'])->whereNumber('id');
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/kode-diskon', [PendaftaranController::class, 'terapkanKodeDiskon'])->whereNumber('id');
Route::get('pendaftaran/{id}/sk-lulus', [PendaftaranController::class, 'downloadSkLulus']);
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/terbitkan-sk', [PendaftaranController::class, 'terbitkanSk']);
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/status', [PendaftaranController::class, 'updateStatus']);
Route::middleware('can:spmb.manage')->post('pendaftaran/berkas/{id}/verify', [PendaftaranController::class, 'verifyBerkas']);
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/konversi-mahasiswa', [PendaftaranController::class, 'konversiMahasiswa']);

// Potongan biaya kustom per calon mahasiswa (Admin SPMB)
Route::middleware('can:spmb.potongan.read')->get('pendaftaran/{id}/potongan', [PotonganCalonController::class, 'index']);
Route::middleware('can:spmb.potongan.create')->post('pendaftaran/{id}/potongan', [PotonganCalonController::class, 'store']);
Route::middleware('can:spmb.potongan.update')->put('potongan-calon/{id}', [PotonganCalonController::class, 'update']);
Route::middleware('can:spmb.potongan.delete')->delete('potongan-calon/{id}', [PotonganCalonController::class, 'destroy']);

// Penetapan Hasil Seleksi (Admin SPMB)
Route::middleware('can:spmb.seleksi.read')->get('pendaftaran/{id}/hasil-seleksi', [HasilSeleksiController::class, 'show']);
Route::middleware('can:spmb.seleksi.update')->post('pendaftaran/{id}/tetapkan-kelulusan', [HasilSeleksiController::class, 'tetapkan']);

// Seleksi & Verifikasi (Admin SPMB)
// (Dikonsolidasikan ke PendaftaranController — endpoint /pendaftar lama dihapus)

// Kuota Program Studi
Route::apiResource('kuota-prodi', SpmbKuotaProdiController::class);

// Daftar Ulang
Route::get('daftar-ulang/{pendaftaran_id}/rincian', [DaftarUlangController::class, 'rincian']);
Route::post('daftar-ulang/{pendaftaran_id}/generate-tagihan', [DaftarUlangController::class, 'generateTagihan']);
Route::post('daftar-ulang/{pendaftaran_id}/konfirmasi', [DaftarUlangController::class, 'konfirmasi']);

// Laporan & Export Data
Route::get('laporan/statistik', [LaporanSpmbController::class, 'statistik']);
Route::get('laporan/export-csv', [LaporanSpmbController::class, 'exportCsv']);

// Referral (Kode Rujukan Mahasiswa Baru) — data milik pengguna yang login.
Route::post('kode-diskon/validate', [SpmbKodeDiskonController::class, 'validateCode']);

Route::get('referral/saya', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'me']);
Route::get('referral/saya/usages', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'usages']);
Route::post('referral/payout', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'payout']);
Route::get('referral/payout/{payout}/download', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'downloadPayout'])->whereNumber('payout');

// Laporan Referral (Admin/Panitia SPMB) — konsisten dengan modul laporan lain.
Route::middleware('can:spmb.laporan.read')->group(function () {
    Route::get('laporan/referral', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'report']);
    Route::get('laporan/referral-summary', [\App\Http\Controllers\API\Spmb\ReferralController::class, 'summary']);
});

// Master Biaya SPMB (Dinamis)
Route::middleware('can:spmb.manage')->group(function () {
    Route::apiResource('master/kode-diskon', SpmbKodeDiskonController::class)
        ->parameters(['kode-diskon' => 'id'])
        ->except(['create', 'edit']);

    Route::get('master/komponen-biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'getKomponen']);
    Route::get('master/komponen-biaya-role-options', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'roleOptions']);
    Route::get('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'showKomponen']);
    Route::post('master/komponen-biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'storeKomponen']);
    Route::put('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'updateKomponen']);
    Route::delete('master/komponen-biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'destroyKomponen']);
    Route::post('master/komponen-biaya/{id}/restore', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'restoreKomponen']);

    Route::get('master/biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'index']);
    Route::get('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'show']);
    Route::post('master/biaya', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'store']);
    Route::put('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'update']);
    Route::delete('master/biaya/{id}', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'destroy']);
    Route::post('master/biaya/{id}/restore', [\App\Http\Controllers\API\Spmb\MasterBiayaSpmbController::class, 'restore']);

    // Template Surat SPMB
    Route::get('template-surat-arsip-opsi', [\App\Http\Controllers\API\Spmb\TemplateSuratSpmbController::class, 'arsipOptions']);
    Route::get('template-surat-pegawai-opsi', [\App\Http\Controllers\API\Spmb\TemplateSuratSpmbController::class, 'pegawaiOptions']);
    Route::get('template-surat/{templateSurat}/preview', [\App\Http\Controllers\API\Spmb\TemplateSuratSpmbController::class, 'preview']);
    Route::apiResource('template-surat', \App\Http\Controllers\API\Spmb\TemplateSuratSpmbController::class)
        ->parameters(['template-surat' => 'templateSurat']);
});

// Input manual calon dari formulir kertas — hanya dapat diakses Admin SPMB.
Route::middleware('can:spmb.manage')->get('pendaftaran/manual/referrers', [PendaftaranManualController::class, 'referrers']);
Route::middleware('can:spmb.manage')->get('pendaftaran/manual/third-parties', [PendaftaranManualController::class, 'thirdParties']);
Route::middleware('can:spmb.manage')->post('pendaftaran/manual/third-parties', [PendaftaranManualController::class, 'storeThirdParty']);
Route::middleware('can:spmb.manage')->post('pendaftaran/manual', [PendaftaranManualController::class, 'store']);

// Import pendaftar dari Excel sistem lama (preview lalu simpan) — Admin SPMB.
Route::middleware('can:spmb.manage')->get('pendaftaran/import/template', [PendaftaranImportController::class, 'template']);
Route::middleware('can:spmb.manage')->post('pendaftaran/import/preview', [PendaftaranImportController::class, 'preview']);
Route::middleware('can:spmb.manage')->post('pendaftaran/import', [PendaftaranImportController::class, 'import']);
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/bukti-transfer', [PendaftaranManualController::class, 'storeProof'])
    ->whereNumber('id');
Route::middleware('can:spmb.manage')->post('pendaftaran/{id}/bukti-transfer/{proofId}/terima', [PendaftaranManualController::class, 'terimaProof'])
    ->whereNumber(['id', 'proofId']);
Route::middleware('can:spmb.manage')->get('pendaftaran/{id}/bukti-transfer/{proofId}', [PendaftaranManualController::class, 'downloadProof'])
    ->whereNumber(['id', 'proofId']);

// Master sekolah asal (hasil Create dari form pendaftaran)
Route::middleware('auth:api')->group(function () {
    Route::get('master-sekolah', [MasterSekolahController::class, 'index']);
    Route::post('master-sekolah', [MasterSekolahController::class, 'store']);
});

// Ujian CBT SPMB (Admin Bank Soal, Periode CBT, Peserta, Rekap & Runner Calon Mahasiswa)
Route::prefix('cbt')->group(function () {
    Route::get('kategori', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'listKategori']);
    Route::post('kategori', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'storeKategori']);
    Route::put('kategori/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'updateKategori'])->whereNumber('id');
    Route::delete('kategori/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'destroyKategori'])->whereNumber('id');

    Route::post('gambar', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'uploadGambar'])->middleware('throttle:60,1');
    Route::get('soal', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'listSoal']);
    Route::post('soal', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'storeSoal']);
    Route::get('soal/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'showSoal'])->whereNumber('id');
    Route::put('soal/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'updateSoal'])->whereNumber('id');
    Route::delete('soal/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'destroySoal'])->whereNumber('id');
    Route::post('soal/{soalId}/opsi', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'storeOpsi'])->whereNumber('soalId');
    Route::put('soal/{soalId}/opsi/{opsiId}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'updateOpsi'])->whereNumber(['soalId', 'opsiId']);
    Route::delete('soal/{soalId}/opsi/{opsiId}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'destroyOpsi'])->whereNumber(['soalId', 'opsiId']);

    Route::get('ujian', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'listUjian']);
    Route::post('ujian', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'storeUjian']);
    Route::get('ujian/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'showUjian'])->whereNumber('id');
    Route::put('ujian/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'updateUjian'])->whereNumber('id');
    Route::delete('ujian/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'destroyUjian'])->whereNumber('id');
    Route::get('ujian/{id}/soal', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'listUjianSoal'])->whereNumber('id');
    Route::post('ujian/{id}/soal/sync', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'syncUjianSoal'])->whereNumber('id');
    Route::post('ujian/{id}/soal/{ujianSoalId}/anulir', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'anulirSoal'])->whereNumber(['id', 'ujianSoalId']);
    Route::get('ujian/{id}/peserta', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'listPeserta'])->whereNumber('id');

    // Batch soal (paket) dan pemilihannya pada periode
    Route::get('batch', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'index']);
    Route::post('batch', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'store']);
    Route::get('batch/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'show'])->whereNumber('id');
    Route::put('batch/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'update'])->whereNumber('id');
    Route::delete('batch/{id}', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'destroy'])->whereNumber('id');
    Route::put('ujian/{id}/batch', [\App\Http\Controllers\API\Spmb\SpmbCbtBatchController::class, 'pilihUntukUjian'])->whereNumber('id');

    // Portal & Runner Calon Mahasiswa
    Route::get('saya', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'listUjianSaya']);
    Route::post('saya/gabung', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'gabungUjian'])->middleware('throttle:10,1');
    Route::post('saya/{ujianId}/mulai', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'mulaiAttempt'])->whereNumber('ujianId');
    Route::get('attempt/{attemptId}/soal', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'getSoalAttempt'])->whereNumber('attemptId');
    Route::put('attempt/{attemptId}/autosave', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'autosaveAttempt'])->whereNumber('attemptId');
    Route::post('attempt/{attemptId}/submit', [\App\Http\Controllers\API\Spmb\SpmbCbtPesertaController::class, 'submitAttempt'])->whereNumber('attemptId');
    // Rekap Hasil & Evaluasi Panitia PMB
    Route::get('rekap', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'rekapHasil']);
    Route::get('rekap/export', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'exportRekap']);
    Route::get('attempt/{attemptId}/evaluasi', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'showAttemptEvaluasi'])->whereNumber('attemptId');
    Route::patch('attempt/{attemptId}/evaluasi', [\App\Http\Controllers\API\Spmb\SpmbCbtAdminController::class, 'updateAttemptEvaluasi'])->whereNumber('attemptId');
});
