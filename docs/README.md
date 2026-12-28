# Dokumentasi API — Integrated Sistem Backend

> **Base URL**: `http://localhost:8000`  
> **Format Response**: `application/json`  
> **OAuth2 Server**: Laravel Passport v13  
> **Versi**: 2.0.0 — SSO Ready

---

## 🔐 Modul IAM & Auth Center

| Controller | Deskripsi | Dokumen |
|---|---|---|
| AuthController | Login, register, logout, MFA, verifikasi | [docs/api/IAM/AuthController.md](api/IAM/AuthController.md) |
| AuthController (Mobile) | Autentikasi mobile staf/dosen, validasi SIMPEG, consent UU PDP & enrollment wajah multi-pose | [docs/api/Auth/AuthController.md](api/Auth/AuthController.md) |
| UserController | CRUD pengguna, toggle status | [docs/api/IAM/UserController.md](api/IAM/UserController.md) |
| RoleController | CRUD peran (Role) pengguna | [docs/api/IAM/RoleController.md](api/IAM/RoleController.md) |
| PermissionController | CRUD hak akses sistem | [docs/api/IAM/PermissionController.md](api/IAM/PermissionController.md) |
| RoleAssignmentController | Pemetaan relasi User-Role dan Role-Permission | [docs/api/IAM/RoleAssignmentController.md](api/IAM/RoleAssignmentController.md) |
| UserSessionController | Pemantauan & pencabutan sesi pengguna | [docs/api/IAM/UserSessionController.md](api/IAM/UserSessionController.md) |
| HelpdeskController | Chat pengaduan ke Unit TI dan portal Pusat Pengaduan | [docs/api/IAM/HelpdeskController.md](api/IAM/HelpdeskController.md) |
| AuditLogController | Rekaman log sistem (Akuntabilitas) | [docs/api/IAM/AuditLogController.md](api/IAM/AuditLogController.md) |
| SystemSettingController | Pengaturan terpusat sistem (branding nama website/logo, SMTP, R2, Feeder, LMS, rotasi token & geofence presensi opsional `lms_presensi_geofence_wajib`) dan mapping akun penerima notifikasi admin SPMB | [docs/api/IAM/SystemSettingController.md](api/IAM/SystemSettingController.md) |
| IamApiIntegrationController | Pengaturan integrasi API, mode PDDIKTI Neo Feeder/Custom API/**SISTER WS 1.0 (`simpeg_sister_sdm`)**, impor Prodi/Kurikulum/Mata Kuliah/Mahasiswa/Dosen/Kelas Kuliah/KRS/Nilai/**KHS (`siakad_khs`)** historis (termasuk pratinjau read-only, filter periode, dan hitung ulang KHS), sinkronisasi ID SDM SISTER ke SIMPEG, serta sinkronisasi SIAKAD/SIKEU, serta **sync master OBE via Custom API (`siakad_obe_rumpun_mk`, `siakad_obe_jenis_cpl`, `siakad_obe_profil_lulusan`, `siakad_obe_profesi_karir`, `siakad_obe_cpl`, `siakad_obe_pemetaan_cpl_pl`; kontrak payload ditetapkan sistem ini, prompt sumber di `source_prompt`)** | [docs/api/IAM/IamApiIntegrationController.md](api/IAM/IamApiIntegrationController.md); sync master OBE Bahan Kajian (`siakad_obe_bahan_kajian`) via custom API di queue; pemetaan CPL-BK (`siakad_obe_pemetaan_cpl_bk`); pemetaan BK-MK (`siakad_obe_pemetaan_bk_mk`); pemetaan CPL-MK (`siakad_obe_pemetaan_cpl_mk`); prasyarat sync OBE (`GET /{id}/prerequisites`); rumusan CPMK (`siakad_obe_cpmk`); pemetaan CPL-CPMK-MK; lima referensi RPS; dokumen RPS |
| MenuController | Menu dinamis per modul, grouping `parent_id`/`#section`, aturan ikon rail, dan Master Menu | [docs/api/IAM/MenuController.md](api/IAM/MenuController.md) |
| ModuleController | Master modul sistem, metadata tema publik (`/api/modules/themes`), & endpoint modul dinamis pengguna (`my-modules`) | [docs/api/IAM/ModuleController.md](api/IAM/ModuleController.md) |

---

## ⚙️ Modul System (Referensi & Konfigurasi)

| Controller | Deskripsi | Dokumen |
|---|---|---|
| MasterReferensiController | Manajemen data item referensi umum, kode, modul, dan status aktif | [docs/api/System/MasterReferensiController.md](api/System/MasterReferensiController.md) |
| SystemNotificationController | Inbox pribadi lintas modul (termasuk notifikasi pembayaran SIKEU), pemicu SPMB, status baca, serta alias API inbox untuk Flutter | [docs/api/System/SystemNotificationController.md](api/System/SystemNotificationController.md) |
| FileStreamController | Stream berkas privat generik via Signed URL (tanpa Bearer) | [docs/api/System/FileStreamController.md](api/System/FileStreamController.md) |
| MasterTipeReferensiController | Manajemen kategori master tipe referensi sistem | [docs/api/System/MasterTipeReferensiController.md](api/System/MasterTipeReferensiController.md) |

---

## 📝 Modul SPMB

| Controller | Deskripsi | Dokumen |
|---|---|---|
| MasterSpmbController | Master referensi SPMB (Tahun Akademik, Jalur, Gelombang per jalur & prodi termasuk `gelombang/prodi-tersedia`, Opsi, Rincian Beban Pendaftaran) | [docs/api/SPMB/MasterSpmbController.md](api/SPMB/MasterSpmbController.md) |
| SpmbKuotaProdiController | Manajemen kuota penerimaan calon mahasiswa baru per program studi | [docs/api/SPMB/SpmbKuotaProdiController.md](api/SPMB/SpmbKuotaProdiController.md) |
| MasterBiayaSpmbController | Master biaya SPMB per jalur masuk & program studi | [docs/api/SPMB/MasterBiayaSpmbController.md](api/SPMB/MasterBiayaSpmbController.md) |
| SpmbKodeDiskonController | Kode diskon per komponen biaya dengan scope jalur masuk & program studi, serta pratinjau | [docs/api/SPMB/SpmbKodeDiskonController.md](api/SPMB/SpmbKodeDiskonController.md) |
| TarifUktSpmbController (DIHAPUS) | Pengganti: MasterBiayaSpmbController (beban pendaftaran/daftar ulang) | [docs/api/SPMB/TarifUktSpmbController.md](api/SPMB/TarifUktSpmbController.md) |
| CalonMahasiswaController | Draft biodata, penerbitan dan pembatalan invoice, klaim diskon transaksional, berkas dan status pembayaran calon | [docs/api/SPMB/CalonMahasiswaController.md](api/SPMB/CalonMahasiswaController.md) |
| PendaftaranController | Data pendaftar admin SPMB: daftar, detail (termasuk ringkasan pembayaran daftar ulang), verifikasi berkas & status, kode diskon susulan, sinkronisasi API eksternal | [docs/api/SPMB/PendaftaranController.md](api/SPMB/PendaftaranController.md) |
| PendaftaranManualController | Input pendaftaran dari formulir kertas, akun calon otomatis, referral berbasis pilihan user, daftar pihak ketiga, dan bukti transfer privat | [docs/api/SPMB/PendaftaranManualController.md](api/SPMB/PendaftaranManualController.md) |
| PendaftaranImportController | Import pendaftar dari Excel legacy (template, preview, simpan) beserta pembuatan akun calon, serta ekspor pendaftar dalam format import | [docs/api/SPMB/PendaftaranImportController.md](api/SPMB/PendaftaranImportController.md) |
| ReferralController | Kode referral mahasiswa baru: validasi, statistik mandiri, reward per role, payout (bukti PDF) & laporan | [docs/api/SPMB/ReferralController.md](api/SPMB/ReferralController.md) |
| DaftarUlangController | Pratinjau rincian (`/rincian`), tagihan & konfirmasi daftar ulang calon mahasiswa lulus | [docs/api/SPMB/DaftarUlangController.md](api/SPMB/DaftarUlangController.md) |
| PotonganCalonController | Potongan biaya kustom per calon mahasiswa (per komponen biaya) | [docs/api/SPMB/PotonganCalonController.md](api/SPMB/PotonganCalonController.md) |
| HasilSeleksiController | Penetapan hasil seleksi/kelulusan calon mahasiswa | [docs/api/SPMB/HasilSeleksiController.md](api/SPMB/HasilSeleksiController.md) |
| KeputusanMassalController | Keputusan massal pendaftar (lulus/gagal administrasi, lulus seleksi, konversi) diproses antrean di server, progres dan hasil per pendaftar | [docs/api/SPMB/KeputusanMassalController.md](api/SPMB/KeputusanMassalController.md) |
| LaporanSpmbController | Statistik & export laporan pendaftaran SPMB | [docs/api/SPMB/LaporanSpmbController.md](api/SPMB/LaporanSpmbController.md) |
| TemplateSuratSpmbController | Manajemen template surat kelulusan (SK Tanda Lulus) dinamis & pratinjau PDF | [docs/api/SPMB/TemplateSuratSpmbController.md](api/SPMB/TemplateSuratSpmbController.md) |
| SkVerifikasiController | Validasi publik QR keaslian SK Tanda Lulus SPMB | [docs/api/SPMB/SkVerifikasiController.md](api/SPMB/SkVerifikasiController.md) |
| MasterSekolahController | Master sekolah asal hasil Create pada form pendaftaran (cari & tambah, idempoten) | [docs/api/SPMB/MasterSekolahController.md](api/SPMB/MasterSekolahController.md) |
| BerkasRequirementController | Persyaratan berkas per jalur masuk; tambah satu atau banyak sekaligus (jalur × label, satu baris per kombinasi) | [docs/api/SPMB/BerkasRequirementController.md](api/SPMB/BerkasRequirementController.md) |
| SpmbCbtController | Manajemen Bank Soal CBT, Periode Ujian per Gelombang/Jalur/Prodi, Portal & Runner Calon Mahasiswa, serta Rekap & Evaluasi Kelayakan Beasiswa | [docs/api/SPMB/SpmbCbtController.md](api/SPMB/SpmbCbtController.md) |
| SpmbCbtAdminController | Unggah gambar soal/opsi CBT (ringkasan; detail di SpmbCbtController) | [docs/api/SPMB/SpmbCbtAdminController.md](api/SPMB/SpmbCbtAdminController.md) |
| SpmbCbtBatchController | Batch (paket) soal CBT dan pemilihannya pada periode ujian | [docs/api/SPMB/SpmbCbtBatchController.md](api/SPMB/SpmbCbtBatchController.md) |

---

## 🚀 Server & Deployment

| Topik | Deskripsi | Dokumen |
|---|---|---|
| Konfigurasi Queue (Supervisor) | Cara menjalankan *background jobs* 24/7 di VPS/HestiaCP | [SERVER_SETUP.md](SERVER_SETUP.md) |
| Verifikasi Notifikasi SPMB | Hasil tes, build, baseline kegagalan lama, dan status audit sebelum commit | [spmb-notifications-2026-11-11.md](verification/spmb-notifications-2026-11-11.md) |

---

## 🎓 Modul SIAKAD

| Controller | Deskripsi | Dokumen |
|---|---|---|
| AdminProdiController | Penugasan Admin OBE / Tim Kurikulum per Prodi, opsi personel eligible, plotting menu khusus OBE, dan impersonasi personel prodi | [docs/api/SIAKAD/AdminProdiController.md](api/SIAKAD/AdminProdiController.md) |
| AkademikController | Master akademik + opsi referensi dropdown (jenjang, akreditasi, tipe MK, mode penilaian) | [docs/api/SIAKAD/AkademikController.md](api/SIAKAD/AkademikController.md) |
| FeederSyncController | Sinkronisasi Neo Feeder PDDikti (Dosen, Penugasan, Ajar, Mahasiswa, Kelas) | [docs/api/SIAKAD/FeederSyncController.md](api/SIAKAD/FeederSyncController.md) |
| NilaiDosenController | Input, template, upload, publikasi, dan export nilai per kelas yang diampu | [docs/api/SIAKAD/NilaiDosenController.md](api/SIAKAD/NilaiDosenController.md) |
| MahasiswaController | Data mahasiswa, NIM, pengajuan konversi oleh mahasiswa, pemetaan prodi, persetujuan PA/kaprodi, dan penugasan PA | [docs/api/SIAKAD/MahasiswaController.md](api/SIAKAD/MahasiswaController.md) |
| RpsMahasiswaController | RPS hanya-baca untuk mahasiswa: mata kuliah dari KRS sendiri (filter semester, kurikulum, dosen, status) dan detail RPS yang disetujui | [docs/api/SIAKAD/RpsMahasiswaController.md](api/SIAKAD/RpsMahasiswaController.md) |
| PindahProdiController | Pindah program studi: pengajuan, sign-off keuangan, approval akademik, apply + event ke SIKEU | [docs/api/SIAKAD/PindahProdiController.md](api/SIAKAD/PindahProdiController.md) |
| ObeController | Kurikulum OBE (CPL/CPMK, Sub-CPMK, Profil Lulusan, Bahan Kajian, RPS, Nilai, Bank Soal & Kategori Opsi) + **import bank soal (XLSX), template import, bulk delete & bulk move** | [docs/api/SIAKAD/ObeController.md](api/SIAKAD/ObeController.md) |
| ObeMasterController | Master OBE (rumpun MK, jenis CPL, profesi/prospek karir, rubrik penilaian, & aturan beban SKS KRS) | [docs/api/SIAKAD/ObeMasterController.md](api/SIAKAD/ObeMasterController.md) |
| NilaiKoreksiController | Pengajuan, persetujuan, penolakan, dan audit koreksi nilai konvensional/OBE | [docs/api/SIAKAD/NilaiKoreksiController.md](api/SIAKAD/NilaiKoreksiController.md) |
| PerkuliahanController | Kelas, KRS & monitoring prodi/mahasiswa (siapa belum mengisi, mata kuliah belum diambil), nilai (**nilai bersumber PDDikti ditolak 422 pada update**), transkrip (**mata kuliah efektif untuk KRS historis**), pertemuan & absensi | [docs/api/SIAKAD/PerkuliahanController.md](api/SIAKAD/PerkuliahanController.md) |
| KelasGabunganController | Pengelompokan 2+ jadwal kelas ke Grup Kelas Gabungan (anti-bentrok, scope Kaprodi) dengan sinkronisasi sesi presensi, token/QR dinamis, & jurnal di LMS/Mobile tanpa double-count absensi | [docs/api/SIAKAD/KelasGabunganController.md](api/SIAKAD/KelasGabunganController.md) |
| PaketKrsController | Paket MK per rombel, riwayat MK rombel, lampiran nomor SK Arsip, ambil paket KRS 1-klik, & hak akses KRS | [docs/api/SIAKAD/PaketKrsController.md](api/SIAKAD/PaketKrsController.md) |
| StatusAkademikController | Cuti, riwayat status, pengesahan KHS, & rekap absensi | [docs/api/SIAKAD/StatusAkademikController.md](api/SIAKAD/StatusAkademikController.md) |
| KelulusanController | Yudisium/kelulusan & sensing status bermasalah | [docs/api/SIAKAD/KelulusanController.md](api/SIAKAD/KelulusanController.md) |
| KartuUjianController | Kartu ujian UTS/UAS + QR validasi publik | [docs/api/SIAKAD/KartuUjianController.md](api/SIAKAD/KartuUjianController.md) |
| DokumenController | Dokumen resmi KHS/Transkrip + QR validasi publik | [docs/api/SIAKAD/DokumenController.md](api/SIAKAD/DokumenController.md) |
| PaController | Pembimbing Akademik: rekap, catatan jurnal (CRUD), SIMPA, my-pa, cetak PDF, monitoring (kehadiran/prestasi/risiko/alerts), jadwal & konsultasi, PKL/PL/Magang, insiden+konseling+eskalasi, laporan bulanan | [docs/api/SIAKAD/PaController.md](api/SIAKAD/PaController.md) |
| PklController | Praktek Kerja Lapangan (PKL) / Magang: pendaftaran usulan, verifikasi kaprodi/admin, logbook asistensi harian, dan penilaian komprehensif dua arah (lapangan & dosen) | [docs/api/SIAKAD/PklController.md](api/SIAKAD/PklController.md) |
| TugasAkhirController | Siklus Tugas Akhir / Skripsi: pengajuan proposal judul, verifikasi kaprodi & pembimbing 1 & 2, logbook asistensi bimbingan, penjadwalan sidang, input nilai penguji & konversi nilai akhir | [docs/api/SIAKAD/TugasAkhirController.md](api/SIAKAD/TugasAkhirController.md) |


---

## 📚 Modul LMS (standalone, pisah dari SIAKAD)

| Controller | Deskripsi | Dokumen |
|---|---|---|
| QuizController | Quiz per pertemuan + tryout level kelas, **tryout ujian khusus (di luar MK)**, **multi-dosen kolaborator**, **batch peserta (kelas/prodi/angkatan/KRS)**, & **agregat level modul** (batch-loading tanpa kunci, autosave, auto-grade, OBE sync) + **export hasil quiz/tryout (CSV/XLSX)** | [docs/api/LMS/QuizController.md](api/LMS/QuizController.md) |
| ForumController | Forum diskusi per kelas (topik + pesan/balasan 1 level), **topik default "Diskusi Umum" via aksi eksplisit** (idempoten) & daftar topik agregat level modul (read-only). Otorisasi memakai permission khusus `lms.forum.*` + Policy, bukan pinjam permission SIAKAD | [docs/api/LMS/ForumController.md](api/LMS/ForumController.md) |
| LmsController | LMS standalone (`/api/v1/lms`, UI `/lms`): kelas/my per periode (default periode aktif), materi, tugas + OBE sync, pengumpulan tugas (kirim/perbarui/tarik kembali), pengaturan kelas, **jurnal presensi terintegrasi pada `siakad_pertemuan` (GET/PUT `/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal`: jenis kegiatan, ruangan master SINAPRA, bukti privat via Signed URL)**, **sesi presensi jurnal dosen & QR/token rotasi 30 detik (`buka-sesi`, `token-aktif`, `scan`, alias `check-in`, `sesi-aktif`), mode presensi `online`/`offline` dengan QR `RAG-PRESENSI`, TTL maksimal dua interval rotasi, geofence opsional, dan auto-close jendela presensi**, izin, **export laporan (nilai/absensi/izin/pengumpulan) CSV/XLSX**, **cetak PDF kehadiran kelas & rekap per prodi (inline, Dompdf)**, **dashboard ringkasan split role**, **pengaturan level modul (`lms_*`) + pengaturan publik**. Otorisasi tetap Gate `siakad.kelas.*` + `lms.pengaturan.*` | [docs/api/LMS/LmsController.md](api/LMS/LmsController.md) |
| LmsPresensiController | Monitoring keaktifan mengajar dan rekap presensi lokal RAG/SIAKAD + export CSV/XLSX. Tidak terhubung ke sistem legacy | [docs/api/LMS/LmsPresensiController.md](api/LMS/LmsPresensiController.md) |
| LmsNotifikasiController | Notifikasi in-app LMS (LMS-04): daftar notifikasi personal, tandai sudah dibaca (satu/semua), jumlah belum dibaca. Notifikasi disimpan (idempoten via `dedup_key`) & diisi oleh command terjadwal `lms:notifikasi-deadline` | [docs/api/LMS/LmsNotifikasiController.md](api/LMS/LmsNotifikasiController.md) |
| LmsTranslationController | Translasi multi-bahasa ID/EN otomatis (Google, Gemini, DeepL, LibreTranslate) berbasis `core_system_settings` + cache DB `lms_translations` + uji koneksi provider | [docs/api/LMS/LmsTranslationController.md](api/LMS/LmsTranslationController.md) |

**Panduan operasional LMS:**
- 📊 [Matriks Kapabilitas & Checklist QA per Role](LMS_CAPABILITY_MATRIX_QA.md) — cakupan quiz/tryout, bank soal, forum, notifikasi, dashboard, pengaturan; termasuk regresi kebocoran kunci jawaban dan penyelarasan menu Diskusi.
- 🧭 [Analisis Gap & Implementation Plan (dokumen rencana historis)](LMS_GAP_ANALYSIS_PLAN.md) — integrasi PresensiV2 **dibatalkan**; presensi dan jurnal memakai data lokal RAG/SIAKAD (`siakad_pertemuan`).

---

## 📱 Modul Aplikasi Mobile (`/api/v1/mobile`)

| Controller | Deskripsi | Dokumen |
|---|---|---|
| AuthController | Autentikasi mobile staf/dosen, validasi SIMPEG, consent UU PDP, pendaftaran wajah multi-pose & reset biometrik | [docs/api/Auth/AuthController.md](api/Auth/AuthController.md) |
| MobileMahasiswaController | Gateway API terpadu khusus Aplikasi Mobile Mahasiswa: Login (`/auth/login`), Beranda (`/home`), Periode Akademik (default periode aktif), Presensi QR Scanner 30 Detik (`/presensi/scan`, alias self check-in `/presensi/check-in`, `/presensi/sesi-aktif`, `/presensi/rekap`), LMS (`/lms/*`), SIAKAD (`/siakad/profil`, `/jadwal`, `/krs`, `/khs`, `/transkrip`), & SIKEU (`/sikeu/ringkasan`, `/tagihan`, `/pembayaran`, `/beasiswa`, `/dispensasi`, `/komponen-pembayaran`, `/buat-tagihan`, `/payment-channels`, `/invoice-batch`, `/tagihan/{id}/terbitkan-h2h`, `/tagihan/{id}/checkout`) | [docs/api/MOBILE/MobileMahasiswaController.md](api/MOBILE/MobileMahasiswaController.md) |
| MobileStaffController | Gateway API terpadu Aplikasi Mobile Staf & Dosen (myInU - Staff): Beranda (`/home`), Jadwal Mengajar Terintegrasi SIAKAD (`/jadwal-mengajar`), Unggah Foto Profil (`/avatar`), Input Nilai Mahasiswa OBE/KHS (`/nilai/*`), Bimbingan Akademik DPA & Approval KRS (`/bimbingan-pa/*`), Jurnal Pertemuan Perkuliahan BAP 16 Sesi & Presensi Token Dinamis (`/perkuliahan/*`, mode `online`/`offline`, QR `RAG-PRESENSI`, rotasi 30 detik, geofence opsional, dan otorisasi Dosen Pengampu), Agenda Kampus (`/agendas`), serta Kurasi Modul Terpadu: Proposal & Luaran SIPPM (`/sippm/*`), Payroll & Pengajuan Keuangan SIKEU (`/sikeu/*`), Lapor Kerusakan & Peminjaman SINAPRA (`/sinapra/*`), E-File & Persuratan ARSIP (`/arsip/*`), Bahan Ajar & Pengumuman LMS (`/lms/*`), dan SPMB Referral self-service untuk dosen/tendik aktif via helper domain User, selain permission admin SPMB (`/spmb/*`). **Gateway SIMPEG Self-Service & Payroll/Arsip detail:** Cuti (`/simpeg/cuti`), Izin Jam Kerja (`/simpeg/izin-kerja`), Surat Tugas + LPJ (`/simpeg/surat-tugas`), SK Pegawai (`/simpeg/sk-pegawai`), Kompetensi (`/simpeg/kompetensi`), Detail Payroll & Slip PDF on-demand (`/sikeu/payroll/{id}`), serta E-File privat bertanda tangan (`/arsip/e-file/*`) | [docs/api/MOBILE/MobileStaffController.md](api/MOBILE/MobileStaffController.md) |
| MobileNotifikasiController | Inbox LMS (`/notifikasi/*`), inbox sistem termasuk pembayaran SIKEU (`/notifications/*`), serta registrasi token push FCM HTTP v1 / Expo untuk Flutter (`/push-token`) | [docs/api/MOBILE/MobileNotifikasiController.md](api/MOBILE/MobileNotifikasiController.md) |
| MobileSikeuPencocokanPembayaranController | API Flutter mahasiswa untuk melihat transaksi migrasi milik sendiri dan mengajukan pencocokan ke tagihan/komponen | [docs/api/MOBILE/MobileSikeuPencocokanPembayaranController.md](api/MOBILE/MobileSikeuPencocokanPembayaranController.md) |

---

## 💰 Modul SIKEU

| Controller | Deskripsi | Dokumen |
|---|---|---|
| SikeuMasterController | Master Tarif UKT, Tarif SPMB, Jalur Kelas, Jenis Biaya, & Beasiswa | [docs/api/SIKEU/SikeuMasterController.md](api/SIKEU/SikeuMasterController.md) |
| SikeuDashboardController | Ringkasan eksekutif keuangan (penerimaan, pengeluaran, piutang, saldo kas, approval, gateway, jurnal terbaru) | [docs/api/SIKEU/SikeuDashboardController.md](api/SIKEU/SikeuDashboardController.md) |
| ExternalTagihanController | Penerbitan Tagihan Eksternal & Riwayat Pembayaran | [docs/api/SIKEU/ExternalTagihanController.md](api/SIKEU/ExternalTagihanController.md) |
| SpmBSikeuCallbackController | Webhook Callback Integrasi Pelunasan Biaya SPMB | [docs/api/SIKEU/SpmBSikeuCallbackController.md](api/SIKEU/SpmBSikeuCallbackController.md) |
| SpmbIntegration | Rangkuman Integrasi Tarif & Callback SPMB | [docs/api/SIKEU/SpmbIntegration.md](api/SIKEU/SpmbIntegration.md) |
| MahasiswaTagihanController | Portal Tagihan Mahasiswa Mandiri & Invoice | [docs/api/SIKEU/MahasiswaTagihanController.md](api/SIKEU/MahasiswaTagihanController.md) |
| PiutangMahasiswaController | Rekapitulasi Piutang Mahasiswa & Export Excel | [docs/api/SIKEU/PiutangMahasiswaController.md](api/SIKEU/PiutangMahasiswaController.md) |
| DispensasiTagihanController | Permohonan Dispensasi Tagihan & Cetak Bukti | [docs/api/SIKEU/DispensasiTagihanController.md](api/SIKEU/DispensasiTagihanController.md) |
| TagihanApprovalController | Approval Pimpinan untuk Tagihan & Dispensasi | [docs/api/SIKEU/TagihanApprovalController.md](api/SIKEU/TagihanApprovalController.md) |
| UnitKasController | Master Unit Kas & Saldo Operasional | [docs/api/SIKEU/UnitKasController.md](api/SIKEU/UnitKasController.md) |
| PengajuanKasController | Pengajuan pencairan kas operasional unit, panjar dinas, persetujuan & penolakan | [docs/api/SIKEU/PengajuanKasController.md](api/SIKEU/PengajuanKasController.md) |
| PengajuanOperasionalController | Pengajuan operasional & reimbursement (PO/RMB), LPJ defisit, pencairan & jurnal otomatis | [docs/api/SIKEU/PengajuanOperasionalController.md](api/SIKEU/PengajuanOperasionalController.md) |
| PemasukanKampusController | Pencatatan Pemasukan Hibah, Donatur, & Kerjasama | [docs/api/SIKEU/PemasukanKampusController.md](api/SIKEU/PemasukanKampusController.md) |
| PengeluaranKampusController | Pengeluaran, pemetaan COA eksplisit, pemilihan unit kas, pajak, dan jurnal otomatis | [docs/api/SIKEU/PengeluaranKampusController.md](api/SIKEU/PengeluaranKampusController.md) |
| PajakKampusController | Kewajiban dan penyetoran pajak dengan unit kas serta jurnal penyetoran | [docs/api/SIKEU/PajakKampusController.md](api/SIKEU/PajakKampusController.md) |
| AkuntansiController | Chart of Accounts (COA), Jurnal Umum, & Buku Besar | [docs/api/SIKEU/AkuntansiController.md](api/SIKEU/AkuntansiController.md) |
| PajakPelaporanController | Alias nama akun untuk pelaporan pajak, publikasi mode pajak, dan penyajian nama akun tanpa mengubah jurnal sumber | [docs/api/SIKEU/PajakPelaporanController.md](api/SIKEU/PajakPelaporanController.md) |
| SaldoAwalController | Saldo awal (opening balance): draft, posting ke jurnal, pembatalan, guard cut-off & audit migrasi | [docs/api/SIKEU/SaldoAwalController.md](api/SIKEU/SaldoAwalController.md) |
| ReferralPencairanController | Invoice payout reward referral SPMB (tab SPMB Pengajuan Operasional): approval keuangan → direktur, cairkan (pengeluaran + jurnal otomatis), tolak | [docs/api/SIKEU/ReferralPencairanController.md](api/SIKEU/ReferralPencairanController.md) |
| PaymentGatewayConfigController | Pengaturan Provider Payment Gateway (Midtrans/Xendit) | [docs/api/SIKEU/PaymentGatewayConfigController.md](api/SIKEU/PaymentGatewayConfigController.md) |
| SettingTarifController | Konfigurasi Tarif Biaya per Angkatan, Prodi, & Semester | [docs/api/SIKEU/SettingTarifController.md](api/SIKEU/SettingTarifController.md) |
| PembayaranKasirController | Pembayaran Kasir/Loket Tunai & Non-Tunai, Koreksi Transaksi, & Tagihan Masal | [docs/api/SIKEU/PembayaranKasirController.md](api/SIKEU/PembayaranKasirController.md) |
| PembayaranMahasiswaPotonganController | Potongan wajib mahasiswa terintegrasi arsip nomor surat | [docs/api/SIKEU/PembayaranMahasiswaPotonganController.md](api/SIKEU/PembayaranMahasiswaPotonganController.md) |
| PembayaranMahasiswaTarifController | Tarif per angkatan & prodi, tagihan individu/massal (guard duplikat semester), & proteksi hapus per angkatan | [docs/api/SIKEU/PembayaranMahasiswaTarifController.md](api/SIKEU/PembayaranMahasiswaTarifController.md) |
| KasKecilController | Kas Kecil (Petty Cash): unit per fakultas, transaksi keluar, pengajuan/top-up & persetujuan dengan jurnal otomatis | [docs/api/SIKEU/KasKecilController.md](api/SIKEU/KasKecilController.md) |
| SikeuExtendedMasterController | Master tambahan (jalur kelas, tarif UKT, beasiswa, potongan) & daftar/detail tagihan mahasiswa (filter kelas) | [docs/api/SIKEU/SikeuExtendedMasterController.md](api/SIKEU/SikeuExtendedMasterController.md) |
| KoreksiAlokasiController | Koreksi alokasi pembayaran antar tagihan + tagihan kekurangan otomatis | [docs/api/SIKEU/KoreksiAlokasiController.md](api/SIKEU/KoreksiAlokasiController.md) |
| PencocokanPembayaranController | Antrean usulan pencocokan transaksi migrasi dan keputusan batch oleh Admin Keuangan | [docs/api/SIKEU/PencocokanPembayaranController.md](api/SIKEU/PencocokanPembayaranController.md) |
| PerubahanProdiController | Perpindahan prodi / jenis pendaftaran efektif TA+semester | [docs/api/SIKEU/PerubahanProdiController.md](api/SIKEU/PerubahanProdiController.md) |
| UmkController | Uang Muka Kerja (parity legacy transaksi_umk): CRUD + status aktif/selesai | [docs/api/SIKEU/UmkController.md](api/SIKEU/UmkController.md) |
| TutupKasController | Tutup kas per unit (parity legacy tutup_bukus divisi) + guard kasir/UMK | [docs/api/SIKEU/TutupKasController.md](api/SIKEU/TutupKasController.md) |
| LaporanBendaharaController | Laporan bendahara basis kas: saldo/harian/bulanan, periodik/perakun, rekap mhs + perprodikelas, export Excel | [docs/api/SIKEU/LaporanBendaharaController.md](api/SIKEU/LaporanBendaharaController.md) |
| SikeuCompatController | Shim legacy untuk gate SIAKAD/SPMB: ringkasan, tagihan aktif, eligibilitas ujian, biaya lain, belum-DU + email kwitansi | [docs/api/SIKEU/SikeuCompatController.md](api/SIKEU/SikeuCompatController.md) |
| H2hBankController | Integrasi Native Host-to-Host (H2H) Bank BTN Syariah (Inquiry, Payment, Reversal) & Koeksistensi Xendit | [docs/api/SIKEU/H2hBankController.md](api/SIKEU/H2hBankController.md) |
| BsnH2hController | Terbit billing H2H, sinkronisasi, status koneksi/mode, dan riwayat log request/response H2H MAJA/BTNS | [docs/api/SIKEU/BsnH2hController.md](api/SIKEU/BsnH2hController.md) |
| MidtransCallbackController | Integrasi Webhook Midtrans (QRIS, E-Wallet, VA) & Trial Simulasi Pembayaran Super Admin | [docs/api/SIKEU/MidtransCallbackController.md](api/SIKEU/MidtransCallbackController.md) |
| SikeuMigratorController | Sinkronisasi data legacy (DB / API stream), Background Queue, dan Manajemen Mapping Akun COA | [docs/api/SIKEU/SikeuMigratorController.md](api/SIKEU/SikeuMigratorController.md) |

**Panduan Integrasi & Operasional SIKEU:**
- 📘 [Panduan Integrasi API Eksternal SIKEU (Third-Party Developer Guide)](PANDUAN_INTEGRASI_EKSTERNAL_SIKEU.md)
- 📗 [Panduan Operasional SIKEU](PANDUAN_OPERASIONAL_SIKEU.md)
- 📙 [Alur Sistem Pembayaran Mahasiswa](ALUR_SISTEM_PEMBAYARAN_MAHASISWA.md)
- 📕 [Setup Payment Gateway](PAYMENT_GATEWAY_SETUP.md)

---

## 👥 Modul SIMPEG

| Controller | Deskripsi | Dokumen |
|---|---|---|
| SimpegDashboardController | Statistik real-time KPI kepegawaian & analitik 2 tab (presensi & demografi) | [docs/api/SIMPEG/SimpegDashboardController.md](api/SIMPEG/SimpegDashboardController.md) |
| UnitKerjaController | Manajemen struktur organisasi, SOTK kampus, dan unit kerja induk-anak | [docs/api/SIMPEG/UnitKerjaController.md](api/SIMPEG/UnitKerjaController.md) |
| JabatanController | Formasi jabatan struktural, fungsional, dan teknis pada unit kerja | [docs/api/SIMPEG/JabatanController.md](api/SIMPEG/JabatanController.md) |
| JabatanFungsionalController | Master jenjang jabatan fungsional akademik dosen (termasuk Tenaga Pengajar) dan angka kredit | [docs/api/SIMPEG/JabatanFungsionalController.md](api/SIMPEG/JabatanFungsionalController.md) |
| RiwayatController | Riwayat penugasan jabatan struktural/fungsional dan riwayat pendidikan pegawai | [docs/api/SIMPEG/RiwayatController.md](api/SIMPEG/RiwayatController.md) |
| PegawaiController | Manajemen master data pegawai, multi-role SSO, import massal, export Excel kustom kolom & filter aktif, serta reset biometrik | [docs/api/SIMPEG/PegawaiController.md](api/SIMPEG/PegawaiController.md) |
| PresensiController | Presensi biometrik mobile (Android Flutter), validasi wajah Python, bundle siklus 26 - 25 & matriks harian | [docs/api/SIMPEG/PresensiController.md](api/SIMPEG/PresensiController.md) |
| PresensiPengajaranController | Monitoring bulanan pertemuan/presensi dosen berbasis penugasan SIAKAD, cut-off, dan izin khusus | [docs/api/SIMPEG/PresensiPengajaranController.md](api/SIMPEG/PresensiPengajaranController.md) |
| AttendanceController | Endpoint mobile presensi: status harian, scan masuk/pulang, toleransi cutoff, izin & rekap | [docs/api/API/AttendanceController.md](api/API/AttendanceController.md) |
| PresensiMasterSettingController | Master pengaturan presensi: parameter sistem, lokasi kantor lintas kampus, multi-tipe shift, & kalender libur | [docs/api/SIMPEG/PresensiMasterSettingController.md](api/SIMPEG/PresensiMasterSettingController.md) |
| AttendanceDataApi | Spesifikasi API integrasi data absensi & rekapitulasi kehadiran | [docs/api/SIMPEG/ATTENDANCE_DATA_API.md](api/SIMPEG/ATTENDANCE_DATA_API.md) |
| AttendanceApi | Spesifikasi teknis integrasi & sinkronisasi SIMPEG | [docs/api/SIMPEG/ATTENDANCE_API.md](api/SIMPEG/ATTENDANCE_API.md) |
| KompetensiController | Kompetensi dosen: Sertifikasi dosen, riwayat tes kemampuan, & pelatihan/diklat | [docs/api/SIMPEG/KompetensiController.md](api/SIMPEG/KompetensiController.md) |
| SuratTugasController | Surat tugas dinas luar, armada/driver, tim rombongan, persetujuan, auto-presensi, & LPJ | [docs/api/SIMPEG/SuratTugasController.md](api/SIMPEG/SuratTugasController.md) |
| PelaporanSuratTugasController | Pelaporan kegiatan surat tugas selesai, anggota tim (dosen/tendik), upload LPJ, & verifikasi Admin SIMPEG | [docs/api/SIMPEG/PelaporanSuratTugasController.md](api/SIMPEG/PelaporanSuratTugasController.md) |
| IzinJamKerjaController | Izin parsial jam kerja (keluar kantor, datang terlambat, pulang awal) & integrasi presensi | [docs/api/SIMPEG/IzinJamKerjaController.md](api/SIMPEG/IzinJamKerjaController.md) |
| SkPegawaiController | Arsip & pelaporan SK mandiri dosen/tendik serta verifikasi dokumen SDM | [docs/api/SIMPEG/SkPegawaiController.md](api/SIMPEG/SkPegawaiController.md) |
| TandaTanganController | Master tanda tangan digital pegawai & pejabat approver (Private Storage & Signed URL) | [docs/api/SIMPEG/TandaTanganController.md](api/SIMPEG/TandaTanganController.md) |
| SuratPeringatanController | Surat Peringatan (SP) keterlambatan presensi pegawai terbit otomatis dari payroll | [docs/api/SIMPEG/SuratPeringatanController.md](api/SIMPEG/SuratPeringatanController.md) |
| PenilaianKinerjaController | Sasaran Kinerja Pegawai (SKP) butir-per-butir & evaluasi capaian BKD | [docs/api/SIMPEG/PenilaianKinerjaController.md](api/SIMPEG/PenilaianKinerjaController.md) |
| TridharmaDossierController | Agregasi portofolio Tridharma terpadu (SIAKAD, SIPPM, SIMPEG) | [docs/api/SIMPEG/TridharmaDossierController.md](api/SIMPEG/TridharmaDossierController.md) |
| PayrollController | Penggajian fleksibel, master komponen insentif, honor SKS, PPh 21, & posting kas SIKEU | [docs/api/SIMPEG/PayrollController.md](api/SIMPEG/PayrollController.md) |
| PegawaiKomponenGajiController | Matriks gaji pegawai, kustomisasi komponen, toggle kolom, & ploting absensi penggajian | [docs/api/SIMPEG/PegawaiKomponenGajiController.md](api/SIMPEG/PegawaiKomponenGajiController.md) |
| UsulanJafungController | Usulan kenaikan jabatan fungsional dosen, angka kredit & verifikasi SK | [docs/api/SIMPEG/UsulanJafungController.md](api/SIMPEG/UsulanJafungController.md) |
| CutiController | Pengajuan cuti pegawai terintegrasi, scoping RBAC admin/approver (`simpeg.cuti.manage`/`approve`), validasi durasi, approval, notifikasi & lampiran (Signed URL) | [docs/api/SIMPEG/CutiController.md](api/SIMPEG/CutiController.md) |
| DokumenController | E-File arsip dokumen kepegawaian, secure view (Signed URL) & dynamic watermark | [docs/api/SIMPEG/DokumenController.md](api/SIMPEG/DokumenController.md) |
| MasterJenisSertifikasiController | Master referensi jenis sertifikasi profesi & keahlian dosen/tendik | [docs/api/SIMPEG/MasterJenisSertifikasiController.md](api/SIMPEG/MasterJenisSertifikasiController.md) |
| MasterJenisTesController | Master referensi jenis tes kompetensi resmi (TOEFL, TPA, dsb.) | [docs/api/SIMPEG/MasterJenisTesController.md](api/SIMPEG/MasterJenisTesController.md) |
| MasterJenisPelatihanController | Master klasifikasi pelatihan, diklat, dan bimbingan teknis pegawai | [docs/api/SIMPEG/MasterJenisPelatihanController.md](api/SIMPEG/MasterJenisPelatihanController.md) |
| MasterPeranPelatihanController | Master peran kepesertaan kegiatan (Peserta, Pemateri, Moderator, Panitia) | [docs/api/SIMPEG/MasterPeranPelatihanController.md](api/SIMPEG/MasterPeranPelatihanController.md) |
| MasterTingkatKegiatanController | Master tingkat jangkauan kegiatan (Lokal, Wilayah, Nasional, Internasional) | [docs/api/SIMPEG/MasterTingkatKegiatanController.md](api/SIMPEG/MasterTingkatKegiatanController.md) |
| MasterJenisIzinJamKerjaController | Master jenis dispensasi izin jam kerja, durasi toleransi & aturan potong | [docs/api/SIMPEG/MasterJenisIzinJamKerjaController.md](api/SIMPEG/MasterJenisIzinJamKerjaController.md) |
| MasterKategoriSkController | Master kategori nomor dan jenis Surat Keputusan (SK) pegawai | [docs/api/SIMPEG/MasterKategoriSkController.md](api/SIMPEG/MasterKategoriSkController.md) |
| MasterGolonganPangkatController | Master referensi jenjang golongan & pangkat kepegawaian (I/a s.d. IV/e) | [docs/api/SIMPEG/MasterGolonganPangkatController.md](api/SIMPEG/MasterGolonganPangkatController.md) |
| MasterJenisTransportasiController | Master moda dan jenis transportasi penugasan dinas luar (armada kampus vs umum/pribadi) | [docs/api/SIMPEG/MasterJenisTransportasiController.md](api/SIMPEG/MasterJenisTransportasiController.md) |
| SimpegNomorSuratController | Portal mandiri penomoran surat SIMPEG: riwayat nomor surat, permohonan, & unggah scan | [docs/api/SIMPEG/SimpegNomorSuratController.md](api/SIMPEG/SimpegNomorSuratController.md) |
| AnalitikPegawaiController | Analitik kepegawaian, sebaran TMT Jabatan Akademik Dosen (JAD), & export rekapitulasi Excel | [docs/api/SIMPEG/AnalitikPegawaiController.md](api/SIMPEG/AnalitikPegawaiController.md) |
| KebijakanPedomanController | Kebijakan, pedoman, standar operasional prosedur (SOP), dan regulasi kepegawaian terintegrasi dua arah dengan modul Arsip | [docs/api/SIMPEG/KebijakanPedomanController.md](api/SIMPEG/KebijakanPedomanController.md) |
| CampusAnnouncementController | Broadcast pengumuman kampus & agenda kedinasan, distribusi notifikasi ke pegawai, dan info seragam kerja harian | [docs/api/SIMPEG/CampusAnnouncementController.md](api/SIMPEG/CampusAnnouncementController.md) |


## 🏢 Modul SINAPRA (Sarana, Prasarana, & Aset)

| Controller | Deskripsi | Dokumen |
|---|---|---|
| GedungRuanganController | Manajemen master Gedung, Ruangan (relasi tipe ruangan), penugasan laboran lab, & ketersediaan jam | [docs/api/SINAPRA/GedungRuanganController.md](api/SINAPRA/GedungRuanganController.md) |
| AsetController | Inventaris barang/aset, kategori, scoping laboran lab, & kalkulasi penyusutan nilai buku | [docs/api/SINAPRA/AsetController.md](api/SINAPRA/AsetController.md) |
| PeminjamanController | Alur persetujuan berjenjang peminjaman ruangan & aset (Laboran Lab & Admin SINAPRA) | [docs/api/SINAPRA/PeminjamanController.md](api/SINAPRA/PeminjamanController.md) |
| MaintenanceController | Tiket pelaporan, scoping kerusakan aset lab binaan, & pelacakan perbaikan sarpras | [docs/api/SINAPRA/MaintenanceController.md](api/SINAPRA/MaintenanceController.md) |
| PengadaanController | Usulan pengadaan barang baru, rincian item kebutuhan, & persetujuan status | [docs/api/SINAPRA/PengadaanController.md](api/SINAPRA/PengadaanController.md) |
| LaboratoriumController | Manajemen operasional lab: stok BHP, surat bebas tanggungan lab, & kalibrasi alat | [docs/api/SINAPRA/LaboratoriumController.md](api/SINAPRA/LaboratoriumController.md) |
| AuditMutasiDisposalController | Audit stock opname fisik, mutasi aset antar-ruang, & BAP pemutihan/penghapusan aset | [docs/api/SINAPRA/AuditMutasiDisposalController.md](api/SINAPRA/AuditMutasiDisposalController.md) |
| KalenderRuanganController | Kalender visual & timeline ketersediaan ruangan terpadu (SINAPRA + SIAKAD) | [docs/api/SINAPRA/KalenderRuanganController.md](api/SINAPRA/KalenderRuanganController.md) |
| MasterTipeRuanganController | Master data tipe ruangan kampus (kelas, laboratorium, dll.) | [docs/api/SINAPRA/MasterTipeRuanganController.md](api/SINAPRA/MasterTipeRuanganController.md) |
| MasterSatuanController | Master data satuan barang dan aset (unit, pcs, rim, dll.) | [docs/api/SINAPRA/MasterSatuanController.md](api/SINAPRA/MasterSatuanController.md) |
| MasterVendorController | Master data vendor dan rekanan pengadaan/kalibrasi alat kampus | [docs/api/SINAPRA/MasterVendorController.md](api/SINAPRA/MasterVendorController.md) |
| MasterAsalPengadaanController | Master data asal/sumber pengadaan barang dan aset inventaris | [docs/api/SINAPRA/MasterAsalPengadaanController.md](api/SINAPRA/MasterAsalPengadaanController.md) |
| MasterKategoriBhpController | Master data kategori bahan habis pakai (BHP) laboratorium | [docs/api/SINAPRA/MasterKategoriBhpController.md](api/SINAPRA/MasterKategoriBhpController.md) |
| LaboranProdiController | Penugasan laboran per Program Studi untuk isolasi akses ruangan dan aset | [docs/api/SINAPRA/LaboranProdiController.md](api/SINAPRA/LaboranProdiController.md) |
| ProdiRoleController | Pengaturan role pejabat & PIC operasional prodi (Kaprodi, Sekprodi, Laboran, dll.) | [docs/api/SINAPRA/ProdiRoleController.md](api/SINAPRA/ProdiRoleController.md) |
| SinapraImportController | Import data Excel/CSV dan unduh template per entitas master data, gedung, ruangan, & aset | [docs/api/SINAPRA/SinapraImportController.md](api/SINAPRA/SinapraImportController.md) |

---

## 📁 Modul ARSIP (Tata Persuratan & Penomoran Surat)

| Controller | Deskripsi | Dokumen |
|---|---|---|
| ArsipDashboardController | Statistik agregat persuratan, antrean permohonan, dan status kop surat | [docs/api/ARSIP/ArsipDashboardController.md](api/ARSIP/ArsipDashboardController.md) |
| KlasifikasiSuratController | Master referensi kode klasifikasi dan unit persuratan | [docs/api/ARSIP/KlasifikasiSuratController.md](api/ARSIP/KlasifikasiSuratController.md) |
| NomorSuratController | Penerbitan nomor surat resmi (satuan & bulk), validasi/cek SK lintas modul, & unggah berkas fisik | [docs/api/ARSIP/NomorSuratController.md](api/ARSIP/NomorSuratController.md) |
| KopSuratController | Pengelolaan master berkas kop surat 2 versi (Lama < 2021 vs Baru >= 2021) | [docs/api/ARSIP/KopSuratController.md](api/ARSIP/KopSuratController.md) |
| RequestNomorSuratController | Alur permohonan nomor surat keluar lintas modul & verifikasi admin arsip | [docs/api/ARSIP/RequestNomorSuratController.md](api/ARSIP/RequestNomorSuratController.md) |
| SuratMasukController | Pencatatan surat eksternal masuk ke kampus & disposisi penugasan ke pegawai | [docs/api/ARSIP/SuratMasukController.md](api/ARSIP/SuratMasukController.md) |

---

## 🔬 Modul SIPPM

| Controller | Deskripsi | Dokumen |
|---|---|---|
| MasterSippmController | Master Skema Penelitian, Periode Hibah, & Analitik Dashboard SIPPM (`/dashboard-analytics`) | [docs/api/Sippm/MasterSippmController.md](api/Sippm/MasterSippmController.md) |
| RubrikIndikatorController | Master Rubrik & Indikator Penilaian Proposal (Kaprodi & Admin LPPM) | [docs/api/Sippm/RubrikIndikatorController.md](api/Sippm/RubrikIndikatorController.md) |
| MasterReferensiSippmController | Master Tipe/Jenis Mitra, Kategori/Jenis Luaran, Sumber Dana, & Template Dokumen | [docs/api/Sippm/MasterReferensiSippmController.md](api/Sippm/MasterReferensiSippmController.md) |
| SippmAdminProdiController | Pemetaan akun Admin SIPPM per Program Studi (CRUD & eligible-users + sinkronisasi SSO) untuk scoping Evaluasi Reviewer | [docs/api/Sippm/SippmAdminProdiController.md](api/Sippm/SippmAdminProdiController.md) |
| SippmReviewerController | Manajemen akun pemegang role SSO `reviewer_sippm` pada Master Data SIPPM (sinkron tanpa menghapus role lain) | [docs/api/Sippm/SippmReviewerController.md](api/Sippm/SippmReviewerController.md) |
| SippmReviewerEksternalController | Manajemen akun Reviewer Eksternal Tahap 3 (`reviewer_eksternal_sippm`, non-SIMPEG, kelompok `sains`/`soshum`) | [docs/api/Sippm/SippmReviewerEksternalController.md](api/Sippm/SippmReviewerEksternalController.md) |
| SippmPeriodeAkademikController | Master Periode Akademik Khusus IKU 5 (rentang tanggal anti-overlap untuk filter luaran & hibah) | [docs/api/Sippm/SippmPeriodeAkademikController.md](api/Sippm/SippmPeriodeAkademikController.md) |
| ProposalKegiatanController | Pengajuan proposal riset & PkM, scoping dosen/admin, integrasi SIAKAD & SIMPEG, dan logbook | [docs/api/Sippm/ProposalKegiatanController.md](api/Sippm/ProposalKegiatanController.md) |
| ReviewerKegiatanController | Penugasan reviewer, antrean evaluasi ter-scope Prodi, dan penilaian desk evaluation | [docs/api/Sippm/ReviewerKegiatanController.md](api/Sippm/ReviewerKegiatanController.md) |
| KontrakMonevController | Kontrak SPK penelitian, pencairan bundle per periode ke SIKEU, dan dokumen scan | [docs/api/Sippm/KontrakMonevController.md](api/Sippm/KontrakMonevController.md) |
| MonevHibahController | Monitoring & Evaluasi Hibah Internal (auto-sync Termin 1 cair, PDF F-INDO-PPM-14, & siap cair Termin 2) | [docs/api/Sippm/MonevHibahController.md](api/Sippm/MonevHibahController.md) |
| LaporanAkhirController | Daftar & detail lengkap kegiatan pasca Termin 2 cair (proposal, kontrak, monev, luaran, & laporan akhir) | [docs/api/Sippm/LaporanAkhirController.md](api/Sippm/LaporanAkhirController.md) |
| LuaranSippmController | Registry luaran publikasi Scopus/Sinta/SISTER dan sertifikat HKI/Paten (termasuk sync SISTER per dosen & massal) | [docs/api/Sippm/LuaranSippmController.md](api/Sippm/LuaranSippmController.md) |
| HibahPublikasiController | Hibah Publikasi Syarat LK/GB (1x seumur hidup, Lektor) & Kewajiban LK (3 tahun sekali, Lektor Kepala+), verifikasi UPPM & sinkronisasi 1-per-1 ke SIKEU Tab Hibah Internal | [docs/api/Sippm/HibahPublikasiController.md](api/Sippm/HibahPublikasiController.md) |
| PublicSdgPublikasiController | Endpoint publik read-only (API Key) metadata publikasi per SDG untuk website Indonusa, tanpa dokumen | [docs/api/Sippm/PublicSdgPublikasiController.md](api/Sippm/PublicSdgPublikasiController.md) |
| PengumumanSippmController | Pengumuman Hibah Internal, daftar proposal lolos otomatis (`lolos-proposals`), publish & PDF Pengumuman Proposal Lolos | [docs/api/Sippm/PengumumanSippmController.md](api/Sippm/PengumumanSippmController.md) |
| StandarIku5ProdiController | CRUD Nilai Target IKU 5 per Program Studi | [docs/api/Sippm/StandarIku5ProdiController.md](api/Sippm/StandarIku5ProdiController.md) |

---

## 📋 Referensi Cepat — Semua Endpoint IAM

### Authentication (Passport — OAuth2 Browser Flow)

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| GET | `/oauth/authorize` | Sesi Web | Mulai Authorization Code Flow |
| POST | `/oauth/token` | Client Credentials | Tukar code → access token |
| POST | `/oauth/token/refresh` | Client Credentials | Perbarui expired token |
| GET | `/sso/login` | ❌ Publik | Halaman login SSO (HTML) |
| POST | `/sso/login` | ❌ Publik | Proses login SSO (redirect) |
| GET | `/api/auth/user` | ✅ Bearer Passport | Data user dari resource server |

### Authentication (API — untuk Mobile/Non-Browser)

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| POST | `/api/auth/register` | ❌ Publik | Daftar akun baru |
| POST | `/api/auth/verify-email` | ❌ Publik | Verifikasi token dari email |
| POST | `/api/auth/login` | ❌ Publik | Login → dapat token |
| POST | `/api/auth/mfa/login-verify` | ❌ Publik | Verifikasi TOTP (login tahap 2) |
| GET | `/api/auth/me` | ✅ Bearer | Profil user aktif |
| POST | `/api/auth/logout` | ✅ Bearer | Logout perangkat ini |
| POST | `/api/auth/logout-all` | ✅ Bearer | Logout semua perangkat |
| POST | `/api/auth/change-password` | ✅ Bearer | Ganti password |
| POST | `/api/auth/forgot-password` | ❌ Publik | Kirim link reset |
| POST | `/api/auth/reset-password` | ❌ Publik | Reset password |
| POST | `/api/auth/mfa/setup` | ✅ Bearer | Generate Secret 2FA |
| POST | `/api/auth/mfa/verify` | ✅ Bearer | Aktifkan 2FA pertama kali |
| POST | `/api/auth/mfa/disable` | ✅ Bearer | Matikan 2FA (butuh password) |

### SSO Token Kustom (Kompatibilitas Mundur — API/Mobile)

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| POST | `/api/sso/token` | ✅ Bearer | Generate SSO token |
| POST | `/api/sso/verify` | ❌ Publik | Verifikasi token (server-to-server) |
| POST | `/api/sso/refresh` | ❌ Publik | Perbarui token |
| POST | `/api/sso/revoke` | ✅ Bearer | Cabut token |

### User Management

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| GET | `/api/users` | ✅ Admin | Daftar semua user + filter + pagination |
| POST | `/api/users` | ✅ Admin | Buat user baru |
| GET | `/api/users/{id}` | ✅ Admin | Detail satu user |
| PUT | `/api/users/{id}` | ✅ Admin | Update user |
| DELETE | `/api/users/{id}` | ✅ Admin | Hapus user (soft delete) |

### Role & Permission Management (RBAC)

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| GET | `/api/roles` | ✅ `roles.read` | Daftar semua role |
| POST | `/api/roles` | ✅ `roles.create`| Buat role baru & assign permission |
| GET | `/api/roles/{id}` | ✅ `roles.read` | Detail role |
| PUT | `/api/roles/{id}` | ✅ `roles.update`| Update role |
| DELETE | `/api/roles/{id}` | ✅ `roles.delete`| Hapus role |
| GET | `/api/permissions`| ✅ `roles.read` | Daftar semua permission |

---

## 🔄 Alur SSO Lengkap (Browser)

```
[User buka siakad.kampus.ac.id]
          │
          ▼ (belum login)
[SIAKAD redirect ke IAM]
GET /oauth/authorize?client_id=...&redirect_uri=...&state=...
          │
          ▼
[IAM tampilkan /sso/login]
          │
          ▼ (user input email + password)
POST /sso/login
          │
          ▼ (login berhasil, sesi web dibuat)
[Passport generate authorization code]
Redirect → siakad.kampus.ac.id/auth/callback?code=...&state=...
          │
          ▼ (SIAKAD verifikasi state, tukar code)
POST /oauth/token { grant_type: "authorization_code", code, client_secret }
          │
          ▼
{ access_token, refresh_token, expires_in }
          │
          ▼ (SIAKAD ambil data user)
GET /api/auth/user
Authorization: Bearer {access_token}
          │
          ▼
{ data: { id, username, email, user_type, ... } }
          │
          ▼
✅ User masuk SIAKAD tanpa login ulang
```

---

## 🏗️ Konvensi Umum

### Headers Wajib
```
Accept: application/json
Content-Type: application/json          (POST/PUT)
Authorization: Bearer {access_token}    (endpoint terproteksi)
```

### Format Response API (JSON)

**Sukses:**
```json
{
    "status": "success",
    "message": "Pesan deskriptif",
    "data": { ... }
}
```

**Error:**
```json
{
    "status": "error",
    "message": "Pesan error",
    "errors": { "field": ["detail"] }
}
```

### HTTP Status Code

| Kode | Kondisi |
|---|---|
| `200` | Request berhasil |
| `201` | Resource berhasil dibuat |
| `401` | Token tidak valid / expired |
| `403` | Tidak memiliki izin |
| `404` | Resource tidak ditemukan |
| `422` | Validasi data gagal |
| `429` | Rate limit terlampaui |
| `500` | Error server internal |

### Rate Limiting

| Endpoint | Limit |
|---|---|
| `POST /api/auth/login` | 5x / menit per IP |
| `POST /sso/login` | 5x / menit per IP |
| `POST /api/auth/forgot-password` | 3x / 5 menit per IP |
| `POST /api/sso/verify` | 60x / menit per IP |
| API umum | 60x / menit per user/IP |

### Token Expiry

| Token | Durasi |
|---|---|
| Passport access token | 1 hari |
| Passport refresh token | 30 hari |
| SSO token kustom (access) | 15 menit |
| SSO token kustom (refresh) | 30 hari |
| Password reset token | 60 menit |

### Kanal pembayaran komponen SPMB

| Controller | Deskripsi | Dokumen |
|---|---|---|
| SpmbPaymentController | Opsi kanal komponen, tagihan pribadi, riwayat transaksi, checkout Midtrans/Xendit/H2H | [API Pembayaran SPMB](api/SPMB/SpmbPaymentController.md) |
| SpmbOnlinePaymentController | Callback invoice Xendit dan pelunasan order checkout | [API Callback Checkout](api/SIKEU/SpmbOnlinePaymentController.md) |
### SIAKAD — Master Kurikulum

| Controller | Deskripsi | Dokumen |
|---|---|---|
| ProgramKhususController | Daftar master program khusus SIAKAD | [API Program Khusus](api/SIAKAD/ProgramKhususController.md) |
