<!-- Pindah dari docs/api/SIAKAD/LmsController.md — base URL baru /api/v1/lms, otorisasi tetap Gate siakad.kelas.* -->
# LmsController

> **Modul**: LMS (standalone, pisah dari SIAKAD)  
> **Base URL**: `/api/v1/lms`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-09-25
> **Diperbarui**: 2026-11-25 (mutasi perkuliahan Super Admin-only via Gate `lms.manage-perkuliahan`, kecuali jurnal/presensi untuk Dosen Pengampu kelasnya; auto-fill dari plotting kelas)

## Kebijakan Otorisasi Terbaru

- **Super Admin**: dapat melakukan seluruh mutasi perkuliahan (pertemuan, materi, tugas, quiz, penilaian, pengaturan kelas/modul) pada kelas mana pun, meski bukan dosen pengampu. Super Admin juga boleh mengisi jurnal dan membuka sesi presensi kelas mana pun.
- **Dosen pengampu**: selain membaca dan berpartisipasi, boleh **mengisi jurnal dan mengelola presensi pada kelas yang diampunya saja** (`PUT .../jurnal`, `POST .../token`, `.../buka-sesi`, `.../token/rotate`, `.../tutup-presensi`, `.../bulk-absensi`, `PATCH .../izin/{id}/proses`). Hak ini ditegakkan di layer service oleh `assertDosenPengampuKelas()`, bukan oleh Gate `lms.manage-perkuliahan`.
- **Pengelola non-pengampu / dosen non-pengampu / mahasiswa**: tetap dapat **membaca** kelas, mengikuti/berpartisipasi (KRS, kumpul tugas, presensi mahasiswa), serta mengekspor laporan sesuai permission. Tetap **read-only** untuk jurnal/presensi kelas orang lain dan **tidak dapat** menambah/mengubah/menghapus data perkuliahan; endpoint mutasi ditolak `403`.
- Gate `lms.manage-perkuliahan` diterapkan pada group mutasi umum di `routes/lms.php`, `PUT /pengumpulan/{id}/nilai`, `PUT /attempt-jawaban/{id}/nilai`, `PUT /pengaturan/modul`, dan `POST /api/v1/siakad/perkuliahan/kelas/{kelasId}/pertemuan`. Endpoint jurnal/presensi sengaja berada di luar gate tersebut, pada group `can:siakad.kelas.manage`, lalu dibatasi berdasarkan relasi `dosen_pengampu` di service.
- `viewer_context` pada overview/pertemuan mengembalikan `can_teach = false` dan `can_configure_kelas = false` untuk dosen/pengelola. Frontend memakai `viewer_mode`/`is_pengampu` untuk tampilan peran, bukan `can_teach`.

### Auto-fill form jurnal/presensi dari plotting kelas

`GET /api/v1/lms/pertemuan/{id}` dan `GET /api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal` mengembalikan objek `plotting` berisi `hari`, `jam_mulai`, `jam_selesai`, `ruangan_id`, `ruangan_nama`, `ruangan_kode`, `tanggal_default`, dan `jenis_kegiatan_default` dari `siakad_kelas` (plotting). Frontend memakainya sebagai **nilai awal** form: tanggal mengikuti hari kuliah terdekat (termasuk hari ini), jam mulai/selesai dan ruangan mengikuti plotting, jenis kegiatan default `teori`. Isian yang sudah tersimpan selalu lebih prioritas dan tetap dapat diubah oleh dosen pengampu/Super Admin sebelum disimpan.

Controller untuk menangani seluruh aktivitas Learning Management System (LMS) dan Absensi Terintegrasi Perkuliahan. Meliputi manajemen materi perkuliahan multi-file, penugasan mahasiswa dengan auto-sync ke sistem penilaian OBE (`siakad_nilai_komponen_mhs`), absensi token 6-digit dengan masa aktif dinamis, rekapitulasi kehadiran kelas, pengajuan dan persetujuan izin/sakit mahasiswa, serta pengaturan media penyimpanan (Cloudflare R2 atau storage lokal).

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` / `multipart/form-data` | ✅ untuk POST/PUT/PATCH |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/lms/kelas/my` | Daftar kelas yang diampu (Dosen) atau diikuti (Mahasiswa) | ✅ |
| GET | `/api/v1/lms/tugas/my` | Seluruh daftar tugas mahasiswa di semester aktif | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/overview` | Ringkasan 16 pertemuan kelas, silabus, & progres perkuliahan | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/rekap-absensi` | Rekap kehadiran (dosen: sekelas; mahasiswa: miliknya saja) | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal` | Baca jurnal + `plotting` (mahasiswa ringkasan tanpa bukti; pengelola read-only) | ✅ `siakad.kelas.read` |
| PUT | `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal` | Simpan jurnal + bukti privat (Dosen Pengampu kelasnya atau Super Admin) | ✅ `siakad.kelas.manage` + resource check |
| DELETE | `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal` | Kosongkan isian jurnal & hapus berkas bukti privat tanpa menghapus jadwal pertemuan/presensi | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/kelas/{kelasId}/import-materi` | Salin materi dari kelas sumber (pasangan `pertemuan_ke` sama) | ✅ kelola |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/copy-materi` | Salin materi dari pertemuan sumber (kelas sama atau kelas lain yang diampu) | ✅ kelola |
| GET | `/api/v1/lms/kelas/{kelasId}/rekap-matrix` | Matriks kehadiran + peta status per pertemuan | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/ketercapaian` | Ketercapaian MK per komponen OBE (mahasiswa: miliknya saja) | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/setting` | Baca konfigurasi LMS kelas (read-only; default bila belum dikonfigurasi) | ✅ |
| PUT | `/api/v1/lms/kelas/{kelasId}/setting` | Perbarui konfigurasi LMS kelas (storage, bobot, izin token) | ✅ kelola |
| GET | `/api/v1/lms/pertemuan` | Daftar pertemuan agregat seluruh kelas yang diakses (halaman `/lms/pertemuan`) | ✅ |
| PUT | `/api/v1/lms/pertemuan/{pertemuanId}` | Perbarui data pertemuan | ✅ kelola |
| DELETE | `/api/v1/lms/pertemuan/{pertemuanId}` | Hapus pertemuan (diblokir bila sudah ada data turunan) | ✅ kelola |
| GET | `/api/v1/lms/pengaturan` | Rekap pengaturan LMS seluruh kelas yang diakses (halaman `/lms/pengaturan`) | ✅ |
| GET | `/api/v1/lms/dashboard/overview` | Ringkasan dashboard LMS split role + tren 7 hari (cache 5 menit) | ✅ |
| GET | `/api/v1/lms/pengaturan/modul` | Baca pengaturan global modul (`lms_*` + definisi field) | ✅ `lms.pengaturan.read` |
| PUT | `/api/v1/lms/pengaturan/modul` | Simpan pengaturan global modul (audit log LMS) | ✅ `lms.pengaturan.manage` |
| GET | `/api/v1/lms/public/settings` | Pengaturan publik non-sensitif untuk UI (tanpa autentikasi, cache 24 jam) | ❌ |
| GET | `/api/v1/lms/pertemuan/{id}` | Detail pertemuan, materi, tugas, kehadiran, dan pengajuan izin | ✅ |
| GET | `/api/v1/lms/pertemuan/{id}/absensi` | Refresh roster dan status presensi pertemuan tanpa memuat ulang konten lain | ✅ `siakad.kelas.read` |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/materi` | Tambah materi pembelajaran baru (teks/link/file) | ✅ |
| PUT | `/api/v1/lms/materi/{materiId}` | Perbarui data materi pembelajaran | ✅ |
| DELETE | `/api/v1/lms/materi/{materiId}` | Hapus materi pembelajaran beserta seluruh lampirannya | ✅ |
| POST | `/api/v1/lms/materi/{materiId}/file` | Unggah lampiran berkas materi tambahan | ✅ |
| DELETE | `/api/v1/lms/materi-file/{fileId}` | Hapus berkas lampiran materi | ✅ |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/tugas` | Buat penugasan baru pada pertemuan tertentu | ✅ |
| PUT | `/api/v1/lms/tugas/{tugasId}` | Perbarui penugasan perkuliahan | ✅ |
| DELETE | `/api/v1/lms/tugas/{tugasId}` | Hapus penugasan perkuliahan | ✅ |
| POST | `/api/v1/lms/tugas/{tugasId}/kumpul` | Mahasiswa mengunggah berkas pengumpulan tugas | ✅ |
| PUT | `/api/v1/lms/tugas/{tugasId}/kumpulan` | Mahasiswa memperbarui pengumpulan tugasnya (berkas &/atau catatan) | ✅ |
| DELETE | `/api/v1/lms/tugas/{tugasId}/kumpulan` | Mahasiswa menarik kembali / menghapus pengumpulan tugasnya | ✅ |
| PUT | `/api/v1/lms/pengumpulan/{pengumpulanId}/nilai` | Dosen memberikan nilai tugas dan auto-sync ke nilai OBE | ✅ |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/buka-sesi` | Dosen Pengampu/Super Admin mengisi jurnal sekaligus membuka sesi presensi (rotasi QR/token 30 detik) | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/token` | Generate 6-digit token absensi realtime (Dosen Pengampu kelasnya atau Super Admin) | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/token/rotate` | Putar ulang token umur pendek tiap 30 detik (anti titip-hadir) | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/tutup-presensi` | Tutup sesi presensi (input token ditolak setelah ini) | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/input-token` | Mahasiswa input token absensi untuk mencatat kehadiran | ✅ |
| POST | `/api/v1/lms/presensi/scan` | Mahasiswa scan QR presensi (`RAG-PRESENSI:{pertemuan_id}:{token}`) via web/mobile scanner | ✅ |
| POST | `/api/v1/lms/presensi/check-in` | Alias self check-in mahasiswa untuk aplikasi mobile (kontrak identik dengan `/presensi/scan`) | ✅ `lms.presensi.create` |
| GET | `/api/v1/lms/presensi/sesi-aktif` | Daftar sesi presensi yang sedang dibuka pada kelas KRS mahasiswa aktif | ✅ |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/bulk-absensi` | Dosen Pengampu/Super Admin menyimpan presensi mahasiswa secara massal/manual | ✅ `siakad.kelas.manage` + resource check |
| POST | `/api/v1/lms/pertemuan/{pertemuanId}/izin` | Mahasiswa mengajukan permohonan izin/sakit dengan bukti surat | ✅ |
| PATCH | `/api/v1/lms/izin/{izinId}/proses` | Dosen menyetujui (disetujui) atau menolak (ditolak) surat izin | ✅ |
| GET | `/api/v1/lms/download/{type}/{id}` | Dapatkan tautan unduh aman (signed URL / streaming berkas) | ✅ |
| GET | `/api/v1/lms/kelas/{kelasId}/export/presensi` | Export rekap absensi kelas (CSV/XLSX) | ✅ kelola |
| GET | `/api/v1/lms/kelas/{kelasId}/export/absensi-izin` | Export rekap pengajuan izin absensi kelas (CSV/XLSX) | ✅ kelola |
| GET | `/api/v1/lms/kelas/{kelasId}/export/nilai` | Export rekap nilai (tugas + quiz) kelas (CSV/XLSX) | ✅ nilai |
| GET | `/api/v1/lms/tugas/{tugasId}/export/pengumpulan` | Export status & nilai pengumpulan tugas (CSV/XLSX) | ✅ nilai |
| GET | `/api/v1/lms/kelas/{kelasId}/cetak/kehadiran` | Cetak PDF rekap kehadiran satu kelas (inline) | ✅ `siakad.kelas.manage` |
| GET | `/api/v1/lms/kelas/{kelasId}/cetak/jurnal` | Cetak PDF Berita Acara Perkuliahan / Jurnal Perkuliahan (P1–P16) | ✅ `siakad.kelas.manage` |
| GET | `/api/v1/lms/kelas/{kelasId}/cetak/matriks-kehadiran` | Cetak PDF Matriks Kehadiran P1–P16 landscape | ✅ `siakad.kelas.manage` |
| GET | `/api/v1/lms/cetak/rekap-prodi` | Cetak PDF rekap kehadiran per program studi (inline) | ✅ `siakad.kelas.manage` |
| GET | `/api/v1/lms/cetak/rekap-lintas-mk` | Cetak PDF Rekap Lintas Mata Kuliah per Prodi/Angkatan landscape | ✅ `siakad.kelas.manage` |

> **Feature flag `lms_fitur_presensi`**: seluruh endpoint presensi (rekap absensi, token absensi,
> roster, input token, bulk absensi, tutup presensi) menolak permintaan dengan `403` bila flag dimatikan
> oleh admin. Data kehadiran disimpan di RAG dan tidak dikirim ke sistem legacy. Monitoring lokal
> tersedia di [LmsPresensiController.md](LmsPresensiController.md).

## GET `/api/v1/lms/pertemuan/{id}/absensi`

Mengambil snapshot daftar mahasiswa dalam KRS valid pada kelas pertemuan tersebut, status submit
beserta label status, dan jumlah mahasiswa yang sudah/belum mengisi presensi. Halaman dosen
memanggil endpoint ini berkala selama sesi QR aktif, tanpa memuat ulang materi, tugas, atau kuis.
Mahasiswa tidak dapat membaca roster kelas; akses kelas tetap mengikuti relasi dosen pengampu atau
hak pengelola pada kelas terkait.

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `id` | integer | ✅ | ID pertemuan LMS |

### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

Endpoint ini tidak menggunakan query parameters.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar presensi pertemuan berhasil diperbarui.",
    "data": {
        "pertemuan_id": 12,
        "absensi_list": [
            {
                "id": 55,
                "mahasiswa_id": 101,
                "nama_lengkap": "Fulan Santoso",
                "nim": "2024001",
                "status": "hadir",
                "status_label": "Hadir",
                "catatan": null,
                "is_submitted": true,
                "waktu_absen": "2026-11-10T08:05:00+00:00"
            },
            {
                "id": null,
                "mahasiswa_id": 102,
                "nama_lengkap": "Siti Aminah",
                "nim": "2024002",
                "status": null,
                "status_label": null,
                "catatan": null,
                "is_submitted": false,
                "waktu_absen": null
            }
        ],
        "total_peserta": 2,
        "total_sudah_absen": 1,
        "total_belum_absen": 1,
        "refreshed_at": "2026-11-10T08:10:00+00:00"
    }
}
```

### Response Error

**401 Unauthorized** — token tidak valid atau sesi telah berakhir.

```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — permission `siakad.kelas.read` tidak tersedia, pengguna bukan dosen pengampu/pengelola kelas, pengguna adalah mahasiswa yang mencoba membaca roster, atau fitur presensi dinonaktifkan. Contoh ketika fitur presensi dinonaktifkan:

```json
{
    "status": "error",
    "message": "Fitur presensi sedang dinonaktifkan oleh administrator."
}
```

**404 Not Found** — pertemuan tidak ditemukan.

```json
{
    "status": "error",
    "message": "Pertemuan tidak ditemukan."
}
```

| Field | Type | Deskripsi |
|---|---|---|
| `data.pertemuan_id` | integer | ID pertemuan |
| `data.absensi_list` | array | Roster peserta KRS valid, status presensi, catatan, waktu submit |
| `data.total_peserta` | integer | Jumlah peserta pada roster |
| `data.total_sudah_absen` | integer | Jumlah peserta dengan presensi terkirim |
| `data.total_belum_absen` | integer | Jumlah peserta yang belum mengirim presensi |
| `data.refreshed_at` | datetime | Waktu snapshot dibuat |

Status yang dapat dipilih dosen pada input manual berasal dari Master Referensi SIAKAD bertipe
`status_absensi` yang aktif. Super Admin/pengelola master dapat menambah atau menonaktifkan opsi
status di menu Master Referensi Akademik. Kode status tersimpan di kolom `status`; hanya status
berkode aktif, bertipe `status_absensi`, dan bermodul `siakad` yang diterima API. Perubahan status
manual dicatat pada audit log LMS.

## Query Parameters (berlaku untuk endpoint list)

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | aktif | Filter ID tahun akademik / semester perkuliahan |
| `program_studi_id` | integer | ❌ | — | Filter kelas milik/tergabung dengan program studi |
| `min_kapasitas` | integer | ❌ | — | Kapasitas minimum kelas |
| `search` | string | ❌ | — | Pencarian judul materi, nama kelas, atau nama mahasiswa |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan data (`created_at`, `nama_kelas`, `id`) |
| `sort_order` | string | ❌ | `desc` | Arah pengurutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah rekaman data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman yang diminta |

---

## A. Daftar Pertemuan (Agregat Module-Level)

### [GET] `/api/v1/lms/pertemuan`

Daftar pertemuan **agregat level modul** — menggabungkan seluruh kelas yang boleh diakses
user tanpa parameter `kelasId`. Endpoint ini dipertahankan untuk integrasi/halaman lama,
tetapi tidak lagi tampil sebagai menu sidebar: pertemuan diakses dari detail Kelas (`/lms`).
Padanan module-level dari daftar pertemuan pada halaman detail kelas.

#### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `page` | integer | ❌ | `1` | Nomor halaman |
| `per_page` | integer | ❌ | `15` | Jumlah rekaman per halaman (maks. 100) |
| `search` | string | ❌ | — | Pencarian pada `materi`, `catatan_pertemuan`, nama/kode kelas, nama/kode mata kuliah |
| `sort_by` | string | ❌ | `tanggal` | `tanggal`, `pertemuan_ke`, `jam_mulai`, `status_pertemuan`, `created_at` |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `tahun_akademik_id` | integer | ❌ | — | Filter periode |
| `status_pertemuan` | string | ❌ | — | `belum` / `berlangsung` / `selesai` |
| `kelas_id` | integer | ❌ | — | Filter satu kelas tertentu |

#### Scope Data per Role

| Peran | Kelas yang terlihat |
|---|---|
| `superadmin`, `admin`, `kaprodi`, `wakil_prodi` | Seluruh kelas |
| `dosen` | Kelas yang diampu (`siakad_dosen_pengampu`) |
| `mahasiswa` | Kelas yang diambil lewat KRS |

Peran yang tidak cocok dengan ketiganya (mis. akun tanpa relasi;Dosen/Mahasiswa) mendapat
hasil kosong — bukan error — agar halaman tidak rusak.

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar pertemuan LMS berhasil diambil.",
    "data": [
        {
            "id": 4,
            "kelas_id": 14,
            "pertemuan_ke": 1,
            "tanggal": "2026-10-01",
            "materi": "Basis Data Relasional",
            "jam_mulai": "10:45",
            "jam_selesai": "13:15",
            "catatan_pertemuan": null,
            "status_pertemuan": "belum",
            "token_absensi": null,
            "token_expired_at": null,
            "window_menit": 30,
            "token_rotated_at": null,
            "presensi_closed_at": null,
            "created_at": "2026-10-05T07:48:05.000000Z",
            "updated_at": "2026-10-05T07:48:05.000000Z",
            "kelas": {
                "id": 14,
                "kode_kelas": "IF3A-BASDAT",
                "nama_kelas": "Basis Data Relasional Kelas A",
                "mata_kuliah": {
                    "id": 5,
                    "kode_mk": "IF202",
                    "nama": "Basis Data Relasional"
                }
            }
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 1,
        "total": 1,
        "last_page": 1,
        "from": 1,
        "to": 1
    },
    "filters": {
        "search": null,
        "sort_by": "tanggal",
        "sort_order": "desc",
        "tahun_akademik_id": null,
        "status_pertemuan": null,
        "kelas_id": null
    }
}
```

`kelas_id` digabung (AND) dengan *Scope Data per Role*, bukan menggantikannya:
mengirim `kelas_id` milik kelas yang tidak diakses user menghasilkan `total: 0`,
bukan `403` (yang membocorkan keberadaan kelas) dan bukan data kelas tersebut.

### [PUT] `/api/v1/lms/pertemuan/{pertemuanId}`

Memperbarui data pertemuan. Wajib permission `siakad.kelas.manage`; perubahan tercatat pada
`audit_logs`.

#### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan |

#### Request Body

```json
{
    "pertemuan_ke": 1,
    "tanggal": "2026-10-02",
    "materi": "Basis Data Relasional — Normalisasi",
    "catatan_pertemuan": "Bawa laptop dan installer DBMS.",
    "jam_mulai": "11:00",
    "jam_selesai": "13:30",
    "status_pertemuan": "selesai"
}
```

| Field | Type | Wajib | Validasi |
|---|---|---|---|
| `pertemuan_ke` | integer | ✅ | 1–16, unik per `kelas_id` |
| `tanggal` | date | ✅ | Format `YYYY-MM-DD` |
| `materi` | string | ❌ | Maks. 255 karakter |
| `catatan_pertemuan` | text | ❌ | — |
| `jam_mulai` | string | ❌ | Format `HH:MM` |
| `jam_selesai` | string | ❌ | Format `HH:MM`, harus setelah `jam_mulai` |
| `status_pertemuan` | string | ❌ | `belum` / `berlangsung` / `selesai` |

> `status_pertemuan` berasal dari CHECK constraint kolom `siakad_pertemuan.status_pertemuan`
> dan dideklarasikan sebagai konstanta `Pertemuan::STATUSES` (bukan string literal).
> Nilai di luar daftar tersebut ditolak **422** — bukan error database 500.

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Pertemuan berhasil diperbarui.",
    "data": {
        "id": 4,
        "kelas_id": 14,
        "pertemuan_ke": 1,
        "tanggal": "2026-10-02",
        "materi": "Basis Data Relasional — Normalisasi",
        "catatan_pertemuan": "Bawa laptop dan installer DBMS.",
        "jam_mulai": "11:00",
        "jam_selesai": "13:30",
        "status_pertemuan": "selesai"
    }
}
```

#### Response Error

**403 Forbidden** — user tidak memegang `siakad.kelas.manage`.

```json
{ "message": "This action is unauthorized." }
```

**404 Not Found** — `pertemuanId` tidak ada.

```json
{ "message": "No query results for model [App\\Models\\Siakad\\Pertemuan] 999." }
```

**422 Unprocessable Entity** — nomor pertemuan bentrok pada kelas yang sama.

```json
{
    "message": "Pertemuan ke-1 sudah ada pada kelas ini.",
    "errors": { "pertemuan_ke": ["Pertemuan ke-1 sudah ada pada kelas ini."] }
}
```

**422 Unprocessable Entity** — status di luar closed-set database.

```json
{
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "status_pertemuan": ["Status pertemuan tidak valid. Pilihan: Belum Berlangsung (belum), Berlangsung (berlangsung), Selesai (selesai)."]
    }
}
```

### [DELETE] `/api/v1/lms/pertemuan/{pertemuanId}`

Menghapus pertemuan beserta data turunannya (materi, tugas, quiz, izin). Wajib permission
`siakad.kelas.manage`; pencatatan ke `core_audit_logs` (`module=LMS`, `action=delete`) dilakukan
**setelah** penghapusan berhasil agar penolakan `422` tidak menimbulkan jejak audit palsu.

#### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan |

#### Guard Penghapusan

Penghapusan **ditolak 422** bila pertemuan sudah memiliki data turunan, supaya riwayat
akademik tidak rusak diam-diam. List turunan yang dipolicy pesan error:

- materi pembelajaran (`lms_materi`)
- penugasan (`lms_tugas`)
- quiz/tryout (`lms_quiz`)
- pengajuan izin absensi (`lms_izin_absensi`)
- rekap absensi mahasiswa (`siakad_absensi_mahasiswa`)

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Pertemuan berhasil dihapus.",
    "data": null
}
```

#### Response Error

**422 Unprocessable Entity** — masih ada data turunan.

```json
{
    "message": "Pertemuan tidak dapat dihapus karena sudah memiliki: rekap absensi mahasiswa. Hapus atau pindahkan datanya terlebih dahulu.",
    "errors": { "pertemuan": ["Pertemuan tidak dapat dihapus karena sudah memiliki: rekap absensi mahasiswa. Hapus atau pindahkan datanya terlebih dahulu."] }
}
```

---

## B. Pengaturan LMS (Agregat Module-Level)

### [GET] `/api/v1/lms/pengaturan`

Rekap konfigurasi LMS untuk seluruh kelas yang boleh diakses user, untuk halaman
`/lms/pengaturan` di sidebar. Endpoint ini read-only, sehingga aman dipanggil langsung
dari halaman daftar tanpa perlu membuka tiap kelas satu per satu.

#### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `page` | integer | ❌ | `1` | Nomor halaman |
| `per_page` | integer | ❌ | `15` | Jumlah rekaman per halaman (maks. 100) |
| `search` | string | ❌ | — | Pencarian pada `kode_kelas`, `nama_kelas`, nama/kode mata kuliah |
| `sort_by` | string | ❌ | `kode_kelas` | `kode_kelas`, `nama_kelas`, `kapasitas`, `created_at` |
| `sort_order` | string | ❌ | `asc` | `asc` / `desc` |
| `tahun_akademik_id` | integer | ❌ | — | Filter periode |
| `metode_absensi` | string | ❌ | — | Filter metode absensi efektif: `manual_dosen` / `token_mahasiswa` / `keduanya`. Nilai di luar daftar ini diabaikan (fallback diam, bukan `422`) |
| `status_konfigurasi` | string | ❌ | — | `terkonfigurasi` / `belum_terkonfigurasi`. Nilai di luar daftar ini diabaikan (fallback diam, bukan `422`) |

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar pengaturan LMS berhasil diambil.",
    "data": [
        {
            "id": 14,
            "mata_kuliah_id": 5,
            "tahun_akademik_id": 1,
            "program_studi_id": 1,
            "ruangan_id": 1,
            "kode_kelas": "IF3A-BASDAT",
            "nama_kelas": "Basis Data Relasional Kelas A",
            "kapasitas": 35,
            "kuota_krs": 34,
            "pertemuan_count": 1,
            "mahasiswa_count": 4,
            "mata_kuliah": { "id": 5, "kode_mk": "IF202", "nama": "Basis Data Relasional" },
            "tahun_akademik": { "id": 1, "kode": "20242", "nama": "2024/2025 Ganjil" },
            "program_studi": { "id": 1, "kode_prodi": "IF", "nama": "Informatika" },
            "lms_setting": {
                "id": 1,
                "kelas_id": 14,
                "total_pertemuan": 14,
                "metode_absensi": "keduanya",
                "batas_min_hadir_persen": 80,
                "can_submit_late": true,
                "show_nilai_to_mahasiswa": false,
                "storage_disk": null
            }
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 14,
        "last_page": 1,
        "from": 1,
        "to": 14
    },
    "filters": {
        "search": null,
        "sort_by": "kode_kelas",
        "sort_order": "asc",
        "tahun_akademik_id": null,
        "metode_absensi": null,
        "status_konfigurasi": null
    }
}
```

> **Kelas yang belum pernah dikonfigurasi** mengirim `lms_setting: null`. Backend sengaja
> tidak membuat baris default saat membaca, agar UI dapat membedakan "belum dikonfigurasi"
> dari "sudah dikonfigurasi dengan nilai tersebut". Nilai bawaan ketika menyimpan pertama
> kali berasal dari default kolom database (`KelasLmsSetting::defaultSetting()`).

> **Filter `metode_absensi` menyaring nilai efektif**, bukan hanya baris setting yang ada:
> kelas tanpa `lms_setting` memakai nilai bawaan `KelasLmsSetting::METODE_KEDUANYA`
> (`keduanya`), sehingga `?metode_absensi=keduanya` tetap memunculkan kelas yang belum
> pernah dikonfigurasi. Kelas yang sudah dikonfigurasi dengan nilai lain tidak ikut.

> **Filter `status_konfigurasi`** memakai closed-set `LmsService::STATUS_PENGATURAN`
> (`terkonfigurasi`, `belum_terkonfigurasi`) dan memeriksa keberadaan baris
> `lms_kelas_setting`, bukan nilai isinya: `belum_terkonfigurasi` memakai
> `whereDoesntHave('lmsSetting')` sehingga kelas yang belum pernah disimpan
> pengaturannya tetap bisa disaring terpisah dari kelas yang sudah dikonfigurasi.

#### Response Error

**403 Forbidden** — user tidak memegang `siakad.kelas.read`.

```json
{ "message": "This action is unauthorized." }
```

### [GET] `/api/v1/lms/kelas/{kelasId}/setting`

Membaca konfigurasi LMS satu kelas. Endpoint **read-only** — tidak mengubah data.

Bila kelas belum pernah dikonfigurasi, backend mengembalikan **setting bawaan**
(`total_pertemuan` 16, `metode_absensi` `keduanya`, `batas_min_hadir_persen` 75,
`can_submit_late` true, `show_nilai_to_mahasiswa` true) sehingga frontend tidak
perlu menangani kasus `null`.

> **Scoping**: hanya anggota kelas yang boleh mengakses. Mahasiswa harus punya
> KRS disetujui pada kelas tersebut; dosen harus mengampu kelas tersebut;
> role privileged (superadmin/admin/kaprodi/wakil_prodi) dapat membaca seluruh kelas.
> Mahasiwa luar kelas menerima **422** dengan pesan pada field `kelas`.

#### Path Parameters

| Parameter | Type | Wajib | Deskripsi |
|---|---|---|---|
| `kelasId` | integer | ✅ | ID kelas pada `siakad_jadwal_kelas` |

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Pengaturan LMS kelas berhasil diambil.",
    "data": {
        "kelas_id": 12,
        "total_pertemuan": 16,
        "metode_absensi": "keduanya",
        "batas_min_hadir_persen": 75,
        "can_submit_late": true,
        "show_nilai_to_mahasiswa": true,
        "storage_disk": "r2-private",
        "is_default": false
    }
}
```

| Field | Type | Deskripsi |
|---|---|---|
| `kelas_id` | integer | ID kelas |
| `total_pertemuan` | integer | Jumlah pertemuan rencana |
| `metode_absensi` | string | `manual_dosen` / `token_mahasiswa` / `keduanya` |
| `batas_min_hadir_persen` | integer | Batas minimum hadir (0–100) |
| `can_submit_late` | boolean | Apakah pengumpulan terlambat diizinkan |
| `show_nilai_to_mahasiswa` | boolean | Apakah nilai ditampilkan ke mahasiswa |
| `storage_disk` | string\|null | Disk penyimpanan kelas (null = default sistem) |
| `is_default` | boolean | `true` bila kelas belum pernah dikonfigurasi (setting bawaan) |

#### Response Error

**422 Unprocessable Entity** — user bukan anggota kelas:

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "kelas": ["Anda tidak terdaftar pada kelas perkuliahan ini."]
    }
}
```

---

### [PUT] `/api/v1/lms/kelas/{kelasId}/setting` (validasi `metode_absensi`)

Memperbarui konfigurasi LMS satu kelas. Wajib permission `siakad.kelas.manage`.

#### Request Body

```json
{
    "total_pertemuan": 16,
    "metode_absensi": "keduanya",
    "batas_min_hadir_persen": 75,
    "can_submit_late": true,
    "show_nilai_to_mahasiswa": false,
    "storage_disk": null
}
```

| Field | Type | Wajib | Validasi |
|---|---|---|---|
| `total_pertemuan` | integer | ✅ | 1–32 |
| `metode_absensi` | string | ✅ | `manual_dosen` / `token_mahasiswa` / `keduanya` |
| `batas_min_hadir_persen` | integer | ✅ | 0–100 |
| `can_submit_late` | boolean | ❌ | — |
| `show_nilai_to_mahasiswa` | boolean | ❌ | — |
| `storage_disk` | string | ❌ | Maks. 50 karakter, boleh `null` (pakai default sistem) |

> `metode_absensi` berasal dari CHECK constraint kolom `lms_kelas_setting.metode_absensi`
> dan dideklarasikan sebagai konstanta `KelasLmsSetting::METODE_ABSENSI`.

**422 Unprocessable Entity**

```json
{
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "metode_absensi": ["Metode absensi tidak valid. Pilihan: Absensi Manual oleh Dosen (manual_dosen), Token Absensi Mahasiswa (token_mahasiswa), Keduanya (Manual & Token) (keduanya)."]
    }
}
```

---

---

## 1. Overview Kelas & Pertemuan

### [GET] `/api/v1/lms/kelas/my`

Mengambil kelas yang dapat diakses pengguna pada tahun akademik aktif atau periode tertentu. Dosen hanya melihat kelas yang ditugaskan kepadanya; Kaprodi juga dapat melihat kelas di program studi yang dipimpinnya. Mahasiswa hanya melihat kelas dengan KRS yang valid, sedangkan pengelola global dapat memantau seluruh kelas.

#### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | aktif | ID periode tahun akademik (default: periode `is_active = true`) |
| `search` | string | ❌ | — | Pencarian nama kelas atau nama mata kuliah |
| `program_studi_id` | integer | ❌ | — | Filter kelas pada program studi, termasuk kelas gabungan |
| `min_kapasitas` | integer | ❌ | — | Filter kapasitas minimum (bilangan bulat >= 0) |

Input/pembaruan absensi dan persetujuan izin yang memperbarui rekap mengikuti cut-off periode yang diatur Admin SIMPEG. Setelah cut-off, data dikunci kecuali dosen pengampu yang memiliki izin khusus aktif pada periode tersebut. Detail izin dan cut-off ada di [PresensiPengajaranController.md](../SIMPEG/PresensiPengajaranController.md).

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar kelas LMS berhasil dimuat.",
    "data": [
        {
            "id": 14,
            "nama_kelas": "TI-3A",
            "kode_kelas": "TI3A-20261",
            "mata_kuliah": {
                "id": 45,
                "kode_mk": "IF301",
                "nama_mk": "Pemrograman Web Lanjut",
                "total_sks": 3
            },
            "dosen": {
                "id": 2,
                "nama_lengkap": "Dr. Budi Santoso, M.Kom."
            },
            "setting": {
                "allow_student_attendance_token": true,
                "default_storage_limit_mb": 25
            },
            "total_pertemuan": 16,
            "pertemuan_terlaksana": 4
        }
    ]
}
```

#### Response Error Standar
**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki akses ke data kelas LMS."
}
```

### [GET] `/api/v1/lms/kelas/{kelasId}/overview`

Mengambil data lengkap kelas perkuliahan, konfigurasi LMS kelas, serta daftar 16 pertemuan beserta status pelaksanaan dan jumlah materi/tugas yang ada.

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Overview kelas LMS berhasil diambil.",
    "data": {
        "kelas": {
            "id": 14,
            "nama_kelas": "TI-3A",
            "kode_kelas": "TI3A-20261",
            "mata_kuliah": {
                "id": 45,
                "kode_mk": "IF301",
                "nama_mk": "Pemrograman Web Lanjut",
                "sks_teori": 2,
                "sks_praktek": 1
            },
            "dosen": {
                "id": 8,
                "nama": "Dr. Ir. Hendra Saputra, M.T."
            }
        },
        "setting": {
            "id": 3,
            "kelas_id": 14,
            "storage_disk": "r2",
            "max_file_size_mb": 50,
            "is_auto_sync_obe": true,
            "can_submit_late": true,
            "allow_student_attendance_token": true
        },
        "pertemuan": [
            {
                "id": 101,
                "pertemuan_ke": 1,
                "tanggal_pelaksanaan": "2026-10-05",
                "materi": "Pengenalan Arsitektur Cloud & API Modern",
                "status_pertemuan": "selesai",
                "total_materi": 2,
                "total_tugas": 1,
                "total_hadir": 38,
                "total_mahasiswa": 40
            }
        ],
        "rps_status": {
            "has_rps": true,
            "rps_id": 12,
            "kode_rps": "RPS-IF301",
            "status": "disetujui",
            "is_approved": true,
            "catatan_revisi": null,
            "siakad_rps_path": "/siakad/obe/rps/12?from=/lms/14",
            "siakad_rps_list_path": "/siakad/dosen/rps?mata_kuliah_id=45"
        }
    }
}
```

---

## 2. Manajemen Materi Pembelajaran

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/materi`

Dosen mengunggah materi perkuliahan baru. Format dapat berupa dokumen teks, berkas lampiran, atau tautan video conference/YouTube.

#### Request Body (Multipart/form-data)
```json
{
    "judul": "Modul 01 - Pengantar REST API",
    "deskripsi": "Pelajari bab 1 hingga bab 3 sebelum sesi tatap muka.",
    "tipe_konten_id": 2,
    "link_eksternal": null,
    "urutan": 1,
    "is_published": true,
    "file": "(binary berkas materi; maks mengikuti pengaturan modul: default 100MB non-video, 500MB video)"
}
```

#### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Materi pembelajaran berhasil ditambahkan.",
    "data": {
        "id": 201,
        "pertemuan_id": 101,
        "tipe_konten_id": 2,
        "judul": "Modul 01 - Pengantar REST API",
        "deskripsi": "Pelajari bab 1 hingga bab 3 sebelum sesi tatap muka.",
        "tipe_konten": "file",
        "link_eksternal": null,
        "urutan": 1,
        "is_published": true,
        "files": [
            {
                "id": 501,
                "materi_id": 201,
                "file_name": "Modul-01-REST-API.pdf",
                "file_size": 2450120,
                "mime_type": "application/pdf"
            }
        ],
        "created_at": "2026-09-25T16:00:00.000000Z",
        "updated_at": "2026-09-25T16:00:00.000000Z"
    }
}
```

---

## 3. Penugasan & Auto-Sync Nilai OBE

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/tugas`

Membuat tugas baru pada pertemuan tertentu. Jika `komponen_penilaian_id` dipilih, nilai yang diinputkan dosen akan otomatis tersinkronisasi ke sistem OBE (`siakad_nilai_komponen_mhs`).

#### Request Body
```json
{
    "judul": "Tugas 1: Desain Skema Database LMS",
    "deskripsi": "Buatlah ERD lengkap beserta kamus data dalam bentuk PDF.",
    "deadline_at": "2026-10-12 23:59:00",
    "max_file_size_mb": 25,
    "allowed_extensions": "pdf,zip",
    "komponen_penilaian_id": 18,
    "is_published": true
}
```

#### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Tugas perkuliahan berhasil dibuat.",
    "data": {
        "id": 88,
        "pertemuan_id": 101,
        "judul": "Tugas 1: Desain Skema Database LMS",
        "deadline_at": "2026-10-12 23:59:00",
        "komponen_penilaian_id": 18,
        "is_published": true,
        "created_at": "2026-09-25T16:05:00.000000Z"
    }
}
```

### [PUT] `/api/v1/lms/pengumpulan/{pengumpulanId}/nilai`

Dosen memberikan penilaian pada tugas yang dikumpulkan mahasiswa.

#### Request Body
```json
{
    "nilai": 87.5,
    "feedback_dosen": "Struktur database sangat baik dan ternormalisasi dengan benar."
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Nilai tugas berhasil disimpan dan disinkronkan ke sistem OBE.",
    "data": {
        "id": 402,
        "tugas_id": 88,
        "mahasiswa_id": 312,
        "nilai": 87.5,
        "feedback_dosen": "Struktur database sangat baik dan ternormalisasi dengan benar.",
        "dinilai_at": "2026-10-13T10:15:00.000000Z",
        "dinilai_by": 8
    }
}
```

---

### [PUT] `/api/v1/lms/tugas/{tugasId}/kumpulan`

Memperbarui pengumpulan tugas yang sudah ada. Hanya **pemilik pengumpulan**
(mahasiswa yang mengunggah) yang boleh memanggil endpoint ini.

Berkas bersifat opsional — mahasiswa boleh memperbarui catatan saja tanpa
mengunggah ulang berkas. Bila berkas baru dikirim, berkas lama otomatis dihapus
dan digantikan.

> **Pengumpulan yang sudah dinilai terkunci**: bila `nilai` sudah terisi, endpoint
> mengembalikan **422** dan pengumpulan tidak boleh diubah lagi.
> Aturan `deadline_at` / `can_submit_late` mengikuti endpoint pengiriman pertama.

#### Path Parameters

| Parameter | Type | Wajib | Deskripsi |
|---|---|---|---|
| `tugasId` | integer | ✅ | ID tugas pada `lms_tugas` |

#### Request Body (`multipart/form-data`)

| Field | Type | Wajib | Validasi |
|---|---|---|---|
| `catatan_mahasiswa` | string | ❌ | Teks |
| `file` | file | ❌ | Maks. 50MB |

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Pengumpulan tugas berhasil diperbarui.",
    "data": {
        "id": 402,
        "tugas_id": 88,
        "mahasiswa_id": 312,
        "catatan_mahasiswa": "Versi kedua, sudah diperbaiki.",
        "file_path": "siakad/lms/pengumpulan/2026/10/2f1c....pdf",
        "disk": "r2-private",
        "nama_file_asli": "revisi_akhir.pdf",
        "ukuran_bytes": 51200,
        "mime_type": "application/pdf",
        "is_late": false,
        "nilai": null,
        "created_at": "2026-10-22T08:00:00.000000Z",
        "updated_at": "2026-10-22T09:30:00.000000Z"
    }
}
```

#### Response Error

**422 Unprocessable Entity**:

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "pengumpulan": ["Pengumpulan tugas ini sudah dinilai dan tidak dapat diubah."]
    }
}
```

---

### [DELETE] `/api/v1/lms/tugas/{tugasId}/kumpulan`

Menarik kembali / menghapus pengumpulan tugas milik sendiri. Berkas fisik ikut
dihapus dari storage.

Sama seperti pembaruan, pengumpulan yang sudah dinilai tidak dapat dihapus.

#### Path Parameters

| Parameter | Type | Wajib | Deskripsi |
|---|---|---|---|
| `tugasId` | integer | ✅ | ID tugas pada `lms_tugas` |

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Pengumpulan tugas berhasil dihapus.",
    "data": null
}
```

#### Response Error

**422 Unprocessable Entity**:

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "pengumpulan": ["Tidak ada pengumpulan tugas ini untuk dihapus."]
    }
}
```

---

## 4. Presensi Token & Rekap Kehadiran

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/token`

Menghasilkan 6-digit token acak numerik untuk mahasiswa melakukan presensi mandiri saat sesi perkuliahan berlangsung. Membuka/membuka-ulang sesi (reset penanda tutup). Hanya **Dosen Pengampu kelas terkait** atau **Super Admin**; bukan Gate `lms.manage-perkuliahan`.

#### Request Body (opsional)
```json
{
    "window_menit": 45
}
```
`window_menit` 5–180; kosong = `lms_presensi_window_menit` (default 30). Jendela scan dihitung dari `token_rotated_at + window_menit`, bukan dari tanggal jadwal. Token berlaku maksimal `min(lms_token_ttl_minutes * 60, max(60, lms_token_rotate_seconds * 2))` detik; `ttl_detik` dan `sisa_detik` pada respons memakai nilai ini.

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Token absensi berhasil digenerate.",
    "data": {
        "pertemuan_id": 101,
        "token": "729140",
        "qr_payload": "RAG-PRESENSI:101:729140",
        "rotate_interval_seconds": 30,
        "ttl_menit": 15,
        "ttl_detik": 60,
        "window_menit": 45,
        "expired_at": "2026-10-05T10:01:00+07:00",
        "sisa_detik": 60
    }
}
```

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/token/rotate`

> Anti titip-hadir (ala Project/lms): putar ulang token dengan umur pendek (`lms_token_rotate_seconds`, default **30 detik**) selama dashboard dosen terbuka. Token lama langsung gugur setelah grace 10 detik. Rotasi dibatasi 15 kali/menit per dosen per pertemuan; kelebihan kuota menghasilkan 429 dengan `retry_after: 60`.

Wajib permission `siakad.kelas.manage` **dan** relasi dosen pengampu pada kelas terkait (atau Super Admin). Tidak ada request body.

#### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan |

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Token absensi berhasil diputar ulang.",
    "data": {
        "pertemuan_id": 101,
        "token": "481027",
        "ttl_detik": 120,
        "expired_at": "2026-10-05T10:02:00+07:00",
        "sisa_detik": 120
    }
}
```

#### Response Error

**403 Forbidden** — tidak memegang `siakad.kelas.manage`, atau bukan dosen pengampu kelas terkait / Super Admin.
```json
{
    "message": "This action is unauthorized."
}
```

**404 Not Found** — pertemuan tidak ada.
```json
{
    "message": "No query results for model [App\\Models\\Siakad\\Pertemuan] 999."
}
```

**422 Unprocessable Entity** — sesi presensi sudah ditutup.
```json
{
    "message": "Sesi presensi sudah ditutup. Token tidak dapat diputar ulang.",
    "errors": { "pertemuan": ["Sesi presensi sudah ditutup. Token tidak dapat diputar ulang."] }
}
```

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/tutup-presensi`

Dosen menutup sesi presensi. Setelah ditutup: input token mahasiswa ditolak, generate/rotate token ditolak (422). Input manual dosen (`bulk-absensi`) tetap bisa untuk koreksi susulan.

Wajib permission `siakad.kelas.manage` **dan** relasi dosen pengampu pada kelas terkait (atau Super Admin). Tidak ada request body.

#### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan |

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Sesi presensi berhasil ditutup.",
    "data": {
        "id": 101,
        "kelas_id": 14,
        "pertemuan_ke": 1,
        "status_pertemuan": "selesai",
        "presensi_closed_at": "2026-10-05T10:30:00+07:00",
        "token_absensi": null,
        "token_expired_at": null
    }
}
```

#### Response Error

**403 Forbidden** — tidak memegang `siakad.kelas.manage`, atau bukan dosen pengampu kelas terkait / Super Admin.
```json
{
    "message": "This action is unauthorized."
}
```

**404 Not Found** — pertemuan tidak ada.
```json
{
    "message": "No query results for model [App\\Models\\Siakad\\Pertemuan] 999."
}
```

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/input-token`

Mahasiswa memasukkan kode 6 digit untuk validasi presensi. Syarat: sesi belum ditutup + token cocok + belum kedaluwarsa + mahasiswa terdaftar di kelas via KRS (mahasiswa luar kelas ditolak 422).

#### Request Body
```json
{
    "token": "729140"
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Kehadiran Anda berhasil dicatat via token LMS."
}
```

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/bulk-absensi`

Dosen Pengampu kelas terkait atau Super Admin mengisi presensi mahasiswa secara massal/manual untuk satu pertemuan (`siakad.kelas.manage` + `assertDosenPengampuKelas()` di service).

#### Request Body
```json
{
    "absensi": [
        {
            "mahasiswa_id": 312,
            "status_id": 15,
            "catatan": "Hadir tepat waktu"
        }
    ]
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Presensi massal berhasil disimpan."
}
```

---

## 5. Pengajuan & Pemrosesan Izin/Sakit

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/izin`

Mahasiswa mengajukan permohonan izin atau surat keterangan sakit disertai bukti berkas pendukung.

#### Request Body (Multipart/form-data)
```json
{
    "tipe_izin_id": 12,
    "alasan": "Demam tinggi dan disarankan dokter istirahat selama 2 hari.",
    "file_surat": "(binary file surat keterangan dokter JPEG/PNG/PDF maks 5MB)"
}
```

#### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Pengajuan izin/sakit berhasil dikirimkan ke dosen pengampu.",
    "data": {
        "id": 61,
        "pertemuan_id": 101,
        "mahasiswa_id": 312,
        "tipe_izin_id": 12,
        "tipe_izin": "sakit",
        "alasan": "Demam tinggi dan disarankan dokter istirahat selama 2 hari.",
        "status": "pending",
        "created_at": "2026-10-05T08:00:00.000000Z"
    }
}
```

### [PATCH] `/api/v1/lms/izin/{izinId}/proses`

Dosen pengampu memproses status persetujuan surat izin. Jika disetujui, kehadiran mahasiswa di tabel absensi perkuliahan akan otomatis diubah menjadi `I` (Izin) atau `S` (Sakit).

#### Request Body
```json
{
    "status_id": 21,
    "catatan_dosen": "Semoga lekas sembuh, pelajari materi bab 1 di LMS."
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Pengajuan izin berhasil di-disetujui.",
    "data": {
        "id": 61,
        "status": "disetujui",
        "catatan_dosen": "Semoga lekas sembuh, pelajari materi bab 1 di LMS.",
        "diproses_by": 8,
        "diproses_at": "2026-10-05T11:00:00.000000Z"
    }
}
```

---

## 6. Alur Baru: Import Materi, Matriks Rekap & Ketercapaian

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/copy-materi`

Menyalin materi pembelajaran (beserta deskripsi & record berkas bila dipilih) dari satu pertemuan sumber (pada kelas yang sama atau kelas lain yang diampu) ke pertemuan target. Wajib permission `siakad.kelas.manage` serta menjadi dosen pengampu kelas target.

#### Request Body
```json
{
    "sumber_pertemuan_id": 10,
    "materi_ids": [21, 22],
    "copy_deskripsi": true,
    "copy_files": true
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Materi dari pertemuan sumber berhasil disalin.",
    "data": {
        "disalin_materi": 2,
        "disalin_berkas": 1,
        "target_pertemuan_id": 11,
        "sumber_pertemuan_id": 10
    }
}
```

### [POST] `/api/v1/lms/kelas/{kelasId}/import-materi`

Menyalin seluruh materi pertemuan dari kelas sumber ke kelas target, dipasangkan per
nomor pertemuan (`pertemuan_ke` sama). Pertemuan target yang belum ada dibuat otomatis
(tanggal mengikuti sumber). Berkas hanya disalin record-nya (`file_path`/`disk` sama,
tanpa duplikat fisik). Wajib permission `siakad.kelas.manage`; tercatat pada `audit_logs`.

#### Request Body

```json
{
    "sumber_kelas_id": 15,
    "copy_materi": true,
    "copy_deskripsi": true
}
```

| Field | Type | Wajib | Validasi |
|---|---|---|---|
| `sumber_kelas_id` | integer | ✅ | `exists:siakad_jadwal_kelas,id` |
| `copy_materi` | boolean | ❌ | default `true` |
| `copy_deskripsi` | boolean | ❌ | default `true` |

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Materi kelas sumber berhasil disalin ke kelas target.",
    "data": {
        "disalin_materi": 6,
        "dibuat_pertemuan": 2
    }
}
```

#### Response Error

**403 Forbidden** — tidak memegang `siakad.kelas.manage`, atau bukan dosen pengampu kelas terkait / Super Admin.

```json
{ "message": "This action is unauthorized." }
```

**422 Unprocessable Entity** — `sumber_kelas_id` tidak ada.

```json
{
    "message": "Data yang diberikan tidak valid.",
    "errors": { "sumber_kelas_id": ["The selected sumber kelas id is invalid."] }
}
```

### [GET] `/api/v1/lms/kelas/{kelasId}/rekap-matrix`

Perluasan `rekap-absensi`: selain ringkasan per mahasiswa, mengembalikan `pertemuan_list`
(`id`, `pertemuan_ke`, `tanggal`) dan `detail_pertemuan` (map
`mahasiswa_id` → `{pertemuan_ke: status|null}`). Mahasiswa hanya menerima baris miliknya.

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Matriks rekapitulasi absensi kelas berhasil diambil.",
    "data": {
        "kelas_id": 14,
        "total_pertemuan": 2,
        "batas_min_hadir_persen": 75,
        "rekapitulasi": [
            {
                "mahasiswa_id": 312,
                "nim": "2026001001",
                "nama_lengkap": "Mahasiswa LMS Testing",
                "hadir": 2,
                "sakit": 0,
                "izin": 0,
                "alfa": 0,
                "total_pertemuan": 2,
                "persen_kehadiran": 100,
                "memenuhi_syarat": true
            }
        ],
        "pertemuan_list": [
            { "id": 101, "pertemuan_ke": 1, "tanggal": "2026-10-01" },
            { "id": 102, "pertemuan_ke": 2, "tanggal": "2026-10-08" }
        ],
        "detail_pertemuan": {
            "312": { "1": "hadir", "2": "hadir" }
        }
    }
}
```

### [GET] `/api/v1/lms/kelas/{kelasId}/ketercapaian`

Ketercapaian mata kuliah: daftar komponen penilaian OBE kelas (`komponen`) beserta nilai
per mahasiswa (`ketercapaian`: `nilai_per_komponen`, `rata_rata`, `persen_capaian`).
Mahasiswa hanya melihat miliknya sendiri; dosen/pengelola melihat semua.

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Ketercapaian mata kuliah berhasil diambil.",
    "data": {
        "kelas_id": 14,
        "komponen": [
            {
                "id": 18,
                "kelas_id": 14,
                "nama_komponen": "Tugas 1 - LMS",
                "teknik_penilaian": "tugas",
                "bobot": "15.00",
                "urutan": 1,
                "is_aktif": true
            }
        ],
        "ketercapaian": [
            {
                "mahasiswa_id": 312,
                "nim": "2026001001",
                "nama_lengkap": "Mahasiswa LMS Testing",
                "nilai_per_komponen": [
                    {
                        "komponen_penilaian_id": 18,
                        "nama_komponen": "Tugas 1 - LMS",
                        "bobot": 15,
                        "nilai": 88.5,
                        "persen_capaian": 88.5
                    }
                ],
                "rata_rata": 88.5,
                "persen_capaian": 88.5
            }
        ]
    }
}
```

---

## 7. Export Laporan (CSV / XLSX)

Empat endpoint di bawah menghasilkan **berkas unduhan** (bukan JSON). Semua
memakai query parameter `format`:

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `format` | string | ❌ | `csv` | Format berkas: `csv` atau `xlsx` |

> **Catatan umum**
> - Format `csv` selalu diawali **BOM UTF-8** (`EF BB BF`) dan memakai line ending `\r\n`,
>   sehingga karakter Indonesia tampil benar di Excel Windows.
> - Format `xlsx` menghasilkan spreadsheet dengan baris pertama bold; kolom angka
>   ditulis sebagai angka (bukan teks) agar bisa dihitung/diurutkan.
> - Setiap aksi export dicatat pada tabel `core_audit_logs` (`module = LMS`, `action = export`).
> - Otorisasi memakai Gate: `siakad.kelas.manage` (absensi & izin) atau `siakad.nilai.manage` (nilai & pengumpulan).
> - Dosen hanya dapat mengekspor kelas yang ia ampu; pengguna di luar kelas mendapat `422`.

### [GET] `/api/v1/lms/kelas/{kelasId}/export/presensi`

Rekap absensi kelas dalam format panjang: satu baris per kombinasi
**pertemuan × mahasiswa**.

#### Response Sukses (200 OK)

```
Content-Type: text/csv; charset=UTF-8
Content-Disposition: attachment; filename=Rekap_Absensi_IF-LMS-A_20261022_101112.csv
```

```csv
Kode Kelas,Nama Kelas,Mata Kuliah,Pertemuan Ke,Tanggal,Topik Pertemuan,NIM,Nama Mahasiswa,Status Kehadiran,Catatan
IF-LMS-A,Kelas LMS A,Pemrograman Web LMS,1,2026-10-01,Pengenalan LMS Perkuliahan,2026001001,Mahasiswa LMS Testing,Hadir,-
```

### [GET] `/api/v1/lms/kelas/{kelasId}/export/absensi-izin`

Rekap pengajuan izin/sakit pada kelas (status izin memakai referensi master
`spmb_master_referensi`).

```csv
Kode Kelas,Nama Kelas,Pertemuan Ke,Tanggal,NIM,Nama Mahasiswa,Tipe Izin,Alasan,Status,Catatan Dosen,Diajukan Pada,Diproses Pada
IF-LMS-A,Kelas LMS A,1,2026-10-01,2026001001,Mahasiswa LMS Testing,Sakit,Sakit tifus rawat inap di RS.,Disetujui,Semoga lekas pulih.,2026-10-01 08:12:00,2026-10-01 09:02:00
```

### [GET] `/api/v1/lms/kelas/{kelasId}/export/nilai`

Rekap nilai kelas. Struktur kolom **dinamis**: satu kolom per tugas dan per
quiz yang ada pada kelas tersebut, diikuti rata-rata dan jumlah penilaian.

```csv
No,NIM,Nama Mahasiswa,Program Studi,Tugas: Tugas 1: Framework MVC,Quiz: Kuis 1,Rata-rata,Tugas Dinilai,Quiz Dinilai
1,2026001001,Mahasiswa LMS Testing,Informatika LMS,88.5,92,90.25,1,1
```

### [GET] `/api/v1/lms/tugas/{tugasId}/export/pengumpulan`

Status & nilai pengumpulan tugas. Mahasiswa yang belum mengumpulkan tetap
muncul dengan status `Belum Mengumpulkan`.

```csv
Judul Tugas,NIM,Nama Mahasiswa,Status Pengumpulan,Catatan Mahasiswa,Nama Berkas,Terlambat,Nilai,Feedback Dosen,Waktu Kumpul,Waktu Dinilai
Tugas 1: Framework MVC,2026001001,Mahasiswa LMS Testing,Terkumpul,-,tugas_mvc_2026001001.zip,Tidak,88.5,Bagus sekali, kode rapi dan modular.,2026-10-05 10:00:00,2026-10-06 08:00:00
```

### Response Error

**422 Unprocessable Entity** (format tidak valid / tidak berhak mengakses kelas)

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "format": ["Format export harus salah satu dari: csv, xlsx."]
    }
}
```

**403 Forbidden** (role tidak memegang `siakad.kelas.manage` / `siakad.nilai.manage`)

```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

---

## 7A. Cetak Laporan PDF (Dompdf)

Dua endpoint di bawah menghasilkan **PDF inline** (bukan unduhan CSV/XLSX) dan
memakai `LmsPdfReportService`. Keduanya dilindungi Gate `siakad.kelas.manage`,
mencatat `core_audit_logs` (`module = LMS`, `action = export`, `format = pdf`),
serta membatasi data menurut `LmsService::resolveAccessibleKelasIds()`.

| Endpoint | `jenis_laporan` di audit | Scope |
|---|---|---|
| `GET /api/v1/lms/kelas/{kelasId}/cetak/kehadiran` | `cetak_kehadiran_kelas` | Dosen hanya kelas yang diampu; admin/kaprodi sesuai hak akses |
| `GET /api/v1/lms/cetak/rekap-prodi` | `rekap_kehadiran_prodi` | Tanpa prodi → digrup per prodi yang terjangkau user |

> **Catatan**
> - Response memakai `Content-Disposition: inline; filename="…pdf"` dan
>   `Cache-Control: no-store, private`.
> - PDF A4 portrait, font DejaVu Sans, tanpa memuat resource eksternal.
> - Dosen di luar kelas mendapat `422` (bukan `403`) karena lolos Gate tetapi
>   gagal pada pembatasan scope kelas.

### [GET] `/api/v1/lms/kelas/{kelasId}/cetak/kehadiran`

Menghasilkan rekapitulasi mahasiswa (NIM, nama, jumlah hadir/sakit/izin/alfa,
persentase, keterangan memenuhi syarat) dan ringkasan pertemuan untuk satu kelas.

#### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `kelasId` | integer | ✅ | ID kelas LMS |

#### Response Sukses (200 OK)

```
Content-Type: application/pdf
Content-Disposition: inline; filename="Kehadiran_Kelas_IF-LMS-A_20261124_101112.pdf"
Cache-Control: no-store, private

%PDF-1.4 ...
```

#### Response Error

**400 Bad Request** — `kelasId` bukan integer yang valid.

```json
{
    "status": "error",
    "message": "Permintaan tidak valid."
}
```

**401 Unauthorized** — token tidak valid atau sesi telah berakhir.

```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — role tidak memegang `siakad.kelas.manage`.

```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found** — kelas tidak ditemukan.

```json
{
    "status": "error",
    "message": "Data kelas tidak ditemukan."
}
```

**422 Unprocessable Entity** — dosen berada di luar scope kelas yang diampu.

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "kelas": ["Anda tidak berhak mengakses data kelas ini."]
    }
}
```

### [GET] `/api/v1/lms/cetak/rekap-prodi`

Menghasilkan rekap per program studinya. `program_studi_id` opsional; bila
diisi, hanya kelas pada prodi tersebut yang dicetak (termasuk kelas gabungan
melalui relasi `programStudis`).

#### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `program_studi_id` | integer | ❌ | — | ID master `siakad_program_studi` |
| `tahun_akademik_id` | integer | ✅ | — | ID master `siakad_tahun_akademik` |

#### Response Sukses (200 OK)

```
Content-Type: application/pdf
Content-Disposition: inline; filename="Rekap_Kehadiran_Prodi_IF-LMS_20261124_101112.pdf"
Cache-Control: no-store, private

%PDF-1.4 ...
```

#### Response Error

**400 Bad Request** — `tahun_akademik_id` atau `program_studi_id` bukan integer yang valid.

```json
{
    "status": "error",
    "message": "Permintaan tidak valid."
}
```

**401 Unauthorized** — token tidak valid atau sesi telah berakhir.

```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — role tidak memegang `siakad.kelas.manage`.

```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found** — tahun akademik atau program studi tidak ditemukan.

```json
{
    "status": "error",
    "message": "Data tahun akademik tidak ditemukan."
}
```

```json
{
    "status": "error",
    "message": "Data program studi tidak ditemukan."
}
```

**422 Unprocessable Entity** — validasi parameter gagal.

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "tahun_akademik_id": ["Tahun akademik wajib diisi."]
    }
}
```

---

## 8. Dashboard & Pengaturan Level Modul

### [GET] `/api/v1/lms/dashboard/overview`

Ringkasan statistik untuk halaman `/lms/dashboard`. Scope kelas mengikuti
`resolveAccessibleKelasIds` (dosen → kelas yang diampu, mahasiswa → kelas di KRS,
pengelola/admin & kaprodi → seluruh kelas). Dashboard dosen dan mahasiswa juga
menyertakan maksimal 5 tugas aktif dan 5 materi terbit terbaru per periode
akademik; daftar tugas mahasiswa hanya berisi tugas yang belum dikumpulkan. Kelas
serta jadwal hari ini bersumber dari jadwal kelas SIAKAD dan mengikuti akses dosen
atau KRS valid mahasiswa. Preview kuis juga dibatasi ke kelas tersebut. Hasil di-cache
**5 menit** per user dan periode (serta tanggal untuk jadwal harian).

**Response Sukses (200 OK)**

```json
{
    "status": "success",
    "message": "Ringkasan dashboard LMS berhasil diambil.",
    "data": {
        "role": "mahasiswa",
        "ringkasan": {
            "kelas": 4,
            "tugas_aktif": 3,
            "tryout_aktif": 1,
            "forum_topik": 6,
            "notifikasi_belum_dibaca": 2
        },
        "tambahan": {
            "tugas_belum_dikumpul": 1,
            "tryout_selesai": 2
        },
        "jadwal": {
            "hari_ini": "senin",
            "tanggal": "2026-11-09",
            "kelas": {
                "hari_ini": [
                    {
                        "id": 14,
                        "kode_kelas": "TI-3A",
                        "nama_kelas": "TI-3A",
                        "hari": "senin",
                        "jam_mulai": "09:00:00",
                        "jam_selesai": "10:40:00",
                        "mata_kuliah": {
                            "id": 45,
                            "kode": "IF301",
                            "nama": "Pemrograman Web Lanjut"
                        }
                    }
                ],
                "semua": [
                    {
                        "id": 14,
                        "kode_kelas": "TI-3A",
                        "nama_kelas": "TI-3A",
                        "hari": "senin",
                        "jam_mulai": "09:00:00",
                        "jam_selesai": "10:40:00",
                        "mata_kuliah": {
                            "id": 45,
                            "kode": "IF301",
                            "nama": "Pemrograman Web Lanjut"
                        }
                    }
                ]
            }
        },
        "tren": [
            { "tanggal": "2026-10-17", "pengumpulan": 0, "attempt": 1 }
        ],
        "preview": {
            "tugas": [
                {
                    "id": 31,
                    "judul": "Rangkuman Materi",
                    "deadline_at": "2026-11-12T16:00:00.000000Z",
                    "pertemuan_id": 88,
                    "kelas_id": 14,
                    "kode_kelas": "TI-3A",
                    "nama_kelas": "TI-3A",
                    "mata_kuliah": {
                        "id": 45,
                        "kode": "IF301",
                        "nama": "Pemrograman Web Lanjut"
                    },
                    "belum_dinilai": null
                }
            ],
            "kuis": [
                {
                    "id": 42,
                    "judul": "Kuis API",
                    "tipe": "kuis",
                    "dibuka_at": "2026-11-09T01:00:00.000000Z",
                    "deadline_at": "2026-11-12T16:00:00.000000Z",
                    "pertemuan_id": 88,
                    "kelas_id": 14,
                    "kode_kelas": "TI-3A",
                    "nama_kelas": "TI-3A",
                    "mata_kuliah": {
                        "id": 45,
                        "kode": "IF301",
                        "nama": "Pemrograman Web Lanjut"
                    }
                }
            ],
            "materi": [
                {
                    "id": 52,
                    "judul": "Pengenalan API",
                    "updated_at": "2026-11-09T10:00:00.000000Z",
                    "pertemuan_id": 88,
                    "kelas_id": 14,
                    "kode_kelas": "TI-3A",
                    "nama_kelas": "TI-3A",
                    "mata_kuliah": {
                        "id": 45,
                        "kode": "IF301",
                        "nama": "Pemrograman Web Lanjut"
                    }
                }
            ]
        }
    }
}
```

| Field | Keterangan |
|---|---|
| `role` | `mahasiswa` (punya profil mahasiswa), `dosen` (punya profil dosen), atau `pengelola` |
| `ringkasan.tugas_aktif` | Tugas terbit dengan `deadline_at >= now()` |
| `ringkasan.tryout_aktif` | Tryout terbit, tidak diarsipkan |
| `tambahan` | Mahasiswa: `tugas_belum_dikumpul`, `tryout_selesai`. Dosen/pengelola: `pengumpulan_belum_dinilai`, `attempt_belum_dinilai` |
| `jadwal.kelas.hari_ini` | Kelas pada hari berjalan menurut jadwal SIAKAD, hanya dari kelas yang diampu dosen atau KRS valid mahasiswa |
| `jadwal.kelas.semua` | Seluruh kelas pada periode terpilih dengan informasi hari, jam, dan mata kuliah |
| `tren` | Selalu 7 entri (6 hari lalu s.d. hari ini), dihitung di PHP (portabel SQLite/MySQL) |
| `preview.tugas` | Maksimal 5 tugas terbit dan masih dapat dikerjakan pada kelas dalam periode terpilih. Mahasiswa hanya menerima tugas yang belum dikumpulkan; dosen menerima jumlah pengumpulan yang belum dinilai pada tiap tugas. |
| `preview.kuis` | Maksimal 5 kuis/tryout terbit yang belum melewati waktu tutup, beserta waktu buka dan deadline |
| `preview.materi` | Maksimal 5 materi terbit terbaru dari kelas dalam periode terpilih. |

### [GET] `/api/v1/lms/pengaturan/modul`

Membaca pengaturan global modul LMS (`lms_*` pada `core_system_settings`).
Hanya `admin`/`superadmin` (`lms.pengaturan.read`).

**Response Sukses (200 OK)**

```json
{
    "status": "success",
    "message": "Pengaturan modul LMS berhasil diambil.",
    "data": {
        "values": {
            "lms_fitur_presensi": true,
            "lms_max_soal_import": 500,
            "lms_upload_max_size_mb": 100,
            "lms_video_max_size_mb": 500
        },
        "definitions": [
            {
                "key": "lms_fitur_presensi",
                "label": "Fitur Presensi",
                "group": "fitur",
                "type": "boolean",
                "default": true,
                "public": true,
                "description": "Mengaktifkan fitur presensi lokal LMS ..."
            }
        ]
    }
}
```

`definitions` adalah sumber kebenaran untuk label, tipe, batas, dan default —
UI tidak perlu menduplikasi daftar field.

> Nilai pengaturan **berlaku efektif** di backend: `lms_max_soal_import`
> membatasi jumlah baris per import bank soal, sedangkan
> `lms_upload_max_size_mb` dan `lms_video_max_size_mb` menjadi batas `max:`
> unggahan berkas materi (video dideteksi dari MIME `video/*`).

### [PUT] `/api/v1/lms/pengaturan/modul`

Menyimpan sebagian/seluruh pengaturan (partial update; key yang tidak dikirim
tidak berubah). Perubahan dicatat ke `core_audit_logs` (`module=LMS`,
`action=update`, `table_name=core_system_settings`).

**Request Body**

```json
{
    "lms_max_soal_import": 50,
    "lms_upload_max_size_mb": 10,
    "lms_video_max_size_mb": 500,
    "lms_fitur_presensi": false
}
```

| Field | Tipe | Validasi |
|---|---|---|
| `lms_max_soal_import` | integer | `min:1`, `max:1000` |
| `lms_upload_max_size_mb` | integer | `min:1`, `max:200` |
| `lms_video_max_size_mb` | integer | `min:1`, `max:2048` |
| `lms_fitur_presensi` | boolean | — |

**Response Sukses (200 OK)** — mengembalikan seluruh nilai terbaru pada `data`
(bentuk sama dengan `values` di endpoint GET).

**Response Error**

**403 Forbidden** — bukan admin/superadmin.

**422 Unprocessable Entity**

```json
{
    "status": "error",
    "message": "Nilai pengaturan di bawah batas minimum.",
    "errors": { "lms_upload_max_size_mb": ["Nilai pengaturan di bawah batas minimum."] }
}
```

### [GET] `/api/v1/lms/public/settings`

Endpoint **publik** (tanpa `Authorization`) untuk kebutuhan UI: batas upload dan
feature flag. Hanya key dengan `public: true` pada definisi yang dikembalikan;
cache **24 jam**, di-invalidate saat pengaturan disimpan.

**Response Sukses (200 OK)**

```json
{
    "status": "success",
    "message": "Pengaturan publik LMS berhasil diambil.",
    "data": {
        "lms_fitur_presensi": true,
        "lms_upload_max_size_mb": 100,
        "lms_video_max_size_mb": 500
    }
}
```

---

## 9. Presensi Dinamis (Jurnal Dosen Pengampu + QR/Token Rotasi 30 Detik + Scanner Mahasiswa)

### [POST] `/api/v1/lms/pertemuan/{pertemuanId}/buka-sesi`

Dosen Pengampu kelas terkait (atau Super Admin) mengisi jurnal pertemuan (`materi`, `catatan_pertemuan`, `tanggal`, `jam_mulai`, `jam_selesai`) sekaligus membuka sesi presensi dengan **QR Code & Token 6-Digit yang berputar tiap 30 detik** (`rotate_interval_seconds = 30`). Nilai awal tanggal/jam/ruangan/jenis kegiatan diambil dari plotting kelas dan tetap dapat diubah. Pengelola non-pengampu serta dosen non-pengampu hanya dapat memantau; mutasi ditolak `403`.

#### Request Body
```json
{
    "materi": "Arsitektur Microservices & API Gateway",
    "catatan_pertemuan": "Pembahasan komunikasi sinkron vs asinkron antar layanan.",
    "tanggal": "2026-11-09",
    "jam_mulai": "08:00",
    "jam_selesai": "10:30",
    "mode_presensi": "online"
}
```

| Field | Tipe | Wajib | Nilai | Deskripsi |
|---|---|---|---|---|
| `window_menit` | integer | ❌ | 5–180 | Kosong = `lms_presensi_window_menit` (default 30). |
| `mode_presensi` | string | ❌ | `online` (default) / `offline` | `online` untuk Zoom/daring tanpa geofence; `offline` untuk tatap muka. Nilai lain → 422. |

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Jurnal pertemuan disimpan dan sesi presensi berhasil dibuka (rotasi token tiap 30 detik).",
    "data": {
        "pertemuan_id": 14,
        "pertemuan_ke": 3,
        "materi": "Arsitektur Microservices & API Gateway",
        "catatan_pertemuan": "Pembahasan komunikasi sinkron vs asinkron antar layanan.",
        "status_pertemuan": "berlangsung",
        "token": "482910",
        "qr_payload": "RAG-PRESENSI:14:482910",
        "expired_at": "2026-11-09T08:00:30+07:00",
        "ttl_detik": 60,
        "rotate_interval_seconds": 30,
        "window_menit": 30,
        "mode_presensi": "online"
    }
}
```

#### Kontrak mode presensi & keamanan token (update 2026-11-24)

| Aturan | Perilaku |
|---|---|
| Otorisasi | **Dosen Pengampu kelasnya** atau **Super Admin** boleh membuka/memutar/menutup sesi (`siakad.kelas.manage` + `assertDosenPengampuKelas()`); bukan Gate `lms.manage-perkuliahan`. Pengelola non-pengampu tetap dapat memantau. Permission `lms.presensi.manage` dikecualikan dari feature flag. |
| Format QR | `qr_payload = RAG-PRESENSI:{pertemuan_id}:{token}` — sama persis di web dan mobile. |
| TTL token | `min(lms_token_ttl_minutes * 60, max(60, lms_token_rotate_seconds * 2))` detik sejak rotasi terakhir. |
| Jendela scan | Diukur dari `token_rotated_at + window_menit`. Sesi yang melewati jendela ditolak dan ditutup oleh `lms:tutup-presensi-otomatis` (tiap 5 menit). |
| Geofence | Mahasiswa hanya diwajibkan kirim `latitude`/`longitude` bila `mode_presensi=offline` **dan** `lms_presensi_geofence_wajib=true` **dan** ada `OfficeLocation` aktif. Pertemuan `online`/Zoom tidak memaksa lokasi. |
| Token ke mahasiswa | Endpoint baca milik mahasiswa mengembalikan `token_absensi: null`, `qr_payload: null`, serta status `token_aktif` dan `token_sisa_detik`; token hanya tampil di layar dosen. |
| KRS | Hanya mahasiswa dengan KRS berstatus valid (dan belum dihapus) yang menjadi peserta scan/presensi manual. |
| Feature flag | `lms_fitur_presensi=false` → 403 untuk endpoint presensi, kecuali pemegang `lms.presensi.manage`. |

Contoh error:

```json
{"status":"error","message":"Fitur presensi LMS sedang dinonaktifkan."}
```

```json
{"status":"error","message":"Anda tidak memiliki hak akses untuk mengelola perkuliahan ini."}
```

### [POST] `/api/v1/lms/presensi/scan`

Digunakan oleh **Scanner Web** maupun **Aplikasi Mobile Mahasiswa** untuk memindai QR Code presensi (`RAG-PRESENSI:{pertemuan_id}:{token}`). Memiliki *grace window* 10 detik untuk token tepat sebelum rotasi agar pemindaian tepat di detik pergantian tetap sah.

#### Request Body
```json
{
    "qr_payload": "RAG-PRESENSI:14:482910",
    "device_info": "RAG-Mobile/1.0 (Android 15; Pixel 8)",
    "latitude": -6.200000,
    "longitude": 106.816666
}
```

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Presensi berhasil dicatat melalui QR/Token scanner.",
    "data": {
        "id": 91,
        "kelas_id": 12,
        "mahasiswa_id": 312,
        "pertemuan_ke": 3,
        "tanggal": "2026-11-09",
        "status": "hadir",
        "waktu_absen": "2026-11-09T08:00:12.000000Z",
        "catatan": "Hadir via QR/Token Scanner (RAG-Mobile/1.0) [-6.2,106.816666]"
    }
}
```

### [POST] `/api/v1/lms/presensi/check-in`

Alias self check-in mahasiswa yang dipakai aplikasi mobile melalui API LMS. **Kontrak request, otorisasi (`lms.presensi.create`), validasi, cutoff SIMPEG, pencatatan audit, dan response identik dengan endpoint `/api/v1/lms/presensi/scan` di atas** — yang berbeda hanya nama endpointnya. Keduanya mendelegasikan ke `LmsService::scanTokenAbsensi()` yang sama, sehingga tidak ada duplikasi logika token/KRS/cutoff.

#### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` (Passport) | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

#### Request Body

```json
{
    "qr_payload": "RAG-PRESENSI:14:482910",
    "device_info": "RAG-Mobile/2.0"
}
```

Atau kirim `pertemuan_id` beserta `token` 6 digit (token berputar tiap 30 detik, dengan toleransi 10 detik saat pergantian). Tidak ada query parameter pagination pada endpoint aksi ini.

#### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Presensi berhasil dicatat.",
    "data": {
        "pertemuan_id": 14,
        "pertemuan_ke": 3,
        "tanggal": "2026-11-09",
        "materi": "Integrasi API LMS dan Mobile",
        "kelas_id": 12,
        "kode_kelas": "IF-A",
        "nama_kelas": "Kelas A",
        "mata_kuliah": "Pemrograman Mobile",
        "status": "hadir",
        "waktu_absen": "2026-11-09T08:00:12.000000Z"
    }
}
```

#### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** (tanpa izin `lms.presensi.create` atau akun tanpa profil Mahasiswa)
```json
{
    "status": "error",
    "message": "Fitur presensi token mandiri hanya dapat digunakan oleh Mahasiswa."
}
```

**422 Unprocessable Entity** (QR/token tidak cocok, kedaluwarsa, sesi ditutup, Mahasiswa di luar KRS, atau cutoff SIMPEG)
```json
{
    "status": "error",
    "message": "Token absensi tidak cocok atau tidak valid.",
    "errors": {
        "token": ["Token absensi tidak cocok atau tidak valid."]
    }
}
```

---

### [GET] `/api/v1/lms/presensi/sesi-aktif`

Menampilkan daftar sesi presensi yang sedang dibuka oleh dosen pada kelas-kelas yang diambil mahasiswa di periode aktif (untuk banner cepat **"Sesi Presensi Aktif — Scan Sekarang"** di Aplikasi Mobile Mahasiswa).

#### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar sesi presensi aktif berhasil diambil.",
    "data": [
        {
            "pertemuan_id": 14,
            "pertemuan_ke": 3,
            "tanggal": "2026-11-09",
            "jam_mulai": "08:00",
            "jam_selesai": "10:30",
            "materi": "Arsitektur Microservices & API Gateway",
            "catatan_pertemuan": "Pembahasan komunikasi sinkron vs asinkron antar layanan.",
            "kelas": {
                "id": 12,
                "kode_kelas": "IF-3A",
                "nama_kelas": "Kelas A",
                "mata_kuliah": {
                    "id": 5,
                    "kode_mk": "IF301",
                    "nama": "Arsitektur Perangkat Lunak"
                }
            },
            "token_expired_at": "2026-11-09T08:00:30+07:00",
            "rotate_interval_seconds": 30,
            "sudah_absen": false,
            "status_absensi": null,
            "waktu_absen": null
        }
    ]
}
```

> Endpoint baca ini **tidak pernah mengirim kode token**: `token_absensi` dan `qr_payload` selalu `null` untuk mahasiswa. Detail pertemuan mahasiswa hanya memberi status `token_aktif` dan `token_sisa_detik` agar UI bisa menampilkan indikator tanpa membocorkan token.

---

## Response Error Standar

### 401 Unauthorized
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

### 403 Forbidden
```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses untuk mengelola perkuliahan ini."
}
```

### 404 Not Found
```json
{
    "status": "error",
    "message": "Data materi pembelajaran tidak ditemukan."
}
```

### 422 Unprocessable Entity
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "token": ["Token absensi tidak valid atau telah kedaluwarsa."],
        "nilai": ["Nilai tugas harus berada di rentang 0 hingga 100."]
    }
}
```

---

## GET `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal`

> Membaca jurnal presensi lokal yang disimpan langsung pada baris `siakad_pertemuan` (bukan tabel baru, bukan integrasi PresensiV2).
> Dosen pengampu dan pengelola mendapat bukti pembelajaran berupa Signed URL; mahasiswa hanya menerima ringkasan tanpa path maupun tautan bukti.
> Pertemuan yang `kelas_id`-nya tidak cocok dengan `{kelasId}` menghasilkan `404`.

### Request Headers

| Header | Wajib | Keterangan |
|---|---|---|
| `Authorization` | ✅ | `Bearer <token>` |
| `Accept` | ✅ | `application/json` |

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `kelasId` | integer | ✅ | ID kelas LMS (resource induk) |
| `pertemuanId` | integer | ✅ | ID pertemuan pada kelas tersebut |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Jurnal pertemuan berhasil dimuat.",
    "data": {
        "jurnal": {
            "pertemuan_id": 12,
            "kelas_id": 3,
            "dosen_pengajar_id": 8,
            "dosen_pengajar_nama": "DWI ISKANDAR",
            "pertemuan_ke": 1,
            "tanggal": "2026-11-02",
            "materi": "Sistem Terdistribusi",
            "catatan_pertemuan": "Materi tersampaikan.",
            "jenis_kegiatan": "praktikum",
            "jenis_kegiatan_label": "Praktikum",
            "ruangan_id": 7,
            "ruangan_nama": "Ruang Jurnal A",
            "jam_mulai": "08:00",
            "jam_selesai": "10:30",
            "status_pertemuan": "selesai",
            "bukti_pembelajaran_path": "lms/bukti_pembelajaran/2026/11/<uuid>.pdf",
            "bukti_pembelajaran_disk": "r2-private",
            "bukti_pembelajaran_url": "http://localhost/api/files/view?expires=...&path=...&signature=...",
            "updated_at": "2026-11-24T04:38:28+00:00"
        },
        "can_edit": true,
        "plotting": {
            "hari": "senin",
            "jam_mulai": "08:00",
            "jam_selesai": "10:30",
            "ruangan_id": 7,
            "ruangan_nama": "Ruang Jurnal A",
            "ruangan_kode": "R-JUR-01",
            "tanggal_default": "2026-11-30",
            "jenis_kegiatan_default": "teori"
        },
        "dosen_pengajar_options": [
            { "value": 8, "label": "DWI ISKANDAR (Koordinator)", "peran": "pengampu_utama", "user_id": 365 }
        ],
        "jenis_kegiatan_options": [
            { "value": "teori", "label": "Teori" },
            { "value": "praktikum", "label": "Praktikum" },
            { "value": "seminar", "label": "Seminar / Diskusi" },
            { "value": "lainnya", "label": "Lainnya" }
        ]
    }
}
```

> `can_edit: true` untuk **Dosen Pengampu kelas terkait** atau **Super Admin**. Pengelola non-pengampu tetap menerima bukti berupa Signed URL, tetapi `can_edit: false` dan PUT ditolak `403`. Untuk mahasiswa, `can_edit: false` dan `bukti_pembelajaran_path`/`_disk`/`_url` bernilai `null`.
> `plotting` adalah nilai default dari `siakad_kelas` untuk mengisi form: `tanggal_default` mengikuti hari kuliah terdekat (termasuk hari ini), `jenis_kegiatan_default` selalu `teori`. Isian yang sudah disimpan pada `jurnal` lebih prioritas; objek ini hanya fallback dan sama persis juga dikirim pada `GET /api/v1/lms/pertemuan/{id}`.
> `jenis_kegiatan` adalah closed-set domain (bukan tabel master), dideklarasikan sekali di `Pertemuan::JENIS_KEGIATAN` dan dikembalikan melalui `jenis_kegiatan_options`.

---

## PUT `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal`

> Menyimpan data pertemuan **dan** jurnal dalam satu permintaan, sehingga dosen tidak mengisi dua kali.
> `Content-Type: multipart/form-data` wajib karena bukti dikirim sebagai berkas. Karena PHP tidak mem-parsing body `multipart/form-data` pada request `PUT`, klien browser/Axios harus mengirim `POST` dengan field `_method=PUT`.
> Penulisan diizinkan untuk **Dosen Pengampu kelas terkait** atau **Super Admin** (`siakad.kelas.manage` + `assertDosenPengampuKelas()` di service). Pengelola non-pengampu/dosen non-pengampu/mahasiswa bisa memantau lewat GET, tetapi ditolak `403` saat PUT. Gate `lms.manage-perkuliahan` sengaja tidak dipakai pada endpoint ini.

### Request Headers

| Header | Wajib | Keterangan |
|---|---|---|
| `Authorization` | ✅ | `Bearer <token>` |
| `Accept` | ✅ | `application/json` |
| `Content-Type` | ✅ | `multipart/form-data` |

### Request Body (multipart/form-data)

| Field | Type | Required | Aturan |
|---|---|---|---|
| `pertemuan_ke` | integer | ✅ | 1–16 |
| `tanggal` | date | ✅ | Tanggal pertemuan |
| `materi` | string | ⚠️ | Maks. 255 karakter; wajib saat membuka sesi presensi |
| `catatan_pertemuan` | string | ❌ | Catatan jurnal |
| `jam_mulai` | `H:i` | ❌ | — |
| `jam_selesai` | `H:i` | ❌ | Harus setelah `jam_mulai` |
| `status_pertemuan` | string | ❌ | `belum` / `berlangsung` / `selesai` |
| `jenis_kegiatan` | string | ❌ | `teori` / `praktikum` / `seminar` / `lainnya` |
| `ruangan_id` | integer | ❌ | `exists:sinapra_ruangan,id` — ID master ruangan, bukan label |
| `dosen_pengajar_id` | integer | ❌ | `exists:siakad_dosen,id` — opsional (untuk *team teaching*, default otomatis ke dosen pengampu yang login) |
| `bukti_pembelajaran` | file | ❌ | PDF/JPG/PNG, maks. 5 MB; disimpan privat dengan nama UUID |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Jurnal pertemuan berhasil disimpan.",
    "data": {
        "jurnal": { "pertemuan_id": 12, "jenis_kegiatan": "praktikum", "bukti_pembelajaran_url": "http://localhost/api/files/view?...&signature=..." },
        "can_edit": true
    }
}
```

### Response Error

**401 Unauthorized** — token tidak valid atau sesi telah berakhir.

```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — user bukan dosen pengampu kelas terkait / Super Admin (atau tidak memiliki permission baca yang sah):

```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses untuk mengelola perkuliahan ini."
}
```

**404 Not Found** — pertemuan tidak ada di kelas yang diminta:

```json
{
    "status": "error",
    "message": "Data pertemuan tidak ditemukan."
}
```

**422 Unprocessable Entity** — validasi gagal:

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "jenis_kegiatan": ["Jenis kegiatan tidak valid. Pilihan: Teori (teori), Praktikum (praktikum), ..."],
        "ruangan_id": ["Ruangan yang dipilih tidak ditemukan."],
        "bukti_pembelajaran": ["Bukti pembelajaran harus berformat PDF, JPG, atau PNG."]
    }
}
```

### Catatan

- Bukti pembelajaran disimpan via `FileStorageService` pada disk privat dengan path relatif `lms/bukti_pembelajaran/YYYY/MM/<uuid>.<ext>`; hanya Signed URL 15 menit (`/api/files/view?...&signature=...`) yang dikembalikan.
- Bukti lama dihapus setelah transaksi database berhasil.
- Perubahan dicatat di `core_audit_logs` (`module=LMS`, `action=update`, `table_name=siakad_pertemuan`) tanpa `token_absensi`.

---

## DELETE `/api/v1/lms/kelas/{kelasId}/pertemuan/{pertemuanId}/jurnal`

> Mengosongkan isian jurnal pada pertemuan (`materi`, `catatan_pertemuan`, `jenis_kegiatan`, `ruangan_id`, `bukti_pembelajaran_path`, `bukti_pembelajaran_disk`) dan menghapus berkas bukti privat dari storage **tanpa** menghapus baris jadwal pertemuan, rekap absensi, materi unduhan, tugas, maupun kuis.
> Hanya diizinkan untuk **Dosen Pengampu kelas terkait** atau **Super Admin**.

### Request Headers

| Header | Wajib | Keterangan |
|---|---|---|
| `Authorization` | ✅ | `Bearer <token>` |
| `Accept` | ✅ | `application/json` |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Jurnal pertemuan berhasil dihapus.",
    "data": null
}
```

### Response Error

**400 Bad Request** — jurnal belum memiliki isian untuk dihapus:

```json
{
    "status": "error",
    "message": "Jurnal pertemuan belum memiliki isian yang dapat dihapus."
}
```

**401 Unauthorized** — token tidak valid atau sesi telah berakhir:

```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — user bukan dosen pengampu kelas terkait / Super Admin:

```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses untuk mengelola perkuliahan ini."
}
```

**404 Not Found** — pertemuan tidak ada di kelas yang diminta:

```json
{
    "status": "error",
    "message": "Data pertemuan tidak ditemukan."
}
```

### Catatan

- Berkas bukti privat hanya dihapus dari storage **setelah** transaksi database berhasil.
- Perubahan dicatat di `core_audit_logs` (`module=LMS`, `action=delete`, `table_name=siakad_pertemuan`) dengan `old_values` dan `new_values` tanpa `token_absensi`.

---

## Catatan Tambahan

- **Penyimpanan Berkas (Cloudflare R2 & Lokal)**: Pemilihan disk penyimpanan disesuaikan secara dinamis melalui pengaturan sistem dan kelas (`lms_storage_disk`), tanpa melakukan *hardcoding* jalur berkas. Bila disk cloud (r2/r2-private/s3) terpilih namun belum dikonfigurasi (bucket/endpoint kosong, mis. env lokal), sistem otomatis fallback ke disk lokal agar upload tetap berjalan.
- **Integritas Penilaian OBE**: Sinkronisasi nilai tugas ke `siakad_nilai_komponen_mhs` dilakukan secara transaksional dengan menjaga relasi antara mahasiswa, kelas, dan komponen penilaian terkait.
- **Keamanan Berkas**: Tautan pengunduhan materi dan pengumpulan tugas menggunakan signed URL berbatas waktu atau *streamed response* terproteksi sehingga berkas tidak dapat diakses secara publik tanpa autentikasi yang sah.
- **Privasi Data Mahasiswa**: Pemanggil ber-role mahasiswa hanya menerima data kehadiran miliknya sendiri pada endpoint rekap (`rekapitulasi` 1 baris) dan detail pertemuan (`absensi_list`, `izin_list`, dan `pengumpulan` tiap tugas difilter ke miliknya). Agregat hitungan (`absensi_summary`) tetap ditampilkan.
- **Kelengkapan Presensi**: `absensi_list` untuk dosen/admin menampilkan roster KRS, termasuk peserta yang belum mengisi dengan `status: null`; `absensi_summary` hanya menghitung presensi yang benar-benar disimpan.
- **Cakupan Daftar Kelas (`kelas/my`)**: dosen hanya melihat kelas yang diampunya (`dosen_pengampu`), mahasiswa hanya kelas di KRS-nya. Akun tanpa relasi dosen/mahasiswa tidak menerima data apa pun kecuali istimewa (admin/kaprodi). Tanpa parameter `tahun_akademik_id`, daftar dibatasi ke periode aktif (`is_active`); kirim ID periode lain untuk melihat riwayat semester lalu.
- **Kerahasiaan Data**: Field sensitif seperti token akses storage, credential S3, dan password pengguna tidak akan dikembalikan dalam response API apapun.
- **Penghapusan Berkas**: Saat materi atau tugas dihapus, berkas fisik yang tersimpan di disk storage akan dibersihkan secara otomatis.
- **Jurnal Presensi**: Satu baris `siakad_pertemuan` adalah satu-satunya sumber jurnal. Dosen pengampu menulis jurnal/presensi untuk kelasnya sendiri, Super Admin untuk kelas mana pun; pengelola non-pengampu dan dosen non-pengampu memantau read-only, mahasiswa melihat ringkasan tanpa bukti. Isian awal berasal dari plotting kelas dan tetap dapat diubah. Tidak ada tabel jurnal terpisah dan tidak ada sinkronisasi ke PresensiV2.
- **Bukti Pembelajaran Privat**: Berkas jurnal tidak pernah diekspos sebagai URL publik/storage langsung. Akses hanya lewat Signed URL 15 menit dari `FileStorageService`.
