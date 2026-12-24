# IamApiIntegrationController

> **Modul**: IAM & Auth Center  
> **Base URL**: `/api/v1` (atau `/api`)  
> **Autentikasi**: Bearer Token (Sanctum / Passport)  
> **Dibuat**: 2026-10-12  
> **Diperbarui**: 2026-12-14

Controller ini mengelola registrasi integrasi API eksternal tingkat sistem yang dikunci oleh developer dan memberikan akses bagi Admin IAM untuk mengonfigurasi URL endpoint, kredensial token, menguji koneksi, serta menjalankan sinkronisasi data yang didukung.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/api-integrations` | Daftar integrasi API sistem dengan filter & paginasi | ✅ Permission `iam.api_integration.read` |
| GET | `/api/api-integrations/{id}` | Detail konfigurasi & kontrak schema integrasi | ✅ Permission `iam.api_integration.read` |
| PUT | `/api/api-integrations/{id}` | Update tipe sumber, URL API, Token / Kredensial SISTER, Auth Type, dan Status | ✅ Permission `iam.api_integration.manage` |
| POST | `/api/api-integrations/{id}/test` | Uji koneksi sumber Custom API, Neo Feeder PDDikti, atau SISTER WS 1.0 | ✅ Permission `iam.api_integration.manage` |
| POST | `/api/api-integrations/{id}/sync` | Ambil data sumber dan sinkronkan ke master yang didukung (SIMPEG SISTER/SIAKAD/SIKEU) | ✅ Permission `iam.api_integration.manage` |
| GET | `/api/admin/api-integrations/{id}/prerequisites` | Daftar data prasyarat (wajib/disarankan) sebelum sync | ✅ Permission `iam.api_integration.read` |
| GET | `/api/admin/api-integrations/student-sync-progress/{progressId}` | Ambil progres sinkronisasi mahasiswa/dosen/kelas PDDIKTI milik peminta | ✅ Permission `iam.api_integration.manage` |

---

## GET /api/api-integrations

Mengambil daftar seluruh integrasi API sistem yang terdaftar di database.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Pencarian nama, key, module, atau deskripsi |
| `module` | string | ❌ | — | Filter kode modul (misal `spmb`, `siakad`) |
| `is_active` | boolean | ❌ | — | Filter status aktif (`true` / `false`) |
| `sort_by` | string | ❌ | `created_at` | Kolom sortir (`name`, `key`, `module`, `http_method`, `is_active`, `last_synced_at`, `created_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar integrasi API berhasil diambil",
    "data": [
        {
            "id": 1,
            "key": "siakad_program_studi",
            "name": "Migrasi Program Studi SIAKAD",
            "module": "siakad",
            "http_method": "GET",
            "description": "Sumber data read-only untuk migrasi program studi ke master SIAKAD",
            "expected_schema": {
                "type": "array",
                "items": {
                    "type": "object",
                    "properties": {
                        "source_id": { "type": ["string", "integer"] },
                        "kode_prodi": { "type": "string" },
                        "kode_prodi_dikti": { "type": ["string", "null"] },
                        "nama": { "type": "string" },
                        "jenjang": { "type": "string" },
                        "akreditasi": { "type": ["string", "null"] },
                        "is_active": { "type": "boolean" },
                        "fakultas": { "type": ["string", "null"] }
                    },
                    "required": ["source_id", "kode_prodi", "nama", "jenjang", "is_active"]
                }
            },
            "url_api": "https://sumber.kampus.ac.id/api/program-studi",
            "token_configured": false,
            "auth_type": "bearer",
            "is_active": true,
            "last_synced_at": null,
            "last_status": null,
            "created_at": "2026-11-12T09:00:00.000000Z",
            "updated_at": "2026-11-12T09:00:00.000000Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "last_page": 1,
        "from": 1,
        "to": 1,
        "filters": {
            "search": null,
            "module": null,
            "is_active": null,
            "sort_by": "created_at",
            "sort_order": "desc"
        }
    }
}
```

---

## GET /api/api-integrations/{id}

Mengambil detail satu integrasi API termasuk kontrak schema format JSON yang diharapkan.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Detail integrasi API berhasil diambil",
    "data": {
        "id": 1,
        "key": "siakad_program_studi",
        "name": "Migrasi Program Studi SIAKAD",
        "module": "siakad",
        "http_method": "GET",
        "description": "Sumber data read-only untuk migrasi program studi ke master SIAKAD",
        "expected_schema": { ... },
        "url_api": "https://sumber.kampus.ac.id/api/program-studi",
        "token_configured": false,
        "auth_type": "bearer",
        "is_active": true,
        "last_synced_at": null,
        "last_status": null
    }
}
```

---

## PUT /api/api-integrations/{id}

Mengubah URL endpoint, kredensial auth token, tipe autentikasi, serta status aktif/nonaktif. Respons hanya mengembalikan `token_configured`, bukan nilai token.

### Request Body

```json
{
    "source_type": "custom_api",
    "url_api": "https://sumber.kampus.ac.id/api/program-studi",
    "token": "my-secret-token",
    "auth_type": "bearer",
    "is_active": true
}
```

Untuk integrasi `siakad_mata_kuliah`, `source_type` dapat bernilai `pddikti` atau `custom_api`. Pada mode PDDIKTI, URL/token custom tidak diperlukan; backend memakai kredensial di Pengaturan Sistem → Koneksi Neo Feeder PDDikti dan menghapus URL/token custom saat mode tersebut disimpan.

Jika hanya mengubah pengaturan lain, hilangkan field `token` (atau field `sister_*`) atau kirim `null`/string kosong. Token/kredensial tersimpan akan dipertahankan. Kirim nilai baru non-kosong hanya untuk menggantinya.

Untuk integrasi `simpeg_sister_sdm` (`source_type: sister`), kredensial SISTER dapat dikirim melalui field terstruktur `sister_id_pengguna`, `sister_username`, dan `sister_password` (ketiganya wajib lengkap bila diisi) atau JSON string pada `token`. Seluruh nilai dikemas menjadi JSON terenkripsi pada `token` dan tidak pernah dikembalikan pada respons API.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Konfigurasi integrasi API berhasil diperbarui",
    "data": {
        "id": 1,
        "key": "siakad_program_studi",
        "name": "Migrasi Program Studi SIAKAD",
        "url_api": "https://sumber.kampus.ac.id/api/program-studi",
        "token_configured": true,
        "auth_type": "bearer",
        "is_active": true
    }
}
```

Nilai `token_configured` hanya memberi tahu apakah kredensial sudah tersimpan. Nilai token asli tidak pernah disertakan dalam respons API.

---

## POST /api/api-integrations/{id}/test

Melakukan *live testing* ke sumber terpilih. Custom API menguji URL/token konfigurasi seperti biasa. Untuk `siakad_mata_kuliah` dengan `source_type: pddikti`, backend mengambil token dari Neo Feeder dan memanggil `GetMatkulKurikulum` dengan batas satu record; token tidak dikembalikan.

### Request Body (Opsional untuk pengujian ad-hoc)

```json
{
    "source_type": "custom_api",
    "url_api": "https://sumber.kampus.ac.id/api/program-studi",
    "token": "optional-override-token",
    "auth_type": "bearer"
}
```

Tes PDDIKTI dapat dikirim dengan body `{"source_type":"pddikti"}` atau menggunakan mode tersimpan. Jangan mengirim kredensial Neo Feeder melalui endpoint ini.

### Pemeriksaan Kecocokan Field (`data.field_check`)

Uji koneksi **tidak hanya memastikan sumber terhubung**, tetapi juga membandingkan field yang dikirim sumber dengan kontrak integrasi di seeder (`source_schemas.<sumber>.fields` dan, untuk custom API, `expected_schema`). Berlaku untuk custom API, Neo Feeder PDDikti, dan SISTER. Custom API dipanggil dengan `page=1&per_page=5` (sama seperti sync) lalu sampel barisnya diperiksa; PDDikti/SISTER diperiksa dari nama field baris pertama.

```json
"field_check": {
    "status": "cocok | sebagian | tidak_cocok | tidak_ada_data",
    "rows_checked": 5,
    "expected_fields": ["nim", "id_semester", "ips"],
    "required_fields": ["nim", "id_semester"],
    "matched_fields": ["nim", "id_semester"],
    "missing_required": [],
    "missing_optional": ["id_aktifitas"],
    "extra_fields": [],
    "type_mismatches": [{"field": "ips", "expected": "number", "actual": "string"}],
    "message": "..."
}
```

| Status | Arti |
|---|---|
| `cocok` | Semua field kontrak ada dan tipenya sesuai |
| `sebagian` | Field wajib lengkap, tetapi ada field opsional yang tidak dikirim atau tipe data tidak sesuai |
| `tidak_cocok` | Ada field wajib (`expected_schema...required`) yang tidak dikirim, atau tidak ada field yang cocok sama sekali |
| `tidak_ada_data` | Sumber terhubung tetapi tidak mengembalikan baris sampel; kecocokan belum bisa dinilai |

Pada PDDikti dan SISTER semua field `source_schemas.*.fields` dianggap diharapkan tanpa cek tipe; field yang tidak ada dilaporkan sebagai `missing_optional` (hasil `sebagian`). `field_check` bernilai `null` bila HTTP gagal. Ringkasan juga ditambahkan ke `message`. Status HTTP tetap 200 (hasil kecocokan bukan error transport).

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Tes koneksi berhasil terhubung (200 OK dalam 124.5ms)",
    "data": {
        "http_status": 200,
        "is_success": true,
        "duration_ms": 124.5,
        "headers": {
            "content-type": ["application/json; charset=utf-8"]
        },
        "response_sample": [
            {
                "source_id": 101,
                "kode_prodi": "TI-D3",
                "kode_prodi_dikti": null,
                "nama": "Teknik Informatika",
                "jenjang": "D3",
                "akreditasi": null,
                "is_active": true,
                "fakultas": null
            }
        ],
        "expected_schema": { ... }
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "This action is unauthorized."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "No query results for model [App\\Models\\IamApiIntegration] 999"
}
```

**422 Unprocessable Content**
```json
{
    "status": "error",
    "message": "URL API belum ditentukan untuk pengujian koneksi.",
    "errors": {
        "url_api": [
            "Format URL API tidak valid."
        ]
    }
}
```

**502 Bad Gateway / Connection Timeout**
```json
{
    "status": "error",
    "message": "Tes koneksi gagal terhubung ke server tujuan. Pastikan URL dapat dijangkau."
}
```

---

## POST /api/api-integrations/{id}/sync

Mengambil seluruh halaman data dari konfigurasi endpoint yang tersimpan, memvalidasi kontrak dan referensi master, lalu menerapkan data ke target yang didukung. Modul dan key yang didukung saat ini:
- `siakad_program_studi` (Modul `siakad`): sumber dapat dipilih sebagai PDDIKTI Neo Feeder (`GetProdi`) atau Custom API. Mode PDDIKTI menyimpan UUID `id_prodi` ke `siakad_program_studi.id_feeder` (unik), sekaligus `source_id`. Identitas prodi adalah UUID, bukan kode: baris lokal yang sudah terhubung ke UUID Feeder lain bukan kandidat adopsi, dan UUID baru dengan kode yang sudah dipakai dibuat sebagai prodi baru dengan `kode_prodi` lokal `{kode}-{8 karakter UUID}` (kode resmi tetap di `kode_prodi_dikti`); mode Custom API memakai validasi referensi jenjang/akreditasi yang sudah ada.
- `siakad_kurikulum` (Modul `siakad`): mode PDDIKTI menarik `GetListKurikulum`, memetakan `id_prodi` ke UUID Feeder program studi, lalu menyimpan UUID kurikulum di `siakad_kurikulum.id_feeder`.
- `siakad_mata_kuliah` (Modul `siakad`): sumber dipilih melalui `source_type`. Mode `pddikti` menarik relasi mata kuliah-kurikulum via Neo Feeder `GetMatkulKurikulum`. Identitas mata kuliah adalah `id_matkul` (`siakad_mata_kuliah.id_feeder`, unik): satu `id_matkul` menjadi satu baris lokal walau muncul di beberapa kurikulum (dipakai kurikulum berlaku terbaru; penempatan lokal yang sudah ada tidak dipindah), kode mata kuliah unik per kurikulum (bukan global), `sks_tatap_muka`/`sks_praktek` bernilai `null` dianggap 0, dan baris lama tanpa `id_feeder` diadopsi bila kurikulum dan kodenya sama. Hasil memuat `distinct_courses` dan `multi_curriculum`. Request `GetMatkulKurikulum` diulang maksimal 2 kali (jeda 3 dan 10 detik) hanya untuk timeout/kegagalan jaringan; respons `error_code` bukan 0 tidak diulang. Mata kuliah yang tidak termasuk kurikulum mana pun (hanya ada di `GetListMataKuliah`) belum ditarik; mode `custom_api` memakai endpoint dan kredensial manual.
- `siakad_mahasiswa` (Modul `siakad`): sumber dapat dipilih sebagai PDDIKTI Neo Feeder atau Custom API SIAKAD legacy. Mode PDDIKTI memakai action Count untuk total/progres, lalu mengambil `GetListMahasiswa` dan `GetBiodataMahasiswa` dalam batch 500; mode Custom API mempertahankan service legacy.
- `siakad_dosen` (Modul `siakad`): mode PDDIKTI menghitung total melalui `GetCountDosen`, kemudian job queue mengambil `GetListDosen` dengan limit 500 dan menyimpan setiap halaman sebelum membaca halaman berikutnya. Sync aktual membalas `202 Accepted` dengan `progress_id`; polling memakai endpoint progress yang sama dengan mahasiswa.
- `siakad_skala_nilai` (Modul `siakad`): mode PDDIKTI menarik `GetListSkalaNilaiProdi` (skala nilai per prodi) lewat queue worker; lihat bagian "Sinkronisasi skala nilai".
- `siakad_krs` (Modul `siakad`): mode PDDIKTI menarik `GetKRSMahasiswa` (KRS historis per mata kuliah) lewat queue worker; lihat bagian "Sinkronisasi KRS historis".
- `siakad_kelas` (Modul `siakad`): mode PDDIKTI menarik `GetListKelasKuliah`, lalu assignment dosen aktual dari `GetDosenPengajarKelasKuliah`. Uji koneksi read-only meminta satu record kelas. Sync aktual masuk `SyncPddiktiKelasJob` pada queue `default`, membalas `202 Accepted`, dan dipoll melalui endpoint progress yang sama. Target yang ditulis adalah `siakad_master_kelas` dan metadata pengajar pada `siakad_distribusi_mengajar`; `siakad_jadwal_kelas` (tabel penjadwalan) tidak ditulis; tidak ada peserta/mahasiswa, KRS, nilai, atau pivot peserta yang diimpor. Koordinator OBE baru dibiarkan null.
- `sikeu_transaksi_kas` (Modul `sikeu`): disinkronkan ke tabel `sikeu_jurnal_umum` dan `sikeu_detail_jurnal_umum` berimbang (Double-Entry) dengan resolusi COA dinamis via `sikeu_mig_akun_mapping`.
- `sikeu_transaksi_pembayaran` (Modul `sikeu`): disinkronkan ke tabel `sikeu_tagihan_mahasiswa` dan `sikeu_pembayaran` secara idempoten dengan verifikasi NIM mahasiswa di `siakad_mahasiswa`.

### Request Headers

| Header | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `Authorization` | string | Ya | Bearer token autentikasi |
| `Accept` | string | Ya | `application/json` |

### Request Body

Umumnya tidak memerlukan body. URL, token, tipe autentikasi, dan status aktif menggunakan konfigurasi integrasi yang tersimpan. Khusus integrasi `siakad_mahasiswa` sumber PDDIKTI, body opsional `{"preview": true}` meminta pratinjau read-only. Tanpa `preview: true`, endpoint menjadwalkan sync tulis pada queue `default` dan merespons `202 Accepted` dengan `data.progress_id`. Pastikan worker memproses queue `default`.

Untuk `siakad_dosen`, sync aktual dijalankan oleh queue worker dan mengembalikan `202 Accepted` beserta `data.progress_id`. `preview: true` ditolak; gunakan Uji Koneksi untuk pemeriksaan read-only. Proses worker juga memperbarui/membuat data pegawai SIMPEG, menyelaraskan riwayat pendidikan, serta dapat membuat atau menautkan akun SSO untuk dosen aktif. Tinjau cakupan tersebut sebelum menjalankan sync di produksi. Bila `GetCountDosen` tidak tersedia, progres menunjukkan record yang sudah diproses dengan total/persentase indeterminate.

Untuk `siakad_program_studi` dan `siakad_mata_kuliah` dengan `source_type: pddikti`, sync aktual juga dijalankan oleh worker queue `default`
(`SyncPddiktiProgramStudiJob` / `SyncPddiktiMataKuliahJob`) dan `POST /api/admin/api-integrations/{id}/sync` mengembalikan `202 Accepted`
dengan `data.progress_id` (bukan lagi hasil sinkron `200`). Sumber `custom_api` tetap sinkron seperti sebelumnya.

- **Pratinjau** tidak tersedia (`422`); gunakan Uji Koneksi (read-only, tidak menulis target). `QUEUE_CONNECTION=sync` ditolak dengan `503` agar import panjang tidak berjalan di request HTTP.
- **Lock** per integrasi (`siakad-prodi-pddikti-sync:lock`, `siakad-matkul-pddikti-sync:lock`): sync kedua saat masih berjalan dijawab `409`. Lock dilepas pada sukses, gagal, maupun worker mati.
- **Progres**: `GET /api/admin/api-integrations/student-sync-progress/{progress_id}` (hanya peminta atau superadmin; kedaluwarsa 2 jam). Status `queued` → `running` → `completed`/`failed`, dengan `processed`, `total`, `progress`, `message`, dan `result`.
- **Total/progress**: memakai action count Neo Feeder yang terverifikasi live: `GetCountProdi` dan `GetCountMatkulKurikulum`. Bila action count ditolak/timeout, `total` dan `progress` bernilai `null` (indeterminate; tanpa persentase atau ETA palsu). Persen maksimum 99 sampai job selesai.
- **Batch**: `limit=500`, offset deterministik, maksimum 100 batch; bila batas tercapai tanpa penanda akhir job gagal dengan pesan jelas (bukan sukses parsial). Tiap batch divalidasi dan disimpan dalam transaksi sendiri sebelum batch berikutnya diminta, dan progres bertambah setelah commit. Data absen di sumber tidak dihapus.
- **Mata kuliah**: data diurut `id_matkul`; `id_matkul` yang terpotong batas batch ditahan dan diproses bersama batch berikutnya agar pasangan multi-kurikulum tetap menjadi satu baris lokal.
- **Hasil** (`result`): `source_total`/`processed` (baris dibaca), `created`, `updated`, `synced`, `skipped`, `failed`, `pages`, `expected_total`, `skipped_items` (maks. 100 alasan), dan khusus mata kuliah `distinct_courses` dan `multi_curriculum`.

Contoh respons enqueue (`202`):

```json
{ "status": "success", "message": "Sinkronisasi program studi PDDIKTI dijadwalkan. Progres diperbarui selama proses berjalan.", "data": { "progress_id": "6c0e8f8a-1f0e-4b7e-9b25-0a8a3b3a7f11" } }
```

Contoh progres selesai:

```json
{ "status": "success", "message": "Progres sinkronisasi program studi berhasil diambil.", "data": { "status": "completed", "phase": "completed", "progress": 100, "processed": 14, "total": 14, "message": "Sinkronisasi program studi PDDIKTI selesai.", "result": { "source_total": 14, "created": 1, "updated": 13, "synced": 14, "skipped": 0, "failed": 0, "pages": 1, "expected_total": 14, "skipped_items": [] } } }
```

### Sinkronisasi skala nilai (`siakad_skala_nilai`)

`siakad_skala_nilai` (Modul `siakad`, sumber `pddikti`) menarik skala nilai per prodi dari Neo Feeder `GetListSkalaNilaiProdi` ke `siakad_skala_nilai`,
dengan alur queue yang sama seperti prodi dan mata kuliah di atas (`SyncPddiktiSkalaNilaiJob`, `202` + `progress_id`, lock `siakad-skala-pddikti-sync:lock`,
progres lewat `student-sync-progress/{progress_id}`, total dari `GetCountSkalaNilaiProdi` yang diverifikasi live). Uji Koneksi memanggil `GetListSkalaNilaiProdi` dengan `limit=1` dan tidak menulis target.

- **Field live** (berbeda dari PDF manual): `id_bobot_nilai`, `id_prodi`, `nilai_huruf`, `nilai_indeks`, `bobot_nilai_min`, `bobot_nilai_maks`, `tanggal_mulai_efektif`, `tanggal_akhir_efektif` (format `dd-mm-yyyy`).
- **Pemetaan**: `id_bobot_nilai` → `id_feeder` (identitas unik), `id_prodi` → `program_studi_id` (via `siakad_program_studi.id_feeder`; prodi belum terpetakan dilewati), `nilai_indeks` → `bobot_indeks`, `bobot_nilai_min` → `batas_bawah`, tanggal efektif → `tanggal_mulai_efektif`/`tanggal_akhir_efektif`.
- **Skala standar lokal** (`program_studi_id` NULL) tidak pernah diubah atau dihapus; baris yang absen di Feeder tidak dihapus. Baris lama milik prodi tanpa `id_feeder` dengan huruf yang sama diadopsi.
- **Batas atas**: rentang Feeder berupa bilangan bulat (mis. 75-84 lalu 85-100) sedangkan nilai akhir desimal, sehingga bila batas atas tepat 1 di bawah batas bawah huruf berikutnya, `batas_atas` lokal dibuat kontinu (84 menjadi 84.99).
  **Celah atau tumpang tindih sungguhan tidak ditebak**: dibiarkan seperti di Feeder dan dilaporkan di `result.warning_items` (mis. D 45-54 lalu C 60-74, atau E 0-45 lalu D 45-54). Nilai yang jatuh pada celah dikonversi memakai skala standar lokal (perilaku `SkalaNilai::konversiNilai`), dan pada irisan huruf berbobot tertinggi dipakai.
- **Masa berlaku**: skala yang sudah berakhir diimpor `is_active=false`. Bila satu huruf punya beberapa versi berlaku, hanya versi dengan `tanggal_mulai_efektif` terbaru yang aktif.
- **Huruf non-numerik**: baris berentang kosong (min = maks) yang bertabrakan dengan huruf lain berbobot sama (mis. `T` 0-0 versus `E` 0-44) diimpor `is_active=false` agar tidak dipakai konversi nilai angka.
- **`is_lulus`**: tidak ada di Feeder. Saat membuat baris diikuti dari skala standar lokal untuk huruf yang sama (huruf lain: tidak lulus); saat memperbarui nilai lokal dipertahankan.
- **Hasil** (`result`): `source_total`, `processed`, `created`, `updated`, `synced`, `skipped`, `failed`, `inactive`, `warnings`, `pages`, `expected_total`, `skipped_items`, `warning_items` (maksimal 100 masing-masing).
- **Batas/paging**: `limit=500`, `order=id_prodi`, maksimum 100 batch (gagal jelas bila tanpa penanda akhir); grup prodi yang terpotong batas batch ditahan dan diproses bersama batch berikutnya karena rentang antar-huruf saling bergantung.
- Pada data Neo Feeder kampus saat dokumen ini ditulis: 64 baris untuk 12 prodi, semuanya berlaku; 4 baris `T`; 6 peringatan rentang pada 4 prodi.

### Akun SSO otomatis pada sync mahasiswa (`siakad_mahasiswa`)

Setelah fase biodata, worker membuat akun SSO untuk mahasiswa hasil Feeder yang belum punya `user_id`
(`MahasiswaSsoAccountService`): `username` = NIM, role `mahasiswa`, `email` dari biodata Feeder bila valid dan unik
(selain itu `{nim}@{SSO_PLACEHOLDER_EMAIL_DOMAIN}`), `phone` dari telepon, `is_verified = true`. Kata sandi bawaan dibaca dari
`SSO_DEFAULT_MAHASISWA_PASSWORD` di `.env` (tidak ditulis di kode, tidak pernah masuk log/audit/respons); bila kosong fase dilewati
dan `sso_note` menjelaskannya. Mahasiswa berstatus Non-Aktif mendapat akun nonaktif. Akun yang sudah ada tidak diubah
(hanya dihubungkan bila bebas), akun terhapus/milik orang lain dilewati dengan alasan. Hasil: `sso_created`, `sso_linked`,
`sso_skipped`, `sso_inactive` (selalu 0; akun SSO mahasiswa selalu aktif apa pun status akademiknya), `sso_skipped_items` (maks 100), `sso_note`; progres fase `accounts`. Worker queue yang sama dengan sync mahasiswa.

### Sinkronisasi KRS historis (`siakad_krs`)

`siakad_krs` (Modul `siakad`, sumber `pddikti`) menarik KRS historis dari Neo Feeder `GetKRSMahasiswa` ke `siakad_krs` dan `siakad_krs_detail` lewat queue worker
(`SyncPddiktiKrsJob`, `202` + `progress_id`, lock `siakad-krs-pddikti-sync:lock`, progres lewat `student-sync-progress/{progress_id}`). Uji Koneksi memanggil `GetKRSMahasiswa` dengan `limit=1` dan tidak menulis target.

- **Model data**: KRS Feeder = mahasiswa x periode x mata kuliah (+ label rombel), tanpa kelas konkret. Detail disimpan dengan `kelas_id` NULL, `mata_kuliah_id` terisi, dan `master_kelas_id` (rombel) bila ditemukan.
  `siakad_jadwal_kelas` dan `siakad_nilai_mahasiswa` tidak disentuh.
- **Pemetaan**: `id_registrasi_mahasiswa` → `siakad_mahasiswa_registrasi.id_registrasi_feeder` (cadangan: `siakad_mahasiswa.id_feeder_riwayat`); `id_periode` → `siakad_tahun_akademik.id_feeder` (satu KRS per mahasiswa per tahun akademik); `id_matkul` → `siakad_mata_kuliah.id_feeder`
  (satu detail per mata kuliah pada satu KRS); `id_prodi` + `nama_kelas_kuliah` → `siakad_master_kelas` (prodi + label huruf besar + angkatan dari awalan tahun dua digit). Rombel hanya dicari, tidak dibuat; tidak ditemukan atau ambigu → `master_kelas_id` NULL (dihitung di `without_rombel`).
- **Status KRS baru**: periode tahun akademik berjalan `disetujui`, periode lampau `dikunci`; `disetujui_oleh` tidak diisi. `total_sks_diambil` = jumlah `total_sks` mata kuliah lokal pada detail aktif.
- **Tidak menimpa**: KRS yang sudah ada (mis. dari KRS online) dipakai apa adanya (status, kunci keuangan tidak diubah); detail yang sudah ada tidak diubah, kecuali `master_kelas_id` NULL yang kini dapat diisi (`updated`). Tidak ada record yang dihapus.
- **Membaca per periode**: untuk setiap tahun akademik lokal ber-`id_feeder` (hanya karakter `A-Z a-z 0-9 _ -`, maks. 20 karakter, agar aman dipakai pada filter), `filter=id_periode='…'`, `order=id_registrasi_mahasiswa,id_periode,id_matkul,id_kelas`
  (kunci unik; diverifikasi live: 14.400 baris dengan 14.400 kunci unik pada periode 20211), `limit=500`, offset deterministik. Batas 200 batch per periode; bila tercapai tanpa penanda akhir sync gagal jelas.
  Tiap batch disimpan dalam transaksi sendiri sebelum batch berikutnya, dan progres bertambah setelah commit.
- **Count/progres**: `GetCountKRSMahasiswa` timeout pada Neo Feeder kampus (diverifikasi live, juga dengan filter `id_periode`) sehingga total tidak dipakai: `total` dan `progress` bernilai `null` (indeterminate, tanpa persentase/ETA palsu), dan pesan progres memuat posisi periode ("Periode 20211 (3 dari 168) ...").
  Sebagai referensi ukuran, `GetCountPesertaKelasKuliah` = 286.780 baris (sekitar 575 halaman, perkiraan 25 menit).
- **Hasil** (`result`): `source_total`/`processed`, `periods_total`, `periods_done`, `krs_created`, `created` (detail baru), `updated`, `unchanged`, `collapsed` (mata kuliah sama pada KRS yang sama), `synced`, `skipped`, `failed`, `without_rombel`, `pages`,
  `skipped_by_reason` (jumlah per alasan) dan `skipped_items` (maks. 100).
- **Alasan skip**: registrasi mahasiswa belum dipetakan; mata kuliah belum dipetakan; periode baris tidak sesuai. Khusus **registrasi lama** (NIM ada di lokal tetapi baris lokal memakai registrasi Feeder lain, mis. alih bentuk/pindah prodi) dilaporkan dengan alasan tersendiri dan **tidak ditempel otomatis**,
  karena sync mahasiswa menyimpan satu baris per orang (registrasi terbaru) dan prodi/angkatan KRS lama berbeda.
- Pada data Neo Feeder kampus (periode 20211): 14.400 baris, 1.550 registrasi; dry-run menghasilkan 1.048 KRS dan 10.088 detail (semua berombel), 3.874 baris dilewati karena registrasi mahasiswa tidak terpetakan (435 registrasi: 120 registrasi lama dari orang yang punya registrasi lain, 315 NIM tidak ada di lokal), dan 438 karena mata kuliah belum terpetakan.

### Sinkronisasi nilai historis (`siakad_nilai`)

`siakad_nilai` (Modul `siakad`, sumber `pddikti`) menarik nilai akhir dari Neo Feeder `GetDetailNilaiPerkuliahanKelas` ke `siakad_nilai_mahasiswa` lewat queue worker
(`SyncPddiktiNilaiJob`, `202` + `progress_id`, lock `siakad-nilai-pddikti-sync:lock`, progres lewat `student-sync-progress/{progress_id}`). Uji Koneksi memanggil action tersebut dengan `limit=1` dan tidak menulis target.
Rancangan lengkap ada di `docs/specs/pddikti-pull-nilai.md`.

- **Prasyarat**: sync KRS historis sudah berjalan. Sync nilai tidak membuat KRS/detail; baris tanpa detail KRS dilewati dengan alasan.
- **Body `POST .../sync`**: `preview` (boolean, tidak menulis; hasil `would_create`/`would_update`) dan `id_periode` (opsional, satu `id_feeder` tahun akademik). Pratinjau tetap berjalan di worker. Jalankan pratinjau pada satu periode sebelum sync tulis pertama.
- **Pemetaan**: `id_registrasi_mahasiswa` → `siakad_mahasiswa_registrasi.id_registrasi_feeder` (cadangan: `siakad_mahasiswa.id_feeder_riwayat`); `id_semester` → `siakad_tahun_akademik.id_feeder`; `id_matkul` → `siakad_mata_kuliah.id_feeder`; target `siakad_krs_detail` per `(krs, mata_kuliah)`.
  `nilai_angka` → `nilai_akhir`, `nilai_huruf` → `nilai_huruf`, `nilai_indeks` → `bobot_mutu`, `is_final = true`, `sumber = 'pddikti'`, `synced_at`.
- **Membaca per periode**: `filter=id_semester='…'`, `order=id_registrasi_mahasiswa,id_matkul,id_kelas_kuliah`, `limit=500`, offset deterministik, batas 200 batch per periode. `GetCount...` timeout di Feeder kampus: progres tanpa total/persentase.
  Tiap batch disimpan dalam transaksinya sendiri sebelum batch berikutnya. Beberapa baris untuk satu kunci (teori/praktik) diringkas ke indeks tertinggi (`collapsed`), juga bila baris-barisnya terpisah di dua batch pada periode yang sama.
  `nilai_angka` kosong (NULL) diterima bila huruf dan indeks valid (umum pada periode lama): `nilai_akhir` disimpan `0.00` dan dihitung pada `angka_kosong`; IPS/IPK memakai `bobot_mutu`.
- **Kebijakan penimpaan**: nilai `pddikti` yang berubah diperbarui (`updated`), yang sama `unchanged`. Nilai lokal (`sumber = 'lokal'`) **tidak ditimpa** dan dicatat di `conflicts`; nilai terhapus lunak tidak dihidupkan. Tidak ada penghapusan.
- **KHS**: setelah nilai tersimpan, KHS tiap pasangan mahasiswa × periode yang tersentuh dihitung ulang (fase `recalculating`). KHS terkunci tidak diubah dan dihitung di `khs_terkunci`.
- **Hasil** (`result`): `source_total`/`processed`, `periods_total`, `periods_done`, `created`, `updated`, `unchanged`, `collapsed`, `synced`, `skipped`, `failed`, `skala_berbeda`, `khs_recalculated`, `khs_terkunci`, `would_create`, `would_update`, `pages`, `skipped_by_reason`, `skipped_items` (maks. 100), `conflicts` (maks. 100).
- **Alasan skip**: registrasi mahasiswa/mata kuliah belum dipetakan; KRS historis belum ditarik; nilai belum final; angka atau indeks tidak valid atau di luar rentang; nilai lokal sudah ada; nilai lokal terhapus.
- **Konkurensi**: `409` bila sync nilai atau sync KRS sedang berjalan. `503` bila `QUEUE_CONNECTION=sync`.
- **Audit**: satu entri `SIAKAD` / `nilai_historis_pddikti_disinkronkan` berisi ringkasan; tidak ada audit per baris. Nilai `pddikti` ditolak `422` pada `PUT /siakad/perkuliahan/nilai/{id}` dan Koreksi Nilai (perbaiki di Feeder, sinkronkan ulang).

**Contoh `siakad_nilai`**

`POST /api/admin/api-integrations/{id}/sync` dengan body `{"preview": true, "id_periode": "20211"}` (kedua field opsional).

**202 Accepted**
```json
{
    "status": "success",
    "message": "Sinkronisasi nilai historis PDDIKTI dijadwalkan. Progres diperbarui selama proses berjalan.",
    "data": { "progress_id": "2d04ac62-fdd8-4dd5-a07c-1e48d3c264a0" }
}
```

**409 Conflict** (sync nilai atau KRS sedang berjalan)
```json
{ "status": "error", "message": "Sinkronisasi KRS historis PDDIKTI sedang berjalan. Tunggu hingga selesai." }
```

**422 Unprocessable Entity** (`id_periode` tidak valid)
```json
{ "message": "The id periode field format is invalid.", "errors": { "id_periode": ["The id periode field format is invalid."] } }
```

**503 Service Unavailable** (`QUEUE_CONNECTION=sync`)
```json
{ "status": "error", "message": "Sinkronisasi nilai historis memerlukan queue worker. Atur QUEUE_CONNECTION ke database dan jalankan worker queue default." }
```

`GET /api/admin/api-integrations/student-sync-progress/{progress_id}` saat fase `recalculating` (progres determinate):
```json
{
    "status": "success",
    "message": "Progres sinkronisasi nilai historis berhasil diambil.",
    "data": {
        "progress_id": "2d04ac62-fdd8-4dd5-a07c-1e48d3c264a0",
        "status": "running",
        "phase": "recalculating",
        "progress": 40,
        "processed": 400,
        "total": 1000,
        "message": "Menghitung ulang KHS: 400 dari 1000 pasangan.",
        "options": { "preview": false, "id_periode": null }
    }
}
```

Progres `completed`:
```json
{
    "status": "success",
    "message": "Progres sinkronisasi nilai historis berhasil diambil.",
    "data": {
        "status": "completed",
        "phase": "completed",
        "progress": 100,
        "message": "Sinkronisasi nilai historis PDDIKTI selesai.",
        "result": {
            "preview": false, "source_total": 1200, "processed": 1200, "periods_total": 1, "periods_done": 1,
            "created": 1100, "updated": 3, "unchanged": 0, "collapsed": 12, "synced": 1103, "skipped": 85, "failed": 0,
            "skala_berbeda": 1, "would_create": 0, "would_update": 0, "khs_recalculated": 1000, "khs_terkunci": 2, "pages": 3,
            "skipped_by_reason": { "KRS historis belum ditarik untuk mahasiswa/periode/mata kuliah ini.": 80, "Nilai lokal sudah ada; tidak ditimpa.": 5 },
            "skipped_items": [ { "source_id": "uuid-registrasi", "item_ref": "MK001", "row": 17, "reason": "Nilai belum final di Feeder." } ],
            "conflicts": [ { "nilai_mahasiswa_id": 9, "krs_detail_id": 55, "lokal": { "nilai_huruf": "C", "bobot_mutu": 2 }, "feeder": { "nilai_huruf": "A", "bobot_mutu": 4 } } ]
        }
    }
}
```

Progres `failed` (upstream menolak):
```json
{
    "status": "success",
    "message": "Progres sinkronisasi nilai historis berhasil diambil.",
    "data": { "status": "failed", "phase": "failed", "progress": null, "message": "Neo Feeder PDDIKTI menolak permintaan GetDetailNilaiPerkuliahanKelas." }
}
```

Contoh error: `409` (`Sinkronisasi program studi PDDIKTI sedang berjalan. Tunggu hingga selesai.`), `503` (`Sinkronisasi mata kuliah memerlukan queue worker...`), dan progres `failed` dengan pesan upstream aman, mis. `Gagal mengambil data mata kuliah dari Neo Feeder PDDIKTI: ...` atau `Neo Feeder PDDIKTI menolak permintaan daftar mata kuliah.`

Untuk `siakad_kelas`, sync aktual dijalankan oleh worker queue `default` dan mengembalikan `202 Accepted` dengan `progress_id`. Tidak ada `preview`; gunakan Uji Koneksi sebagai pemeriksaan read-only. `GetCountKelasKuliahWs` tercantum di User Guide Neo Feeder 2.0 tetapi request live ke Feeder kampus timeout, sehingga worker tidak memanggil action count. Worker membaca `GetListKelasKuliah` sampai batch terakhir kurang dari 500; progress menampilkan jumlah terbaca tanpa total/persentase. Jalankan worker queue default agar status bergerak dari `queued` ke status terminal.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Sinkronisasi berhasil dijalankan.",
    "data": {
        "source_total": 2,
        "created": 1,
        "updated": 1,
        "skipped": 0,
        "skipped_items": []
    }
}
```

Untuk sync tulis mahasiswa PDDIKTI, `202 Accepted` berarti proses sudah masuk antrean, bukan selesai:

```json
{
    "status": "success",
    "message": "Sinkronisasi dijadwalkan. Progres diperbarui selama proses berjalan.",
    "data": { "progress_id": "2d04ac62-fdd8-4dd5-a07c-1e48d3c264a0" }
}
```

Sync aktual dosen yang berhasil dijadwalkan mengembalikan `202 Accepted`:

```json
{
    "status": "success",
    "message": "Sinkronisasi dosen dijadwalkan. Progres diperbarui selama proses berjalan.",
    "data": { "progress_id": "e4c35b4d-dfee-49f1-bdc7-537dfd4dc7e4" }
}
```

Sync aktual kelas yang berhasil dijadwalkan mengembalikan `202 Accepted`:

```json
{
    "status": "success",
    "message": "Sinkronisasi kelas PDDIKTI dijadwalkan. Progres diperbarui selama proses berjalan.",
    "data": { "progress_id": "f4c2aaf1-5976-4b6d-a602-638e8b8b49e8" }
}
```

Polling `GET /api/admin/api-integrations/student-sync-progress/{progressId}` menerima progress mahasiswa, dosen, maupun kelas. Status terminal `completed` memuat ringkasan kelas di `data.result` (`source_total`, `processed`, `created`, `updated`, `synced`, `skipped`, `failed`, `pages`, dan maksimal 100 `skipped_items`); `failed` memuat pesan aman pada `data.message`.

### GET /api/admin/api-integrations/student-sync-progress/{progressId}

Poll endpoint ini menggunakan `progress_id` dari respons 202. Hanya peminta yang memulai sinkronisasi atau superadmin yang dapat membaca progres. Status proses adalah `queued`, `running`, `completed`, atau `failed`; fase kerja mencakup `reading`, `biodata`, dan `saving`.

**Path Parameters**:

| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `progressId` | UUID | Ya | ID progres yang dikembalikan saat sinkronisasi dijadwalkan. |

**Response Sukses (200 OK)**:

```json
{
    "status": "success",
    "message": "Progres sinkronisasi mahasiswa berhasil diambil.",
    "data": {
        "progress_id": "2d04ac62-fdd8-4dd5-a07c-1e48d3c264a0",
        "integration_id": 12,
        "status": "running",
        "phase": "saving",
        "progress": 73,
        "processed": 3100,
        "total": 8405,
        "work_processed": 19600,
        "work_total": 26800,
        "message": "Memproses 3100 dari 8405 record mahasiswa.",
        "started_at": "2026-11-19T10:00:00.000000Z",
        "result": {
            "read_count": 8405,
            "created": 120,
            "updated": 2860,
            "synced": 2980,
            "skipped": 120,
            "failed": 0,
            "skipped_items": []
        }
    }
}
```

**Response Tidak Ditemukan / ID Tidak Valid (404 Not Found)**:

```json
{
    "status": "error",
    "message": "Proses sinkronisasi tidak ditemukan atau sudah kedaluwarsa."
}
```

**Response Tanpa Akses (403 Forbidden)**:

```json
{
    "status": "error",
    "message": "Anda tidak memiliki akses ke progres sinkronisasi ini."
}
```

Selama fase `reading`, jumlah total belum diketahui dan field `total`/`work_total` bernilai `null`; UI menampilkan jumlah record yang sudah dibaca tanpa membuat estimasi palsu. Setelah paging selesai, backend menetapkan total kerja dan UI menghitung ETA dari throughput polling aktual. Cache progress tersedia selama dua jam. Jika queue worker tidak aktif, status tetap `queued`.

### Perilaku dan Batasan

- Respons sumber dapat berupa array JSON, `{ "data": [...] }`, atau respons paginator dengan `meta.last_page`; proses dibatasi sampai 100 halaman.
- Pada mode PDDIKTI, tarik prodi Neo Feeder terlebih dahulu sehingga `siakad_program_studi.id_feeder` cocok dengan `id_prodi`. Kurikulum dicocokkan memakai `siakad_kurikulum.id_feeder`; jika belum ada mapping, nama kurikulum harus cocok persis dan unik pada prodi tersebut. Kurikulum tidak dibuat otomatis.
- Program Studi PDDIKTI menggunakan `GetProdi` dengan `id_prodi`, `kode_program_studi`, `nama_program_studi`, `nama_jenjang_pendidikan`, dan `status`. Sinkronisasi mengambil batch 500 (maksimum 100 batch), memvalidasi jenjang terhadap master referensi aktif, dan menyimpan UUID sumber sebagai mapping Feeder. Fakultas tidak diturunkan atau ditebak dari data PDDIKTI.
- Urutan impor yang dianjurkan adalah prodi → kurikulum (`GetListKurikulum`) → mata kuliah (`GetMatkulKurikulum`). Sync kurikulum membuat kode lokal deterministik `PDDIKTI-{id_kurikulum}`, mengambil tahun dari `semester_mulai_berlaku` (fallback awal `id_semester`), serta menyimpan jumlah SKS lulus.
- Integrasi `siakad_tahun_akademik` menarik daftar semester melalui `GetSemester`. `id_semester` hanya disimpan ke `siakad_tahun_akademik.id_feeder` jika cocok persis dengan `siakad_tahun_akademik.kode`. Periode baru tidak dibuat otomatis dan nama, kalender, serta status lokal tidak ditimpa. Sync melaporkan jumlah sumber, mapping, dan item yang dilewati; maksimum 100 halaman × 500 baris.
- Integrasi `siakad_dosen` menguji `GetListDosen` secara read-only dengan limit 1. Registry mendefinisikan count action `GetCountDosen` yang sudah diverifikasi pada Feeder kampus; sync dijalankan melalui `SyncPddiktiDosenJob` pada queue `default`. Worker meminta halaman `GetListDosen` dengan `limit=500`; homebase dan riwayat pendidikan difilter hanya untuk ID dosen pada halaman tersebut. Setiap halaman disimpan dalam satu transaksi dengan savepoint per dosen untuk isolasi baris gagal, lalu log/progres diperbarui setelah commit dan sebelum offset berikutnya. Batas maksimum 100 halaman; overflow/error upstream menandai job gagal. Jika count action gagal/tidak didukung, worker tetap memproses halaman 500 dan progres tidak menampilkan total atau persentase palsu. Proses mempertahankan perilaku pencocokan dosen serta dapat menyelaraskan SIMPEG, riwayat pendidikan, dan akun SSO aktif; review log pada `siakad_feeder_sync_logs`.
- Integrasi `siakad_kelas` menguji `GetListKelasKuliah` secara read-only dengan limit 1. Karena `GetCountKelasKuliahWs` timeout pada koneksi live, sync hanya membaca `GetListKelasKuliah` dengan `limit=500`, `order=id_kelas_kuliah`, dan offset deterministik sampai batch terakhir kurang dari 500. Progress indeterminate diperbarui setelah setiap commit. Request halaman diulang maksimal 2 kali (jeda 3 dan 10 detik) hanya bila terjadi timeout/kegagalan jaringan; respons `error_code` bukan 0 tidak diulang. Setiap batch disimpan sebelum request berikutnya; setiap row diisolasi dengan transaksi. Batas maksimum 100 batch (50.000 record); overflow/upstream error menandai job gagal.
- Setelah kelas selesai dibaca, worker mengambil `GetDosenPengajarKelasKuliah` dengan `limit=500`, offset deterministik dan batas 100 batch. `id_kelas_kuliah` dan `id_dosen` wajib cocok ke mapping kelas dan `siakad_dosen.id_feeder`; `id_registrasi_dosen` tidak dicocokkan ke `siakad_dosen_penugasan` dan hanya disimpan sebagai `registrasi_ids` pada `dosen_anggota_details`; `sks_substansi_total` menjadi SKS anggota; `kelas_ids` berisi Master Kelas yang diperoleh dari hasil pembacaan `GetListKelasKuliah` pada job yang sama. Assignment yang tidak terpetakan dilewati dengan alasan.
- Distribusi dibuat/diperbarui berdasarkan prodi, periode, mata kuliah, dan semester kurikulum. Detail anggota Feeder ditandai `source=pddikti`; anggota/SKS manual serta koordinator yang sudah ada dipertahankan. Koordinator tidak pernah dipilih otomatis dari urutan response Feeder; distribusi baru menyimpan koordinator null.
- Action count `GetCountDosenPengajarKelasKuliah` tercantum di manual tetapi belum diverifikasi dapat dipanggil pada koneksi live; karena itu progress assignment tidak menampilkan total atau persentase dan berhenti pada batch akhir kurang dari 500. Hasil mencakup counter distribution created/updated, assignment synced/skipped, dan maksimal 100 alasan skip.
- `id_prodi`, `id_semester`, dan `id_matkul` harus cocok unik dan aktif pada `id_feeder` milik `siakad_program_studi`, `siakad_tahun_akademik`, dan `siakad_mata_kuliah`. Mapping kosong, ambigu, soft-deleted, format label kelas tidak valid, dan konflik kunci lokal dilewati dengan alasan; maksimal 100 detail disimpan pada `skipped_items`.
- `id_kelas_kuliah` tidak disimpan ke `siakad_jadwal_kelas` (sebelumnya `siakad_kelas`); ia hanya ditahan di cache sementara (kedaluwarsa 2 jam) selama job berjalan agar fase dosen pengajar dapat memetakan kelas ke prodi, semester, mata kuliah, dan Master Kelas. Master Kelas dicari/dibuat berdasarkan prodi + label kelas + angkatan, lintas semester; `26A` menghasilkan angkatan 2026. Format label tidak dibatasi (maks. 20 karakter, spasi dirapikan, huruf besar); label tanpa awalan tahun dua digit + huruf (mis. `B`, `01`) menghasilkan angkatan `null` dan dicari dengan `tahun_angkatan IS NULL`, sehingga tetap satu Master Kelas per prodi + nama. `dosen_pa_id` Master Kelas baru selalu null.
- Sync tidak membuat atau mengubah `siakad_jadwal_kelas` karena tabel itu dipakai untuk penjadwalan. Counter `created`/`updated` pada fase kelas menghitung Master Kelas baru/yang sudah ada. Sync hanya menulis `siakad_master_kelas` (dan distribusi pada fase dosen); tidak mengisi `siakad_kelas_rombel`, pengampu, peserta, mahasiswa, KRS, atau nilai.
- `http_method` registry `GET` menjelaskan sumber integrasi; koneksi internal ke Neo Feeder tetap menggunakan POST dengan payload `act=GetListKurikulum`, token runtime, `limit`, dan `offset`.
- Kurikulum dengan UUID sumber yang sama diperbarui idempoten. Baris tanpa prodi tujuan yang memiliki ID Feeder atau tanpa tahun semester yang dapat dibaca dilewati; kurikulum tidak dihapus otomatis saat tidak lagi ada di respons sumber.
- PDDIKTI mengirim `id_matkul`, `id_kurikulum`, `id_prodi`, `kode_mata_kuliah`, `nama_mata_kuliah`, `semester`, `sks_mata_kuliah`, `sks_tatap_muka`, `sks_praktek`, dan `apakah_wajib`. ID mata kuliah disimpan pada `source_id`/`id_feeder`; `apakah_wajib = 1` dipetakan ke `wajib`, nilai lainnya ke `pilihan`.
- Pada mode Custom API, item wajib berisi `source_id`, `kurikulum_kode`, `kode_mk`, `nama`, `sks_teori`, `sks_praktik`, `total_sks`, `semester_anjuran`, `tipe`, dan `is_active`. `kategori` serta `jumlah_pertemuan` opsional. Nilai `tipe`: `wajib`, `pilihan`, `wajib_prodi`.
- Relasi prodi/kurikulum tak ditemukan atau ambigu, kode duplikat, dan konflik mapping dilewati dengan alasan di `skipped_items`. Sync idempoten, tidak menghapus data yang hilang dari sumber, dan menampilkan jumlah serta maksimal 100 detail skip.
- Data dicocokkan berdasarkan `source_id` yang disimpan pada `siakad_program_studi.source_id`; data lama tanpa mapping external memakai fallback `kode_prodi`. `source_kode_prodi` menyimpan kode terakhir dari sumber. Jika admin mengganti `kode_prodi` dari kode sumber tersebut, sync selanjutnya mempertahankan kode target manual sambil tetap memperbarui `source_kode_prodi` dan field sumber lainnya. Jika target masih mengikuti kode sumber, perubahan kode baru dari sumber tetap diterapkan. Status yang diedit manual juga dipertahankan saat sync.
- Jenjang dan akreditasi harus cocok dengan item aktif pada master referensi SIAKAD. Item tidak valid masuk ke `skipped_items` beserta alasan.
- `fakultas_id` baru tetap null jika fakultas tidak dikirim. Fakultas yang dikirim harus cocok dengan kode atau nama fakultas aktif; relasi fakultas existing tidak dihapus ketika sumber tidak mengirim fakultas.
- Program studi yang sudah soft-delete tidak dibuat ulang otomatis.
- Respons sukses memuat maksimal 100 rincian `skipped_items`; hitungan `skipped` tetap total keseluruhan.
- Sinkronisasi mahasiswa PDDIKTI memakai `GetCountMahasiswa` untuk total/progres, lalu `GetListMahasiswa` per batch 500 dan menyimpan setiap batch. Setelah daftar selesai, `GetCountBiodataMahasiswa` menghitung total biodata; `GetBiodataMahasiswa` diambil per batch 500.
- Setelah tiap batch 500 selesai, array batch dilepas dari memori. Cache token, lock, dan progres tidak dihapus agar koneksi efisien, sinkronisasi tetap eksklusif, dan progress bar tetap dapat dipolling.
- NIM sumber dipertahankan persis. Status `AKTIF` dipetakan ke `aktif` dan `Lulus` ke `lulus`; status lain seperti `Mutasi`, `Mengajukan pengunduran diri`, `Putus Studi`, dan `Dikeluarkan` menunggu persetujuan kamus status dan sementara dilewati.
- `id_periode` hanya diterima jika berbentuk `YYYY` diikuti digit semester; empat digit tahun menjadi `angkatan`. `id_registrasi_mahasiswa` disimpan pada `id_feeder_riwayat`, sedangkan UUID `id_mahasiswa` disimpan pada `id_feeder` dan `id_feeder_biodata`. **Registrasi majemuk:** satu orang dengan beberapa registrasi (mutasi lalu alih bentuk, NIM sama) tetap satu baris `siakad_mahasiswa`, sedangkan seluruh `id_registrasi_mahasiswa` disimpan di `siakad_mahasiswa_registrasi` (jumlahnya pada `registrations_synced`). Prodi, angkatan, status, dan `id_feeder_riwayat` mengikuti registrasi dengan `id_periode` terbesar, apa pun urutan baris Feeder. Hanya registrasi yang sama berulang yang dilewati sebagai duplikat. Sync KRS dan nilai memetakan setiap registrasi ke mahasiswa yang sama lewat tabel ini; jalankan ulang sync mahasiswa sebelum KRS/nilai agar registrasi tambahan tersimpan.
- `preview: true` mengembalikan jumlah kandidat create/update/skip tanpa menulis tabel mahasiswa dan tanpa meminta biodata. Preview tidak mengunci snapshot; sync berikutnya membaca ulang sumber dan menghitung ulang hasil.
- Sync tidak membuat atau mengubah akun `core_users`, role, password, atau email login. Field biodata sumber kosong tidak menimpa field lokal. Record tidak dihapus ketika absen dari respons sumber.
- **Mode Custom API SIAKAD Legacy (`/api/v1/siakad/kelas`, `/api/v1/siakad/krs`, `/api/v1/siakad/nilai`, `/api/v1/siakad/khs`)**:
  - `siakad_kelas` (`source_type=custom_api`): menyinkronkan `siakad_jadwal_kelas` (termasuk `hari`, `jam_mulai`, `jam_selesai`, `ruangan_id` opsional dari `sinapra_ruangan`), `siakad_dosen_pengampu` (pencocokan dosen deterministik via `id_feeder`/`source_id`/`nidn` tanpa membuat record dosen baru secara implisit), dan keterkaitan rombel `siakad_master_kelas` secara deterministik (`nama_kelas` + `tahun_angkatan` eksplisit) tanpa membuat atau menebak entitas master secara implisit. Melewatkan baris bila `nama_kelas` sumber kosong.
  - `siakad_krs` (`source_type=custom_api`): menyinkronkan `siakad_krs` dan `siakad_krs_detail` serta mengaitkan `kelas_id` ke `siakad_jadwal_kelas` bila kelas ditemukan, lalu menghitung ulang `total_sks_diambil` disertai audit log.
  - `siakad_nilai` (`source_type=custom_api`): menyinkronkan `siakad_nilai_mahasiswa` (menandai `sumber = 'legacy'`, mempertahankan nilai `sumber = 'lokal'`, melewatkan nilai huruf kosong/`T`), menghitung ulang KHS per pasangan secara transaksional dengan `lockForUpdate()` (kegagalan dicatat pada `failed` dan `skip_reasons['khs_recalc_failed']`), serta melaporkan jumlah `khs_recalculated`.
  - `siakad_khs` (`source_type=custom_api`): menyinkronkan rekap `siakad_khs` (`ips`, `total_sks_semester`, `ipk`, `sks_kumulatif`) sambil mempertahankan baris dengan `is_locked = true`.
- **Mode SISTER Web Service 1.0 (`simpeg_sister_sdm`, `source_type=sister`)**:
  - Mengirim otorisasi `POST /authorize` (`{id_pengguna, username, password}`) dengan header `User-Agent` wajib dan cache JWT 50 menit (refresh otomatis bila `401`).
  - Uji koneksi (`POST /api/api-integrations/{id}/test`) memanggil `POST /authorize`, `GET /referensi/profil_pt`, dan `GET /referensi/sdm` secara read-only serta mengembalikan `kode_perguruan_tinggi`, `nama_perguruan_tinggi`, `role`, dan `sdm_count`.
  - Sinkronisasi (`POST /api/api-integrations/{id}/sync` serta command `php artisan simpeg:sync-sister-sdm [--dry-run]`) memanggil `GET /referensi/sdm` dan melakukan pencocokan ketat ke `simpeg_pegawai` (prioritas 1: `nidn` unik tanpa konflik `nuptk` + kesamaan nama ter-normalisasi; prioritas 2: `nuptk` unik tanpa konflik `nidn` + kesamaan nama ter-normalisasi). Baris konflik/tidak cocok dilewati tanpa menimpa data, dan baris identik dilewati secara idempoten (`skipped_items` memprioritaskan temuan konflik/tidak cocok maks. 100 entri). Mendukung `preview: true` (read-only).
  - Catatan endpoint SDM & detail error: `GET /referensi/profil_pt` dan `/referensi/sdm` mengembalikan `401` bila kredensial ditolak atau `502` bila server SISTER tidak dapat dijangkau.
  - Metadata otorisasi dan dispatch (`required_permission` dan `sync_handler`) disimpan pada kolom registry `iam_api_integrations` yang hanya diisi idempoten oleh `IamApiIntegrationSeeder` (tidak masuk `$fillable` dan tidak dapat diubah lewat request API). Eksekusi memeriksa `iam.api_integration.manage` serta `required_permission` (`siakad.feeder.manage`), melempar `AuthorizationException` (HTTP `403`) bila permission kosong/tidak terpenuhi.
  - Seluruh mode Custom API SIAKAD mendukung skema autentikasi eksplisit `bearer` (`Authorization: Bearer <token>`) atau `header_key` (`X-API-KEY: <token>`), pagination berbatas (`per_page` 1–100, `max_pages` 1–500 terpusat pada konstanta service), resolusi master deterministik (tanpa tebak nama teks bebas maupun menimpa nilai lokal dengan `0` untuk field yang absen), mode `preview` (`read_only`) yang mengevaluasi perubahan sebenarnya tanpa penulisan DB, sinkronisasi idempoten yang melewatkan baris identik (`skipped_items` aman tanpa PII + `skip_reasons['unchanged']`), pencatatan audit log terunified modul `SIAKAD` melalui `AuditLogService` (perbedaan perubahan aktual via `getChanges()` dan baseline `oldValues`), pelaporan `failed` (mengembalikan HTTP `500` bila seluruh baris sumber gagal dipersist), eksekusi transaksional per halaman dengan savepoint per baris, serta pemetaan HTTP `400`/`404` untuk kesalahan konfigurasi/permintaan dan `502` untuk kegagalan upstream.

### Contoh Respons dengan Baris Dilewati

```json
{
    "status": "success",
    "message": "Sinkronisasi berhasil dijalankan.",
    "data": {
        "source_total": 1,
        "created": 0,
        "updated": 0,
        "skipped": 1,
        "skipped_items": [
            {
                "source_id": 12,
                "kode_prodi": "TI-D3",
                "row": 1,
                "reason": "Kode jenjang tidak tersedia pada master referensi SIAKAD."
            }
        ]
    }
}
```
### Response Error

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
    "message": "This action is unauthorized."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data integrasi API tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "URL API belum dikonfigurasi."
}
```

**502 Bad Gateway**
```json
{
    "status": "error",
    "message": "Tidak dapat terhubung ke API sumber."
}
```

---

## Sync Master OBE via Custom API: Rumpun Mata Kuliah

> **Integrasi**: `siakad_obe_rumpun_mk` (module `siakad`, `source_type=custom_api`, handler `syncRumpunMk`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.**

Sistem ini memanggil `GET {url_api}?page=N&per_page=M` dengan `Authorization: Bearer {token}` (atau `X-API-KEY` bila `auth_type=header_key`).

### Respons yang diharapkan dari sumber

```json
{
    "data": [
        {
            "source_id": "RMK-0001",
            "kode_rumpun": "RMK-SE",
            "nama_rumpun": "Rekayasa Perangkat Lunak",
            "kode_prodi": "58302",
            "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
            "nidn_koordinator": "0011223344",
            "deskripsi": "Rumpun bidang RPL",
            "is_active": true
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 3 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Ya bila `kode_rumpun` kosong | ID stabil di sumber, maks 100, disimpan ke `siakad_rumpun_mk.source_id` (unik) |
| `kode_rumpun` | Ya untuk rumpun baru | Maks 50, unik global |
| `nama_rumpun` | Ya | Maks 150 |
| `kode_prodi` | Tidak | Cocok `kode_prodi`/`kode_prodi_dikti`; dicoba lebih dulu. Kode yang cocok ke lebih dari satu prodi dianggap ambigu |
| `id_feeder_prodi` | Tidak | UUID Neo Feeder prodi (`siakad_program_studi.id_feeder`). **Fallback** bila `kode_prodi` tidak ditemukan/ambigu. Kedua field kosong = rumpun global; salah satu terisi tapi tidak ada yang cocok = baris dilewati |
| `nidn_koordinator` | Tidak | Tidak ditemukan = diabaikan (koordinator lama dipertahankan) + peringatan. Dikirim `null` = dikosongkan. Tidak dikirim = tidak diubah |
| `deskripsi`, `is_active` | Tidak | Hanya diubah bila key dikirim |

### Aturan upsert
1. Cocokkan `source_id`; bila tidak ada, cocokkan `kode_rumpun`.
2. Baris manual dengan `kode_rumpun` sama **diadopsi** (diberi `source_id`).
3. `kode_rumpun` milik rumpun dengan `source_id` berbeda = dilewati (`kode_bentrok`).
4. Rumpun yang sudah dihapus (soft delete) di sistem ini tidak dipulihkan (`dihapus_lokal`).
5. Tidak ada penghapusan: rumpun yang hilang dari sumber tidak dihapus lokal.

### Respons sync (semua sync master OBE berjalan di queue worker)

Impor berat tidak dijalankan di request HTTP. `POST /sync` hanya memvalidasi, memeriksa permission, mengunci integrasi, lalu mengantrekan `SyncObeCustomApiJob` (queue `default`) dan membalas `202 Accepted`:

```json
{
    "status": "success",
    "message": "Sinkronisasi OBE dijadwalkan. Progres diperbarui selama proses berjalan.",
    "data": { "progress_id": "6f1c0c1e-5b1f-4d44-9f5e-0a3b7d1c2e11" }
}
```

Progres dibaca lewat `GET /api/admin/api-integrations/student-sync-progress/{progress_id}` (hanya peminta atau superadmin). `data.status`: `queued` → `processing` → `completed` | `failed`; `processed` bertambah per halaman sumber (total tidak diketahui, indeterminate). Saat `completed`, `data.result` berisi ringkasan:

```json
{
    "status": "completed", "phase": "completed", "progress": 100,
    "result": {
        "preview": false, "read_only": false, "source_total": 12,
        "created": 8, "updated": 2, "skipped": 2, "failed": 0, "pages": 1,
        "skip_reasons": { "tidak_berubah": 1, "prodi_tidak_ditemukan": 1, "peringatan_koordinator_tidak_ditemukan": 1 },
        "skipped_items": [ { "reason": "kode_prodi 'X' tidak ditemukan atau ambigu." } ]
    }
}
```

Kode error saat mengantrekan: `400` (integrasi nonaktif, URL/token/skema auth belum sah, handler/permission tidak sah), `403` (tanpa permission), `409` (sync integrasi yang sama sedang berjalan; lock per integrasi 1 jam), `422` (parameter tidak valid), `503` (`QUEUE_CONNECTION=sync` atau gagal dijadwalkan). Kegagalan di worker (sumber error/timeout, atau seluruh baris gagal disimpan) menandai progres `failed` dengan pesan umum tanpa detail upstream dan `last_status=failed`. Lock selalu dilepas pada semua jalur terminal. `preview=true` ikut berjalan di queue, tidak menulis target, dan tidak mengubah `last_status`/`last_synced_at`. Sukses non-preview mengubah `last_status=success`. Jalankan worker queue `default` agar status bergerak dari `queued`.

Alasan skip: `nama_kosong`, `identitas_kosong`, `kode_kosong`, `terlalu_panjang`, `invalid_row`, `row_failed`, `prodi_tidak_ditemukan`, `tidak_berubah`, dan alasan khusus tiap master.

### Prompt API Sumber (`source_prompt`)

Setiap integrasi custom API dapat membawa prompt serah-terima untuk tim sistem sumber. Prompt dimiliki sistem: disimpan di kolom `iam_api_integrations.source_prompt`, diisi oleh `IamApiIntegrationSeeder` (dibangun dari `expected_schema`), dan tidak dapat diubah lewat request API. `GET /api/admin/api-integrations` dan `GET /api/admin/api-integrations/{id}` mengembalikan field `source_prompt` (string atau `null`); menu "Salin Prompt API Sumber" di UI memakainya. Menjalankan ulang seeder memperbarui prompt tanpa menimpa URL/token/auth yang diatur admin.

---

## Sync Master OBE via Custom API: Jenis CPL (SN-DIKTI)

> **Integrasi**: `siakad_obe_jenis_cpl` (module `siakad`, `source_type=custom_api`, handler `syncJenisCpl`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.** Target tabel `siakad_jenis_cpl` (kolom baru `source_id`, string 100, unik).

Jenis CPL mewakili aspek CPL menurut SN-DIKTI: Sikap, Pengetahuan, Keterampilan Umum, Keterampilan Khusus. Kode yang disarankan sama dengan master `kategori_cpl`: `sikap`, `pengetahuan`, `keterampilan_umum`, `keterampilan_khusus`.

Sistem ini memanggil `GET {url_api}?page=N&per_page=M` dengan `Authorization: Bearer {token}` (atau `X-API-KEY` bila `auth_type=header_key`).

### Respons yang diharapkan dari sumber

```json
{
    "data": [
        {
            "source_id": "JCPL-0001",
            "kode_jenis": "keterampilan_khusus",
            "nama_jenis": "Keterampilan Khusus (KK)",
            "kode_prodi": "58302",
            "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
            "urutan": 4,
            "deskripsi": "Kemampuan kerja khusus sesuai bidang keilmuan program studi",
            "is_active": true
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 1 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Ya bila `kode_jenis` kosong | ID stabil di sumber, maks 100, disimpan ke `siakad_jenis_cpl.source_id` (unik) |
| `kode_jenis` | Ya untuk jenis baru | Maks 50, **unik global** (aspek yang sama untuk beberapa prodi harus berkode berbeda, mis. `sikap-58302`) |
| `nama_jenis` | Ya | Maks 150 |
| `kode_prodi` | Tidak | Cocok `kode_prodi`/`kode_prodi_dikti`; dicoba lebih dulu. Kode yang cocok ke lebih dari satu prodi dianggap ambigu |
| `id_feeder_prodi` | Tidak | UUID Neo Feeder prodi. **Fallback** bila `kode_prodi` tidak ditemukan/ambigu. Kedua field kosong = jenis global; salah satu terisi tapi tidak ada yang cocok = baris dilewati |
| `urutan` | Tidak | Bilangan bulat ≥ 0. Tidak valid = baris dilewati (`urutan_tidak_valid`). Tidak dikirim = tidak diubah (baris baru memakai default 1) |
| `deskripsi`, `is_active` | Tidak | Hanya diubah bila key dikirim |

### Aturan upsert
Sama dengan Rumpun MK: cocokkan `source_id`, lalu `kode_jenis`; baris manual berkode sama diadopsi (diberi `source_id`); kode milik jenis dengan `source_id` lain dilewati (`kode_bentrok`); jenis yang dihapus lokal tidak dipulihkan (`dihapus_lokal`); tidak ada penghapusan otomatis.

### Respons sync
Bentuk sama dengan Rumpun MK (`source_total`, `created`, `updated`, `skipped`, `failed`, `pages`, `skip_reasons`, `skipped_items`). Alasan khusus: `urutan_tidak_valid`. Alasan lain: `nama_kosong`, `identitas_kosong`, `kode_kosong`, `terlalu_panjang`, `invalid_row`, `row_failed`, `prodi_tidak_ditemukan`, `tidak_berubah`.

Prompt serah-terima untuk tim sumber tersedia di menu "Salin Prompt API Sumber" (`source_prompt` dari seeder).

---

## Sync Master OBE via Custom API: Profil Lulusan (PL)

> **Integrasi**: `siakad_obe_profil_lulusan` (module `siakad`, `source_type=custom_api`, handler `syncProfilLulusan`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.** Target tabel `siakad_profil_lulusan` (kolom baru `source_id`, string 100, unik).

Sistem ini memanggil `GET {url_api}?page=N&per_page=M` dengan Bearer atau `X-API-KEY`. Relasi PL ke CPL tidak termasuk payload ini.

```json
{
    "data": [
        {
            "source_id": "PL-SRC-0001",
            "kode_pl": "PL-01",
            "nama": "Pengembang Perangkat Lunak",
            "kode_prodi": "58302",
            "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
            "kode_kurikulum": "K2024",
            "deskripsi": "Lulusan mampu merancang, membangun, dan memelihara perangkat lunak.",
            "urutan": 1
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 1 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Ya bila `kode_pl` kosong | ID stabil di sumber, maks 100, unik |
| `kode_pl` | Ya untuk PL baru | Maks 50, **unik per program studi** (kode yang sama di prodi berbeda diperbolehkan) |
| `nama` | Ya | Maks 255 |
| `kode_prodi` / `id_feeder_prodi` | **Salah satu wajib** | `kode_prodi` dicoba dulu, lalu fallback `id_feeder_prodi` (UUID Feeder). Kosong = `prodi_kosong`; tidak cocok/ambigu = `prodi_tidak_ditemukan` |
| `kode_kurikulum` / `id_feeder_kurikulum` | Tidak | `kode_kurikulum` (= `siakad_kurikulum.kode`, mis. `PDDIKTI-<UUID>`) dicoba dulu, fallback `id_feeder_kurikulum` (UUID Feeder = `siakad_kurikulum.id_feeder`), keduanya pada prodi yang sama; terisi tapi tidak ditemukan/ambigu = `kurikulum_tidak_ditemukan`. Hanya diubah bila salah satu key dikirim |
| `deskripsi` | Tidak | Kolom NOT NULL: PL baru tanpa deskripsi disimpan sebagai string kosong; hanya diubah bila key dikirim |
| `urutan` | Tidak | Bilangan bulat ≥ 0, selain itu `urutan_tidak_valid`; tidak dikirim = tidak diubah (baru: 1) |

Aturan upsert: cocokkan `source_id`, lalu (prodi, `kode_pl`); baris manual berkode sama diadopsi; kode milik PL dengan `source_id` lain dilewati (`kode_bentrok`); PL yang dihapus lokal tidak dipulihkan (`dihapus_lokal`); tidak ada penghapusan otomatis. Bentuk respons sama dengan Rumpun MK. Prompt serah-terima: menu "Salin Prompt API Sumber" (`source_prompt` dari seeder).

---

## Sync Master OBE via Custom API: Profesi / Prospek Karir

> **Integrasi**: `siakad_obe_profesi_karir` (module `siakad`, `source_type=custom_api`, handler `syncProfesiKarir`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.** Target tabel `siakad_profesi_karir` (kolom baru `source_id`, string 100, unik).

```json
{
    "data": [
        {
            "source_id": "PRF-0001",
            "nama": "Apoteker Asisten",
            "kode_prodi": "58302",
            "id_feeder_prodi": "928ebf72-1544-4df2-8751-dfa52c71c8af",
            "sumber": "Tracer study 2025",
            "is_active": true
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 1 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Disarankan | ID stabil di sumber, maks 100, unik. Tanpanya pencocokan memakai nama |
| `nama` | Ya | Maks 255 |
| `kode_prodi` / `id_feeder_prodi` | Tidak | `kode_prodi` dulu, fallback `id_feeder_prodi`. Kedua kosong = profesi global (prodi null); terisi tapi tidak cocok/ambigu = `prodi_tidak_ditemukan` |
| `sumber` | Tidak | Maks 255; hanya diubah bila key dikirim |
| `is_active` | Tidak | Boolean; hanya diubah bila key dikirim |

**Aturan upsert (tabel tidak punya kode)**: cocokkan `source_id`; bila tidak ada, cocokkan `nama` tanpa beda huruf besar/kecil pada prodi yang sama (global hanya cocok dengan global). Baris manual yang cocok diadopsi (diberi `source_id`, nama mengikuti sumber). Lebih dari satu kandidat bernama sama = `nama_ambigu` (dilewati); nama milik profesi dengan `source_id` lain = `nama_bentrok`; yang dihapus lokal = `dihapus_lokal`. Tidak ada penghapusan otomatis. Bentuk respons sama dengan Rumpun MK. Prompt serah-terima: menu "Salin Prompt API Sumber" (`source_prompt` dari seeder).

---

## Sync Master OBE via Custom API: Perumusan CPL Prodi

> **Integrasi**: `siakad_obe_cpl` (module `siakad`, `source_type=custom_api`, handler `syncCpl`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.** Target tabel `siakad_cpl` (kolom baru `source_id`, string 100, unik). Urutan sync yang disarankan: Jenis CPL dan kurikulum (sync PDDikti) lebih dulu, baru CPL.

```json
{
    "data": [
        {
            "source_id": "CPL-SRC-0001",
            "kode_cpl": "CPL-01",
            "kode_prodi": "58302",
            "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
            "kategori": "keterampilan_khusus",
            "deskripsi": "Mampu merancang dan membangun aplikasi perangkat lunak.",
            "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
            "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f",
            "kode_jenis": "keterampilan_khusus",
            "jenis_list": [],
            "is_active": true
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 1 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Ya bila `kode_cpl` kosong | ID stabil di sumber, maks 100, unik |
| `kode_cpl` | Ya untuk CPL baru | Maks 50, **unik per program studi** |
| `kode_prodi` / `id_feeder_prodi` | **Salah satu wajib** | `kode_prodi` dulu, fallback `id_feeder_prodi`. Kosong = `prodi_kosong`; tidak cocok/ambigu = `prodi_tidak_ditemukan` |
| `kategori` | Ya untuk CPL baru | Harus terdaftar aktif di master referensi `kategori_cpl` (sikap, pengetahuan, keterampilan_umum, keterampilan_khusus); selain itu `kategori_tidak_valid` |
| `deskripsi` | Ya untuk CPL baru | Bila dikirim tidak boleh kosong (`deskripsi_kosong`) |
| `kode_kurikulum` / `id_feeder_kurikulum` | Tidak | Sama seperti Profil Lulusan |
| `kode_jenis` | Tidak | Cocok `siakad_jenis_cpl.kode_jenis`; tidak ditemukan = `jenis_cpl_tidak_ditemukan` |
| `jenis_list` | Tidak | Array string maks 50 karakter/item; selain itu `jenis_list_tidak_valid` |
| `is_active` | Tidak | Boolean |

Field opsional yang tidak dikirim tidak mengubah data lokal. Aturan upsert sama dengan Profil Lulusan (`source_id`, lalu prodi + `kode_cpl`; adopsi baris manual; `kode_bentrok`; `dihapus_lokal`; tanpa penghapusan otomatis). Relasi CPL ke Profil Lulusan, Bahan Kajian, dan CPMK tidak termasuk payload ini. Prompt serah-terima: menu "Salin Prompt API Sumber".

---

## Sync Master OBE via Custom API: Pemetaan CPL - Profil Lulusan (CPL-PL)

> **Integrasi**: `siakad_obe_pemetaan_cpl_pl` (module `siakad`, `source_type=custom_api`, handler `syncPemetaanCplPl`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500)
> **Kontrak ditetapkan oleh sistem ini; sistem sumber yang menyesuaikan.** Target pivot `siakad_profil_lulusan_cpl`. Tidak ada perubahan skema DB. Profil Lulusan dan CPL harus sudah disinkronkan lebih dulu.

**Satu baris = satu tautan** (pasangan PL dan CPL).

```json
{
    "data": [
        {
            "pl_source_id": "PL-SRC-0001",
            "kode_pl": "PL-01",
            "cpl_source_id": "CPL-SRC-0003",
            "kode_cpl": "CPL-03",
            "kode_prodi": "58302",
            "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7"
        }
    ],
    "pagination": { "current_page": 1, "total_pages": 1 }
}
```

| Field | Wajib | Aturan |
|---|---|---|
| `pl_source_id` / `kode_pl` | Salah satu | `pl_source_id` diprioritaskan; `kode_pl` unik per prodi. Kosong keduanya = `pl_identitas_kosong` |
| `cpl_source_id` / `kode_cpl` | Salah satu | Sama; kosong keduanya = `cpl_identitas_kosong` |
| `kode_prodi` / `id_feeder_prodi` | Wajib bila salah satu sisi hanya memakai kode | `kode_prodi` dulu, fallback `id_feeder_prodi`. Kosong = `prodi_kosong`; terisi tapi tidak cocok/ambigu = `prodi_tidak_ditemukan` |

**Aturan**: PL atau CPL yang tidak ditemukan atau sudah dihapus dilewati (`pl_tidak_ditemukan`, `cpl_tidak_ditemukan`); PL dan CPL dari prodi berbeda dilewati (`beda_prodi`). Tautan baru dihitung `created`; tautan yang sudah ada dilewati sebagai `tidak_berubah`. **Hanya menambah**: tautan yang hilang dari respons tidak dilepas. Bentuk respons sama dengan Rumpun MK. Prompt serah-terima: menu "Salin Prompt API Sumber" (`source_prompt` dari seeder).

---

## Kolom `display_module` (badge modul)

Field read-only `display_module` (nullable, maks 50) pada data integrasi menunjuk kode modul di Master Modul (`core_modules.code`) untuk badge di UI bila berbeda dari `module` induk. Seeder mengisinya `obe` untuk semua integrasi master OBE (`siakad_obe_*`); integrasi lain `null`. Tidak dapat diubah lewat request API (diisi seeder). Warna badge diambil frontend dari `primary_color` modul tersebut; modul `obe` didaftarkan oleh `ModuleSeeder`.

---

## Sync Master OBE via Custom API: Perumusan Bahan Kajian

> **Integrasi**: `siakad_obe_bahan_kajian` (module `siakad`, `source_type=custom_api`, handler `syncBahanKajian`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync` (opsional body: `preview`, `per_page` ≤ 100, `max_pages` ≤ 500). Berjalan di queue: `202` + `progress_id`, sama seperti sync master OBE lain.
> **Kontrak ditetapkan oleh sistem ini.** Target tabel `siakad_bahan_kajian` (kolom baru `source_id`, string 100, unik).

Sumber menyediakan `GET {url_api}?page=N&per_page=M` → `{ "data": [...], "pagination": { "current_page": 1, "total_pages": 1 } }`.

| Field | Wajib | Aturan |
|---|---|---|
| `source_id` | Ya bila `kode_bk` kosong | ID stabil di sumber, maks 100 |
| `kode_bk` | Ya untuk data baru | Maks 50, unik per prodi |
| `nama_bk` | Ya | Maks 255 |
| `kode_prodi` / `id_feeder_prodi` | Salah satu wajib | `kode_prodi` dicoba dulu, UUID Feeder sebagai fallback |
| `kode_kurikulum` / `id_feeder_kurikulum` | Tidak | Harus di prodi yang sama; terisi tapi tak ditemukan = baris dilewati |
| `nidn_koordinator` | Tidak | Tak ditemukan = diabaikan (koordinator lama dipertahankan) + peringatan; `null` = dikosongkan; tak dikirim = tidak diubah |
| `deskripsi` | Tidak | Hanya diubah bila dikirim |

Upsert: `source_id`, lalu `kode_bk` dalam prodi yang sama (data manual diadopsi). Data yang sudah dihapus tidak dipulihkan; tidak ada penghapusan otomatis. Relasi BK ke CPL dan Mata Kuliah tidak termasuk.

Alasan skip: `identitas_kosong`, `nama_kosong`, `terlalu_panjang`, `prodi_kosong`, `prodi_tidak_ditemukan`, `kurikulum_tidak_ditemukan`, `kode_kosong`, `kode_bentrok`, `dihapus_lokal`, `tidak_berubah`; peringatan `peringatan_koordinator_tidak_ditemukan`.

---

## Sync Master OBE via Custom API: Pemetaan CPL - Bahan Kajian

> **Integrasi**: `siakad_obe_pemetaan_cpl_bk` (handler `syncPemetaanCplBk`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync`, berjalan di queue (`202` + `progress_id`). Target pivot `siakad_cpl_bahan_kajian`.

Satu baris = satu tautan: `{ "bk_source_id", "kode_bk", "cpl_source_id", "kode_cpl", "kode_prodi", "id_feeder_prodi" }`, dalam `data[]` + `pagination`.

- Tiap sisi butuh minimal satu pengenal. `*_source_id` diprioritaskan; bila dikirim tetapi tidak ditemukan, baris dilewati (tidak jatuh ke kode).
- `kode_prodi`/`id_feeder_prodi` wajib bila salah satu sisi hanya memakai kode.
- BK dan CPL harus satu prodi dan sudah disinkronkan lebih dulu.
- Hanya menambah tautan; tidak pernah melepas.

Alasan skip: `bk_identitas_kosong`, `cpl_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `bk_tidak_ditemukan`, `cpl_tidak_ditemukan`, `beda_prodi`, `tidak_berubah`.

---

## Sync Master OBE via Custom API: Pemetaan Bahan Kajian - Mata Kuliah

> **Integrasi**: `siakad_obe_pemetaan_bk_mk` (handler `syncPemetaanBkMk`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync`, berjalan di queue (`202` + `progress_id`). Target pivot `siakad_mata_kuliah_bahan_kajian`.

Satu baris = satu tautan: `{ "bk_source_id", "kode_bk", "id_feeder_mk", "kode_mk", "kode_prodi", "id_feeder_prodi", "kode_kurikulum", "id_feeder_kurikulum" }`, dalam `data[]` + `pagination`.

- BK: `bk_source_id` diprioritaskan; `kode_bk` butuh `kode_prodi`/`id_feeder_prodi`.
- MK: `id_feeder_mk` diprioritaskan (tidak ditemukan = dilewati). `kode_mk` dicari dalam kurikulum dari baris, atau kurikulum milik BK.
- BK dan MK harus satu prodi dan satu kurikulum.
- Hanya menambah tautan; tidak pernah melepas.

Alasan skip: `bk_identitas_kosong`, `mk_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `kurikulum_tidak_ditemukan`, `kurikulum_kosong`, `bk_tidak_ditemukan`, `mk_tidak_ditemukan`, `beda_prodi`, `beda_kurikulum`, `tidak_berubah`.

---

## Sync Master OBE via Custom API: Pemetaan CPL - Mata Kuliah

> **Integrasi**: `siakad_obe_pemetaan_cpl_mk` (handler `syncPemetaanCplMk`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync`, berjalan di queue (`202` + `progress_id`). Target pivot `siakad_mata_kuliah_cpl`.

Satu baris = satu tautan: `{ "cpl_source_id", "kode_cpl", "id_feeder_mk", "kode_mk", "kode_prodi", "id_feeder_prodi", "kode_kurikulum", "id_feeder_kurikulum" }`, dalam `data[]` + `pagination`.

- CPL: `cpl_source_id` diprioritaskan; `kode_cpl` butuh `kode_prodi`/`id_feeder_prodi`.
- MK: aturan sama dengan Pemetaan BK-MK.
- CPL dan MK harus satu prodi, dan satu kurikulum bila CPL terikat kurikulum.
- Hanya menambah tautan. Tautan yang dilepas manual di matriks akan ditambahkan lagi bila sumber masih mengirimnya.

Alasan skip: `cpl_identitas_kosong`, `mk_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `kurikulum_tidak_ditemukan`, `kurikulum_kosong`, `cpl_tidak_ditemukan`, `mk_tidak_ditemukan`, `beda_prodi`, `beda_kurikulum`, `tidak_berubah`.

---

## Prasyarat Sync Master OBE

`GET /api/admin/api-integrations/{id}/prerequisites` (permission `iam.api_integration.read`) mengembalikan daftar `{ key, name, required, ready, running, data_count, last_status, last_synced_at }`; integrasi non-OBE mengembalikan array kosong.

`POST /sync` (bukan pratinjau) membalas `422` bila ada prasyarat **wajib** yang belum `ready` (data tujuan kosong, atau sync prasyarat sedang berjalan kurang dari 1 jam).

| Sync | Wajib | Anjuran |
|---|---|---|
| Rumpun MK | - | Program Studi, Dosen |
| Jenis CPL, Profesi | - | Program Studi |
| Profil Lulusan | Program Studi | Kurikulum |
| CPL | Program Studi | Kurikulum, Jenis CPL |
| Bahan Kajian | Program Studi | Kurikulum, Dosen |
| Pemetaan CPL-PL | Profil Lulusan, CPL | - |
| Pemetaan CPL-BK | CPL, Bahan Kajian | - |
| Pemetaan BK-MK | Bahan Kajian, Mata Kuliah | - |
| Pemetaan CPL-MK | CPL, Mata Kuliah | - |
| Rumusan CPMK | CPL, Kurikulum | - |
| Pemetaan CPL-CPMK-MK | Rumusan CPMK, Mata Kuliah | - |
| Lima Referensi RPS | - | Program Studi |
| Kelola Dokumen RPS | Mata Kuliah | CPL, Dosen, Bentuk, Metode, Komponen |

"Terpenuhi" dinilai dari isi tabel tujuan (termasuk data manual), tidak per program studi.

### `GET /api/admin/api-integrations/{id}/prerequisites`

Request headers: `Authorization: Bearer <access_token>`, `Accept: application/json`. Tanpa query parameter dan request body; tidak dipaginasi. Hanya membaca, tidak menulis apa pun.

**200 OK**

```json
{
    "status": "success",
    "message": "Prasyarat sinkronisasi berhasil diambil.",
    "data": [
        {
            "key": "siakad_obe_cpl",
            "name": "Sinkronisasi Perumusan CPL Prodi OBE",
            "required": true,
            "ready": true,
            "running": false,
            "data_count": 85,
            "last_status": "success",
            "last_synced_at": "2026-12-14T02:00:00.000000Z"
        },
        {
            "key": "siakad_obe_bahan_kajian",
            "name": "Sinkronisasi Perumusan Bahan Kajian OBE",
            "required": true,
            "ready": false,
            "running": false,
            "data_count": 0,
            "last_status": null,
            "last_synced_at": null
        }
    ]
}
```

Integrasi tanpa aturan prasyarat membalas `"data": []`.

**401 Unauthorized** (token tidak ada/kedaluwarsa)

```json
{ "message": "Unauthenticated." }
```

**403 Forbidden** (tanpa `iam.api_integration.read`)

```json
{ "message": "This action is unauthorized." }
```

**404 Not Found** (id integrasi tidak ada)

```json
{ "message": "No query results for model [App\\Models\\IamApiIntegration] 999" }
```

### `POST /api/admin/api-integrations/{id}/sync` saat prasyarat wajib belum terpenuhi

**422 Unprocessable Content** (tidak ada job yang diantrekan)

```json
{
    "status": "error",
    "message": "Sinkronisasi belum bisa dijalankan. Selesaikan dulu: Sinkronisasi Perumusan Bahan Kajian OBE (data masih kosong)."
}
```

---

## Sync Master OBE via Custom API: Rumusan CPMK

> **Integrasi**: `siakad_obe_cpmk` (handler `syncCpmkProdi`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync`, berjalan di queue (`202` + `progress_id`). Target `siakad_cpmk_prodi` (kolom baru `source_id`, string 100, unik).

`data[]` + `pagination`; tiap baris `{ "source_id", "kode_cpmk", "deskripsi", "cpl_source_id", "kode_cpl", "kode_prodi", "id_feeder_prodi", "kode_kurikulum", "id_feeder_kurikulum" }`.

- Satu CPMK = satu kurikulum + satu CPL. CPMK sama dengan CPL berbeda dalam satu run: hanya baris pertama dipakai (`cpl_ganda`).
- Kurikulum dari baris atau dari CPL; tidak boleh bertentangan dan tidak dipindahkan setelah dibuat.
- Upsert: `source_id`, lalu `kode_cpmk` dalam kurikulum yang sama. Data terhapus tidak dipulihkan.

Alasan skip: `identitas_kosong`, `terlalu_panjang`, `cpl_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `cpl_tidak_ditemukan`, `kurikulum_tidak_ditemukan`, `kurikulum_kosong`, `beda_kurikulum`, `kurikulum_berubah`, `cpl_ganda`, `deskripsi_kosong`, `kode_kosong`, `kode_bentrok`, `dihapus_lokal`, `tidak_berubah`.

---

## Sync Master OBE via Custom API: Pemetaan CPL-CPMK-MK

> **Integrasi**: `siakad_obe_pemetaan_cpmk_mk` (handler `syncPemetaanCpmkMk`, permission `siakad.kurikulum.manage`)
> **Pemicu**: `POST /api/admin/api-integrations/{id}/sync`, queue (`202` + `progress_id`). Target pivot `siakad_cpmk_prodi_mata_kuliah`.

`data[]` + `pagination`; tiap baris `{ "cpmk_source_id", "kode_cpmk", "cpl_source_id", "id_feeder_mk", "kode_mk", "kode_prodi", "id_feeder_prodi", "kode_kurikulum", "id_feeder_kurikulum" }`.

- CPL melekat pada CPMK; `cpl_source_id` hanya pemeriksaan silang.
- MK harus satu prodi dan kurikulum dengan CPMK. Hanya menambah tautan, idempoten.

Alasan skip: `cpmk_identitas_kosong`, `mk_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `cpmk_tidak_ditemukan`, `beda_prodi`, `cpl_tidak_sesuai`, `mk_tidak_ditemukan` (serta alasan resolusi MK yang sama dengan BK-MK), `tidak_berubah`.

---

## Sync Master OBE via Custom API: Referensi RPS

| Integrasi | Handler | `tipe` |
|---|---|---|
| `siakad_obe_rps_jenis_pembelajaran` | `syncRpsJenisPembelajaran` | jenis_pembelajaran |
| `siakad_obe_rps_bentuk` | `syncRpsBentuk` | bentuk |
| `siakad_obe_rps_metode` | `syncRpsMetode` | metode |
| `siakad_obe_rps_kriteria` | `syncRpsKriteria` | kriteria |
| `siakad_obe_rps_komponen` | `syncRpsKomponen` | komponen |

Permission `siakad.kurikulum.manage`, queue. Target `siakad_rps_referensi` (kolom baru `source_id`, unik bersama `tipe`).
Baris: `{ "source_id", "kode", "nama", "deskripsi", "kode_prodi", "id_feeder_prodi", "is_active" }`. Tanpa prodi = berlaku semua prodi.
Upsert: `source_id` dalam tipe, lalu `kode`; `nama` hanya bila salah satu sisi belum berkode (dalam tipe dan prodi sama, baris manual diadopsi). Data terhapus tidak dipulihkan. `is_active: false` hanya menonaktifkan data yang sudah ada; data nonaktif baru dilewati.
Alasan skip: `nonaktif_baru`, `identitas_kosong`, `terlalu_panjang`, `prodi_tidak_ditemukan`, `ambigu`, `kode_bentrok`, `nama_bentrok`, `nama_kosong`, `dihapus_lokal`, `tidak_berubah`.

---

## Sync Master OBE via Custom API: Kelola Dokumen RPS

> **Integrasi**: `siakad_obe_rps_dokumen` (handler `syncRpsDokumen`, permission `siakad.kurikulum.manage`, queue). Target `siakad_rps` (kolom baru `source_id`, unik) dan `siakad_rps_mingguan`.

Baris: `source_id` (wajib), `kode_rps`, `tahun_ajaran` (`YYYY/YYYY`, wajib untuk baru), `semester` 1-14, `tanggal_penyusunan`, `id_feeder_mk`/`kode_mk` + prodi + kurikulum, `nidn_pengembang`, `nidn_anggota[]`, `nuptk_anggota[]` (digabung dengan `nidn_anggota`; semua field `nidn_*` juga menerima NUPTK sebagai cadangan bila NIDN tidak ditemukan; jangan isi NIK), `nidn_koordinator_rmk`, `nidn_kaprodi`, `deskripsi_singkat`, `bahan_kajian_mk`, `mata_kuliah_syarat`, `jenis_pembelajaran`, `kode_jenis_pembelajaran` (diutamakan daripada nama), `pustaka_utama`, `pustaka_pendukung`, `media_pembelajaran_software`, `media_pembelajaran_hardware`, `status`, `catatan_revisi`.

- Upsert: `source_id`, lalu RPS manual pada MK + tahun ajaran yang sama (diadopsi).
- RPS berstatus `disetujui` tidak diubah. `status` dipakai penuh saat dibuat; pada RPS yang sudah ada hanya `disetujui` yang diterapkan (naik satu arah, mengisi `disetujui_at`).
- NIDN tidak dikenal diabaikan (peringatan); `null` eksplisit mengosongkan.

Alasan skip: `identitas_kosong`, `terlalu_panjang`, `tahun_ajaran_tidak_valid`, `tahun_ajaran_kosong`, `semester_tidak_valid`, `tanggal_tidak_valid`, `status_tidak_valid`, `mk_identitas_kosong`, `prodi_kosong`, `prodi_tidak_ditemukan`, `mk_tidak_ditemukan`, `rps_ganda`, `dihapus_lokal`, `sudah_disetujui`, `tidak_berubah`.

### Rencana pertemuan (`mingguan[]`)

`minggu_ke` (1-16, wajib), `kode_jenis_pertemuan` (kode Jenis Pembelajaran, atau `uts`/`uas`), `kode_sub_cpmk[]`, `kemampuan_akhir`, `bahan_kajian`, `topik_materi`, `sub_topik_materi`, `aktivitas_luring[]`/`aktivitas_daring[]` (`kode_bentuk`, `kode_metode`, `waktu_menit`), `estimasi_waktu`, `pengalaman_belajar`, `penugasan_mahasiswa`, `indikator_penilaian`, `teknik_penilaian`, `kode_komponen`, `kode_kriteria`, `kode_rubrik`, `bobot_penilaian`.

- Dicocokkan per `minggu_ke`; minggu atau field yang tidak dikirim tidak diubah/dihapus. RPS `disetujui` tidak diubah, termasuk mingguannya.
- Rujukan lewat kode; kode tidak dikenal menghasilkan peringatan `peringatan_*_tidak_ditemukan` dan isi lama dibiarkan.
- Kolom wajib minggu baru yang tidak dikirim diisi `-` (bobot 0).
- Ringkasan hasil menambah `mingguan_created` dan `mingguan_updated`.

### Isi yang dibawa dokumen

- `referensi[]` (`tipe`, `kode`, `nama`): dibuat untuk prodi dokumen bila kodenya belum ada; tidak memperbarui.
- `cpmk[]` (`kode_cpmk`, `deskripsi`, `bobot_persentase`, `cpl_source_id`/`kode_cpl`) beserta `sub_cpmk[]`: upsert per mata kuliah dan per CPMK (`siakad_cpmk`, `siakad_sub_cpmk`).
- `rubrik[]` beserta `kriteria[]`: upsert per `kode_rubrik` (unik se-institusi); milik prodi lain tidak disentuh.
- `mingguan[].pustaka_ids`: `utama_N` / `pendukung_N`, menunjuk baris pustaka dokumen.
- Program Studi, Mata Kuliah, Dosen, dan CPL tidak dibuat dari RPS. Tidak ada data yang dihapus; data terhapus lokal tidak dipulihkan.
- Pratinjau menulis lalu membatalkan transaksi. Ringkasan menambah `rincian`.

---

## Integrasi `siakad_penugasan_dosen` (PDDikti, hanya baca)

Headers: `Authorization: Bearer {token}`, `Accept: application/json`.

`POST /api/admin/api-integrations/{id}/sync` mengantrekan sync seluruh penugasan tahun akademik aktif (`202` `{"status":"success","data":{"progress_id":"uuid"}}`); queue worker wajib berjalan. Source action `GetListPenugasanDosen`, count action `GetCountPenugasanSemuaDosen` (diverifikasi pada Feeder kampus), batch 500.

| Prasyarat | Wajib |
|---|---|
| Semester Ganjil tahun tersebut di Tahun Akademik | Ya |
| Dosen ber-ID Feeder | Ya |
| Program studi ber-ID Feeder | Ya |

Daftar yang sama tersedia di `GET /api/admin/api-integrations/{id}/prerequisites`.

**Mapping:** `id_dosen` -> `siakad_dosen.id_feeder`, `id_prodi` -> `siakad_program_studi.id_feeder`, semester Ganjil tahun ajaran. **Idempoten:** kunci dosen + prodi + semester. **Batch:** 500 baris, maks 40 halaman (lewat batas = `failed`), disimpan per batch sebelum batch berikutnya. **Hasil:** `fetched = created + updated + skipped`, alasan di `alasan_skip`. **Uji Koneksi** (`POST /api/admin/api-integrations/{id}/test`) hanya membaca 1 baris.

Galat:

`401` `{"message":"Unauthenticated."}`
`403` `{"status":"error","message":"This action is unauthorized."}`
`404` `{"status":"error","message":"Proses sinkronisasi tidak ditemukan atau sudah kedaluwarsa."}`
`409` `{"status":"error","message":"Sinkronisasi penugasan dosen PDDIKTI sedang berjalan. Tunggu hingga selesai."}`
`422` `{"status":"error","message":"Prasyarat belum terpenuhi: Dosen ber-ID Feeder.","errors":{"prasyarat":["Dosen ber-ID Feeder"]}}`
`502` `{"status":"error","message":"Koneksi Neo Feeder gagal. Periksa konfigurasi dan hak akses GetListPenugasanDosen."}`

### Prasyarat `siakad_push_peserta_kelas`

| Prasyarat | Sifat |
|---|---|
| `siakad_krs` (KRS disetujui/dikunci pada semester) | Wajib |
| `siakad_kelas` (kelas semester ber-ID Feeder) | Wajib |
| `neo_feeder_push` (`NEO_FEEDER_PUSH_PESERTA_ENABLED`) | Wajib |

Uji Koneksi membaca `GetPesertaKelasKuliah` (tidak menulis); `502` bila Feeder menolak atau tidak terjangkau. Sync dari Pengaturan API ditolak `400`:

```json
{"status":"error","message":"Kirim peserta kelas hanya lewat menu SYNC PDDIKTI > Sync Peserta Kelas, dengan memilih kelas."}
```

### Prasyarat `siakad_push_kelas_kuliah`

| Prasyarat | Sifat |
|---|---|
| `siakad_tahun_akademik` (semester ber-ID Feeder) | Wajib |
| `siakad_program_studi` ber-ID Feeder | Wajib |
| `siakad_mata_kuliah` ber-ID Feeder | Wajib |
| `siakad_distribusi_mengajar` (Distribusi Mengajar aktif pada semester) | Wajib |
| `neo_feeder_push` (`NEO_FEEDER_PUSH_KELAS_ENABLED`) | Wajib (mode `kirim`) |
| `siakad_penugasan_dosen` ber-ID Feeder | Disarankan (mode `kirim`; dosen menyusul bila belum ada) |
| `neo_feeder_push_dosen` (`NEO_FEEDER_PUSH_PENGAJAR_ENABLED`) | Disarankan (mode `kirim`) |

Integrasi ini hanya mendukung prasyarat dan Uji Koneksi (membaca `GetListKelasKuliah`, tidak menulis). Sync dari Pengaturan API selalu ditolak `400`, karena pengiriman wajib memilih kelas di menu Sync Kelas Kuliah:

```json
{"status":"error","message":"Kirim kelas kuliah hanya lewat menu SYNC PDDIKTI > Sync Kelas Kuliah, dengan memilih kelas."}
```

Uji Koneksi: `200` berhasil; `403` tanpa izin; `502` Feeder menolak atau tidak terjangkau.
