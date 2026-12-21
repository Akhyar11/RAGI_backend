# LuaranSippmController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/luaran`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-11-11  
> **Diperbarui**: 2026-12-10

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/luaran/sdg-options` | Mengambil daftar referensi 17 Tujuan Pembangunan Berkelanjutan (SDGs) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/classify-sdgs` | Menjalankan klasifikasi otomatis awal SDGs (1–17) untuk data yang belum terpetakan | ✅ Bearer (`sippm.luaran.verify`) |
| GET | `/api/sippm/luaran/proposal-options` | Mengambil daftar proposal kegiatan yang dapat ditautkan ke luaran (untuk dropdown `<AsyncSelect />`) | ✅ Bearer (`sippm.luaran.read`) |
| GET | `/api/sippm/luaran/publikasi` | Mengambil daftar publikasi ilmiah (ter-scope per pengguna untuk non-admin; support `search`, `indexing`, `sort_by`, `sort_order`, `per_page`) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/publikasi` | Mendaftarkan artikel publikasi ilmiah baru (non-admin dibatasi untuk `pegawai_id` miliknya) | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/publikasi/{id}` | Mengambil detail lengkap publikasi ilmiah beserta proposal, laporan kontrak terkait, & URL berkas dokumen | ✅ Bearer (`sippm.luaran.read`) |
| PUT / POST | `/api/sippm/luaran/publikasi/{id}` | Memperbarui data publikasi ilmiah, tautan proposal, dan dokumen (`file_artikel`, `file_proposal`, `file_laporan`, `file_pendukung`) oleh Admin LPPM atau pemilik | ✅ Bearer (`sippm.luaran.create` / Admin) |
| DELETE | `/api/sippm/luaran/publikasi/{id}` | Menghapus (soft-delete) publikasi ilmiah oleh Admin LPPM atau pemilik | ✅ Bearer (`sippm.luaran.create` / Admin) |
| GET | `/api/sippm/luaran/hki` | Mengambil daftar sertifikat HKI, paten, dan buku (ter-scope per pengguna untuk non-admin) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/hki` | Mendaftarkan HKI / paten / buku baru (non-admin dibatasi untuk `pegawai_id` miliknya) | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/hki/{id}` | Mengambil detail lengkap HKI / paten / buku beserta proposal, laporan kontrak terkait, & URL berkas dokumen | ✅ Bearer (`sippm.luaran.read`) |
| PUT / POST | `/api/sippm/luaran/hki/{id}` | Memperbarui data HKI / paten / buku, tautan proposal, dan dokumen (`file_sertifikat_buku`, `file_proposal`, `file_laporan`, `file_pendukung`) oleh Admin LPPM atau pemilik | ✅ Bearer (`sippm.luaran.create` / Admin) |
| DELETE | `/api/sippm/luaran/hki/{id}` | Menghapus (soft-delete) data HKI / paten / buku oleh Admin LPPM atau pemilik | ✅ Bearer (`sippm.luaran.create` / Admin) |
| POST | `/api/sippm/luaran/fetch-external` | Menarik metadata artikel dari Scopus, SINTA, atau DOI | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/import-external` | Mengimpor hasil penarikan eksternal ke basis data lokal | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/sister/dosen-options` | Mengambil daftar dosen bertaut `sister_id_sdm` (non-admin hanya menampilkan dirinya sendiri) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/sister/sync` | Menarik data Publikasi atau HKI & Paten dari SISTER WS 1.0 + resolusi otomatis index SINTA/Scopus/WoS (`mode=all` khusus Admin LPPM) | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/sister/progress/{progressId}` | Memantau progres sinkronisasi batch SISTER milik peminta | ✅ Bearer (`sippm.luaran.create`) |
| POST | `/api/sippm/luaran/publikasi/{id}/verify` | Memvalidasi dan memverifikasi kelayakan luaran publikasi oleh LPPM | ✅ Admin LPPM |
| POST | `/api/sippm/luaran/publikasi/bulk-verify` | Memvalidasi atau menolak beberapa luaran publikasi sekaligus (verifikasi massal LPPM) | ✅ Admin LPPM (`sippm.luaran.verify`) |
| POST | `/api/sippm/luaran/hki/{id}/verify` | Memvalidasi dan memverifikasi sertifikat HKI/paten oleh LPPM | ✅ Admin LPPM |
| POST | `/api/sippm/luaran/hki/bulk-verify` | Memvalidasi atau menolak beberapa sertifikat HKI/paten/buku sekaligus (verifikasi massal LPPM) | ✅ Admin LPPM (`sippm.luaran.verify`) |

---

## 1. GET /api/sippm/luaran/publikasi

> Mengambil daftar publikasi artikel jurnal dan prosiding.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan judul artikel, nama jurnal/prosiding, DOI, atau nama lengkap pegawai |
| `pegawai_id` | integer | ❌ | — | Filter ID pegawai penulis |
| `indexing` | string | ❌ | — | Filter indeksasi publikasi (`scopus_q1`–`scopus_q4`, `wos`, `sinta_1`–`sinta_6`, `lainnya`) |
| `jenis_publikasi` | string | ❌ | — | Filter jenis publikasi (`jurnal_internasional_bereputasi`, `jurnal_nasional_terakreditasi`, `prosiding_internasional`, `prosiding_nasional`, `jurnal_non_akreditasi`) |
| `sumber_sinkronisasi` | string | ❌ | — | Filter asal data (`manual`, `sister`, `scopus`, `sinta`, `doi`) |
| `is_verified_lppm` / `status_verifikasi` | string/bool | ❌ | — | Filter status verifikasi LPPM (`verified`/`true`, `pending`/`false`, atau `rejected`) |
| `sdg_goal` | integer | ❌ | — | Filter nomor SDGs (`1`–`17`) |
| `tahun` | string | ❌ | — | Filter tahun terbit (cocok dengan `volume_issue_tahun` atau tahun input) |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan yang diizinkan: `id`, `judul_artikel`, `nama_jurnal_prosiding`, `indexing`, `jenis_publikasi`, `is_verified_lppm`, `created_at`, `synced_at` |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (`1`–`100`) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar publikasi ilmiah berhasil diambil.",
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "proposal_id": 1,
        "pegawai_id": 1,
        "judul_artikel": "Deep Learning Approach for Agricultural Crop Disease Detection",
        "jenis_publikasi": "jurnal_internasional_bereputasi",
        "nama_jurnal_prosiding": "IEEE Transactions on Agriculture",
        "indexing": "scopus_q1",
        "volume_issue_tahun": "Vol. 12 No. 3 (2026)",
        "doi": "10.1109/TAGRI.2026.01234",
        "url_artikel": "https://doi.org/10.1109/TAGRI.2026.01234",
        "status_verifikasi": "verified",
        "created_at": "2026-11-11T08:00:00.000000Z",
        "updated_at": "2026-11-11T08:00:00.000000Z"
      }
    ],
    "first_page_url": "http://127.0.0.1:8000/api/sippm/luaran/publikasi?page=1",
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Parameter filter atau pengurutan publikasi tidak valid."
}
```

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
  "message": "Data publikasi tidak ditemukan."
}
```

---

## 2. POST /api/sippm/luaran/publikasi

> Mendaftarkan luaran publikasi ilmiah baru.

### Request Body

```json
{
  "proposal_id": 1,
  "pegawai_id": 1,
  "judul_artikel": "Optimization of Deep Neural Networks for Edge Devices",
  "jenis_publikasi": "jurnal_internasional_bereputasi",
  "nama_jurnal_prosiding": "Journal of Computing Systems",
  "indexing": "scopus_q2",
  "volume_issue_tahun": "Vol. 8 No. 2 (2026)",
  "doi": "10.1016/j.jocs.2026.1001",
  "url_artikel": "https://doi.org/10.1016/j.jocs.2026.1001"
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Publikasi ilmiah berhasil didaftarkan.",
  "data": {
    "id": 2,
    "proposal_id": 1,
    "pegawai_id": 1,
    "judul_artikel": "Optimization of Deep Neural Networks for Edge Devices",
    "jenis_publikasi": "jurnal_internasional_bereputasi",
    "nama_jurnal_prosiding": "Journal of Computing Systems",
    "indexing": "scopus_q2",
    "volume_issue_tahun": "Vol. 8 No. 2 (2026)",
    "doi": "10.1016/j.jocs.2026.1001",
    "url_artikel": "https://doi.org/10.1016/j.jocs.2026.1001",
    "status_verifikasi": "pending",
    "created_at": "2026-11-11T09:00:00.000000Z",
    "updated_at": "2026-11-11T09:00:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Format data pendaftaran publikasi tidak valid."
}
```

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
  "message": "Pegawai atau proposal terkait tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "pegawai_id": ["Pegawai pengusul wajib terdaftar pada basis data SIMPEG."],
    "judul_artikel": ["Judul artikel wajib diisi."]
  }
}
```

---

## 3. GET /api/sippm/luaran/hki

> Mengambil daftar HKI, paten, dan buku ajar ber-ISBN.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan judul HKI/buku, nomor pencatatan/ISBN, penerbit/lembaga, jenis luaran, atau nama lengkap pegawai |
| `pegawai_id` | integer | ❌ | — | Filter ID pegawai pemilik HKI |
| `jenis_luaran` | string | ❌ | — | Filter jenis karya (`hak_cipta`, `paten`, `desain_industri`, `rahasia_dagang`, `buku_ajar`, `buku_monograf`, `book_chapter`) |
| `sumber_sinkronisasi` | string | ❌ | — | Filter asal data (`manual`, `sister`) |
| `is_verified_lppm` | string/bool | ❌ | — | Filter status verifikasi LPPM (`verified`/`true` atau `pending`/`false`) |
| `tahun` | string | ❌ | — | Filter 4-digit tahun pencatatan/terbit |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan yang diizinkan: `id`, `judul`, `jenis_luaran`, `nomor_pencatatan_isbn`, `penerbit_lembaga`, `tgl_terbit_catat`, `is_verified_lppm`, `created_at`, `synced_at` |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (`1`–`100`) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar HKI & buku berhasil diambil.",
  "data": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "proposal_id": 1,
        "pegawai_id": 1,
        "jenis_luaran": "hak_cipta",
        "judul": "Aplikasi Telemedicine Kampus Berbasis AI",
        "nomor_pencatatan_isbn": "EC00202600123",
        "penerbit_lembaga": "DJKI Kemenkumham RI",
        "tgl_terbit_catat": "2026-05-10",
        "status_verifikasi": "verified",
        "created_at": "2026-11-11T08:00:00.000000Z",
        "updated_at": "2026-11-11T08:00:00.000000Z"
      }
    ],
    "first_page_url": "http://127.0.0.1:8000/api/sippm/luaran/hki?page=1",
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Parameter filter atau pengurutan HKI tidak valid."
}
```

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
  "message": "Data HKI tidak ditemukan."
}
```

---

## 4. POST /api/sippm/luaran/hki

> Mendaftarkan permohonan sertifikat HKI, paten, atau buku ajar baru.

### Request Body

```json
{
  "proposal_id": 1,
  "pegawai_id": 1,
  "jenis_luaran": "paten",
  "judul": "Metode Cepat Ekstraksi Minyak Atsiri dengan Gelombang Mikro Terarah",
  "nomor_pencatatan_isbn": "P00202600987",
  "penerbit_lembaga": "DJKI Kemenkumham RI",
  "tgl_terbit_catat": "2026-08-15"
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Data HKI / Buku berhasil didaftarkan.",
  "data": {
    "id": 2,
    "proposal_id": 1,
    "pegawai_id": 1,
    "jenis_luaran": "paten",
    "judul": "Metode Cepat Ekstraksi Minyak Atsiri dengan Gelombang Mikro Terarah",
    "nomor_pencatatan_isbn": "P00202600987",
    "penerbit_lembaga": "DJKI Kemenkumham RI",
    "tgl_terbit_catat": "2026-08-15",
    "status_verifikasi": "pending",
    "created_at": "2026-11-11T09:30:00.000000Z",
    "updated_at": "2026-11-11T09:30:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Format data pendaftaran HKI tidak valid."
}
```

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
  "message": "Pegawai atau proposal terkait tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "nomor_pencatatan_isbn": ["Nomor pencatatan ISBN/HKI sudah pernah didaftarkan."]
  }
}
```

---

## 5. POST /api/sippm/luaran/fetch-external

> Menarik metadata artikel ilmiah secara otomatis dari Scopus, SINTA, atau basis data DOI Crossref.

### Request Body

```json
{
  "source": "doi",
  "identifier": "10.1109/TAGRI.2026.01234"
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data publikasi berhasil ditarik dari DOI",
  "data": {
    "judul_artikel": "Deep Learning Approach for Agricultural Crop Disease Detection",
    "nama_jurnal_prosiding": "IEEE Transactions on Agriculture",
    "volume_issue_tahun": "Vol. 12 No. 3 (2026)",
    "doi": "10.1109/TAGRI.2026.01234",
    "publisher": "IEEE"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Parameter sumber atau pengidentifikasi eksternal tidak valid."
}
```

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
  "message": "Artikel tidak ditemukan pada sumber eksternal."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal atau pengidentifikasi eksternal tidak ditemukan."
}
```

---

## 6. POST /api/sippm/luaran/import-external

> Mengimpor metadata hasil penarikan eksternal ke dalam sistem lokal.

### Request Body

```json
{
  "pegawai_id": 1,
  "judul_artikel": "Deep Learning Approach for Agricultural Crop Disease Detection",
  "jenis_publikasi": "jurnal_internasional_bereputasi",
  "nama_jurnal_prosiding": "IEEE Transactions on Agriculture",
  "doi": "10.1109/TAGRI.2026.01234"
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Data publikasi berhasil di-import dan disinkronkan ke sistem.",
  "data": {
    "id": 3,
    "pegawai_id": 1,
    "judul_artikel": "Deep Learning Approach for Agricultural Crop Disease Detection",
    "jenis_publikasi": "jurnal_internasional_bereputasi",
    "nama_jurnal_prosiding": "IEEE Transactions on Agriculture",
    "created_at": "2026-11-11T10:00:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Format data impor eksternal tidak valid."
}
```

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
  "message": "Pegawai tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "pegawai_id": ["Pegawai pengusul wajib diisi."]
  }
}
```

---

## 7. POST /api/sippm/luaran/publikasi/{id}/verify

> Memvalidasi dan memverifikasi kelayakan publikasi ilmiah oleh LPPM.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Publikasi ilmiah berhasil diverifikasi oleh LPPM.",
  "data": {
    "id": 1,
    "status_verifikasi": "verified",
    "updated_at": "2026-11-11T10:10:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "ID publikasi tidak valid."
}
```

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
  "message": "Publikasi ilmiah tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Status verifikasi publikasi tidak memenuhi syarat validasi LPPM."
}
```

---

## 8. POST /api/sippm/luaran/hki/{id}/verify

> Memvalidasi dan memverifikasi sertifikat HKI/paten oleh LPPM.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data HKI / Buku berhasil diverifikasi oleh LPPM.",
  "data": {
    "id": 1,
    "status_verifikasi": "verified",
    "updated_at": "2026-11-11T10:15:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "ID HKI tidak valid."
}
```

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
  "message": "Data HKI / Buku tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Status verifikasi HKI tidak memenuhi syarat validasi LPPM."
}
```

---

## 9. GET /api/sippm/luaran/sister/dosen-options

> Mengambil daftar dosen/SDM yang sudah memiliki `sister_id_sdm` di SIMPEG untuk pilihan mode tarik per dosen (maksimal 50 hasil terurut `nama_lengkap`).

### Headers

| Header | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan `nama_lengkap`, `nidn`, `nuptk`, atau `nip` |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar dosen bertaut SISTER berhasil diambil.",
  "data": [
    {
      "id": 81,
      "nip": "-",
      "nidn": "0617067301",
      "nuptk": "2951751652230102",
      "nama_lengkap": "RATNA SUSANTI",
      "sister_id_sdm": "uuid-sdm-sister",
      "unit_kerja": "D3 Rekam Medis"
    }
  ]
}
```

### Response Error

* **401 Unauthorized**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "This action is unauthorized."
}
```

---

## 10. POST /api/sippm/luaran/sister/sync

> Menarik data **Publikasi Ilmiah** (`GET /publikasi` + `/publikasi/{id}`) atau **HKI & Paten** (`GET /kekayaan_intelektual` + `/kekayaan_intelektual/{id}`) dari Web Service SISTER 1.0 secara idempoten (menggunakan kunci unik `sister_id` dan fallback `doi` / `nomor_pencatatan_isbn` serta mempertahankan status verifikasi LPPM maupun item yang sudah di-soft-delete). Membutuhkan integrasi `simpeg_sister_sdm` dalam keadaan aktif dan terkonfigurasi.

### Headers

| Header | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
  "type": "publikasi",
  "mode": "single",
  "pegawai_id": 81
}
```

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `type` | string | ✅ | `publikasi` atau `hki` |
| `mode` | string | ✅ | `single` (1 dosen langsung) atau `all` (seluruh dosen tertaut `sister_id_sdm` via queue job) |
| `pegawai_id` | integer | Wajib bila `mode=single` | ID pegawai dari `simpeg_pegawai` yang sudah memiliki `sister_id_sdm` |

### Response Sukses (`mode=single`, 200 OK)

```json
{
  "status": "success",
  "message": "Sinkronisasi SISTER (RATNA SUSANTI) selesai: 5 dibuat, 1 diperbarui.",
  "data": {
    "type": "publikasi",
    "mode": "single",
    "dosen_total": 1,
    "dosen_processed": 1,
    "source_total": 6,
    "created": 5,
    "updated": 1,
    "unchanged": 0,
    "skipped": 0,
    "failed": 0,
    "skipped_items": []
  }
}
```

### Response Sukses (`mode=all`, 200 OK)

```json
{
  "status": "success",
  "message": "Sinkronisasi SISTER untuk seluruh dosen dijadwalkan.",
  "data": {
    "progress_id": "2c8d3b0b-8c7b-4f8b-9f1a-000000000001",
    "type": "publikasi",
    "mode": "all",
    "dosen_total": 79
  }
}
```

### Response Error

* **401 Unauthorized**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

* **403 Forbidden** (Pengguna tidak memiliki permission `sippm.luaran.create`)
```json
{
  "status": "error",
  "message": "This action is unauthorized."
}
```

* **409 Conflict** (Sinkronisasi batch SISTER bertipe sama masih berjalan)
```json
{
  "status": "error",
  "message": "Sinkronisasi publikasi SISTER untuk semua dosen sedang berjalan. Tunggu hingga selesai."
}
```

* **422 Unprocessable Entity** (Validasi input gagal, integrasi `simpeg_sister_sdm` belum terkonfigurasi/nonaktif, atau pegawai belum bertaut `sister_id_sdm`)
```json
{
  "status": "error",
  "message": "Pegawai RATNA SUSANTI belum memiliki ID SISTER (sister_id_sdm). Jalankan Sinkronisasi SDM SISTER terlebih dahulu."
}
```

* **502 Bad Gateway** (Koneksi/autentikasi ke Web Service SISTER gagal)
```json
{
  "status": "error",
  "message": "Gagal terhubung ke Web Service SISTER."
}
```

* **503 Service Unavailable** (Gagal menjadwalkan queue job sinkronisasi batch)
```json
{
  "status": "error",
  "message": "Gagal menjadwalkan job sinkronisasi SISTER. Periksa konfigurasi queue worker."
}
```

---

## 11. GET /api/sippm/luaran/sister/progress/{progressId}

> Mengambil status progres job sinkronisasi batch SISTER untuk `progress_id` milik pengguna peminta.

### Headers

| Header | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `progressId` | string (UUID) | ✅ | UUID `progress_id` yang dikembalikan endpoint `POST /api/sippm/luaran/sister/sync` (`mode=all`) |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Progres sinkronisasi SISTER berhasil diambil.",
  "data": {
    "progress_id": "2c8d3b0b-8c7b-4f8b-9f1a-000000000001",
    "type": "hki",
    "status": "completed",
    "phase": "completed",
    "progress": 100,
    "processed": 79,
    "total": 79,
    "message": "Sinkronisasi HKI & Paten SISTER selesai (12 dibuat, 3 diperbarui).",
    "result": {
      "type": "hki",
      "mode": "all",
      "dosen_total": 79,
      "dosen_processed": 79,
      "source_total": 18,
      "created": 12,
      "updated": 3,
      "unchanged": 3,
      "skipped": 3,
      "failed": 0,
      "skipped_items": []
    }
  }
}
```

### Response Error

* **401 Unauthorized**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

* **403 Forbidden** (`progress_id` milik pengguna lain atau user tidak memiliki permission `sippm.luaran.create`)
```json
{
  "status": "error",
  "message": "Anda tidak berwenang melihat progres sinkronisasi pengguna lain."
}
```

* **404 Not Found** (`progress_id` tidak ditemukan atau cache TTL telah habis)
```json
{
  "status": "error",
  "message": "Progres sinkronisasi SISTER tidak ditemukan atau sudah kedaluwarsa."
}
```

---

## 10. GET /api/sippm/luaran/proposal-options

> Mengambil daftar opsi Proposal Penelitian/Pengabdian untuk ditautkan ke data Publikasi Ilmiah atau HKI/Paten (ter-scope otomatis untuk non-admin LPPM).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Filter pencarian judul proposal, kode proposal, atau nama ketua |
| `pegawai_id` | integer | ❌ | — | Khusus Admin LPPM: filter proposal yang melibatkan pegawai tertentu |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar proposal tertaut berhasil diambil.",
  "data": [
    {
      "id": 12,
      "kode_proposal": "PRP-2026-0012",
      "judul": "Pengembangan Sistem Rekam Medis Berbasis AI",
      "jenis_kegiatan": "penelitian",
      "status": "lolos",
      "tahun_anggaran": "2026",
      "skema_nama": "Penelitian Dasar Unggulan",
      "ketua_nama": "Dr. Budi Santoso"
    }
  ]
}
```

### Response Error

* **401 Unauthorized** / **403 Forbidden** (tanpa permission `sippm.luaran.read`)

---

## 11. GET /api/sippm/luaran/publikasi/{id}

> Mengambil detail lengkap satu publikasi ilmiah beserta relasi pegawai, proposal tertaut, kontrak/laporan kegiatan proposal, dan signed URL dokumen lampiran (`file_artikel_url`, `file_proposal_url`, `file_laporan_url`, `file_pendukung_url`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail publikasi ilmiah berhasil diambil.",
  "data": {
    "id": 1,
    "pegawai_id": 12,
    "proposal_id": 5,
    "judul_artikel": "Implementasi AI pada Layanan Kesehatan",
    "jenis_publikasi": "jurnal_nasional_terakreditasi",
    "nama_jurnal_prosiding": "Jurnal Manajemen Informasi Kesehatan",
    "indexing": "sinta_2",
    "volume_issue_tahun": "Vol. 14 No. 1 (2026)",
    "doi": "10.33560/jmiki.v14i1.100",
    "url_artikel": "https://doi.org/10.33560/jmiki.v14i1.100",
    "publisher": "APTIRMIKI",
    "citation_count": 4,
    "keterangan": "Luaran wajib hibah penelitian",
    "file_artikel_url": "https://.../api/files/view?...",
    "file_proposal_url": "https://.../api/files/view?...",
    "file_laporan_url": "https://.../api/files/view?...",
    "file_pendukung_url": null,
    "is_verified_lppm": false
  }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden** (bukan Admin LPPM/Admin Prodi terkait/pemilik), **404 Not Found**

---

## 12. PUT / POST /api/sippm/luaran/publikasi/{id}

> Memperbarui metadata publikasi ilmiah, menautkan proposal penelitian/pengabdian, serta mengunggah/mengganti/menghapus berkas dokumen (`multipart/form-data`). Hanya boleh diakses oleh **Admin LPPM** atau **pegawai pemilik data** (`pegawai_id`).

### Request Body (`multipart/form-data` atau JSON)

| Field | Type | Required | Validasi | Deskripsi |
|---|---|---|---|---|
| `judul_artikel` | string | ✅ | `required|string` | Judul artikel |
| `nama_jurnal_prosiding` | string | ✅ | `required|string|max:255` | Nama jurnal atau prosiding |
| `jenis_publikasi` | string | ✅ | `in:jurnal_internasional_bereputasi,jurnal_nasional_terakreditasi,prosiding_internasional,prosiding_nasional,jurnal_non_akreditasi` | Jenis publikasi |
| `indexing` | string | ❌ | `nullable|in:scopus_q1..q4,sinta_1..6,wos,lainnya` | Kategori indeksasi |
| `volume_issue_tahun` | string | ✅ | `required|string|max:100` | Volume, issue, tahun terbit |
| `tgl_terbit` | date | ❌ | `nullable|date` | Tanggal terbit akurat (`YYYY-MM-DD`) untuk pemetaan Periode Akademik IKU 5 |
| `proposal_id` | integer | ❌ | `nullable|exists:sippm_proposal_kegiatan,id` | ID proposal tertaut |
| `pegawai_id` | integer | ❌ | `nullable|exists:simpeg_pegawai,id` | Hanya Admin LPPM yang dapat mengubah kepemilikan |
| `doi` | string | ❌ | `nullable|string|max:150` | Nomor DOI |
| `url_artikel` | string | ❌ | `nullable|string|max:255` | Tautan artikel |
| `publisher` | string | ❌ | `nullable|string|max:255` | Penerbit |
| `citation_count` | integer | ❌ | `nullable|integer|min:0` | Jumlah sitasi |
| `scopus_eid` / `sinta_article_id` | string | ❌ | `nullable|string|max:100` | ID eksternal Scopus / SINTA |
| `keterangan` | string | ❌ | `nullable|string` | Catatan tambahan |
| `sdg_goals` | integer[] / JSON | ❌ | `nullable|array` | Daftar nomor SDG (`1`–`17`); otomatis diklasifikasikan pada data baru bila kosong |
| `file_artikel` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Naskah/bukti artikel (maks 10MB) |
| `file_proposal` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen proposal terkait (maks 10MB) |
| `file_laporan` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen laporan kegiatan terkait (maks 10MB) |
| `file_pendukung` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen pendukung / LoA / lainnya (maks 10MB) |
| `remove_file_*` | boolean | ❌ | `boolean` | Set `true` untuk menghapus lampiran lama terkait |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data publikasi ilmiah berhasil diperbarui.",
  "data": { "id": 1 }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden** (bukan Admin LPPM dan bukan pemilik data), **404 Not Found**, **422 Unprocessable Entity**

---

## 13. DELETE /api/sippm/luaran/publikasi/{id}

> Menghapus (soft-delete) publikasi ilmiah oleh Admin LPPM atau pegawai pemilik data.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Publikasi ilmiah berhasil dihapus.",
  "data": null
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **404 Not Found**

---

## 14. GET /api/sippm/luaran/hki/{id}

> Mengambil detail lengkap HKI, Paten, atau Buku beserta proposal, laporan kegiatan proposal, dan signed URL dokumen (`file_sertifikat_buku_url`, `file_proposal_url`, `file_laporan_url`, `file_pendukung_url`).

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail HKI / Paten berhasil diambil.",
  "data": {
    "id": 1,
    "pegawai_id": 12,
    "proposal_id": 5,
    "jenis_luaran": "hak_cipta",
    "judul": "Aplikasi Sistem Informasi Klinik",
    "nomor_pencatatan_isbn": "EC00202612345",
    "penerbit_lembaga": "DJKI Kemenkumham",
    "tgl_terbit_catat": "2026-08-20",
    "keterangan": "Hak cipta program komputer",
    "file_sertifikat_buku_url": "https://.../api/files/view?...",
    "file_proposal_url": null,
    "file_laporan_url": null,
    "file_pendukung_url": null
  }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **404 Not Found**

---

## 15. PUT / POST /api/sippm/luaran/hki/{id}

> Memperbarui metadata HKI/Paten/Buku, tautan proposal, dan dokumen lampiran (`file_sertifikat_buku`, `file_proposal`, `file_laporan`, `file_pendukung`) oleh Admin LPPM atau pegawai pemilik data.

### Request Body (`multipart/form-data` atau JSON)

| Field | Type | Required | Validasi | Deskripsi |
|---|---|---|---|---|
| `jenis_luaran` | string | ✅ | `in:paten,hak_cipta,desain_industri,rahasia_dagang,buku_ajar,buku_monograf,book_chapter` | Kategori HKI / buku |
| `judul` | string | ✅ | `required|string` | Judul karya HKI / buku |
| `nomor_pencatatan_isbn` | string | ✅ | `required|string|max:100|unique:sippm_hki_dan_buku,nomor_pencatatan_isbn,{id}` | Nomor pencatatan / paten / ISBN |
| `penerbit_lembaga` | string | ✅ | `required|string|max:255` | Lembaga pencatat / penerbit |
| `tgl_terbit_catat` | string | ✅ | `required|date` | Tanggal terbit / catat (`YYYY-MM-DD`) |
| `proposal_id` | integer | ❌ | `nullable|exists:sippm_proposal_kegiatan,id` | ID proposal tertaut |
| `pegawai_id` | integer | ❌ | `nullable|exists:simpeg_pegawai,id` | Hanya Admin LPPM yang dapat mengubah kepemilikan |
| `keterangan` | string | ❌ | `nullable|string` | Catatan tambahan |
| `sdg_goals` | integer[] / JSON | ❌ | `nullable|array` | Daftar nomor SDG (`1`–`17`); otomatis diklasifikasikan pada data baru bila kosong |
| `file_sertifikat_buku` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Berkas sertifikat HKI / buku (maks 10MB) |
| `file_proposal` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen proposal terkait (maks 10MB) |
| `file_laporan` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen laporan kegiatan terkait (maks 10MB) |
| `file_pendukung` | file | ❌ | `nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240` | Dokumen pendukung lainnya (maks 10MB) |
| `remove_file_*` | boolean | ❌ | `boolean` | Set `true` untuk menghapus lampiran lama terkait |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data HKI / Buku berhasil diperbarui.",
  "data": { "id": 1 }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **404 Not Found**, **422 Unprocessable Entity**

---

## 16. DELETE /api/sippm/luaran/hki/{id}

> Menghapus (soft-delete) data HKI, Paten, atau Buku oleh Admin LPPM atau pegawai pemilik data.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data HKI / Buku berhasil dihapus.",
  "data": null
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **404 Not Found**

---

## 17. GET /api/sippm/luaran/sdg-options

> Mengambil katalog 17 Tujuan Pembangunan Berkelanjutan (SDGs) untuk pilihan form & filter.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar referensi SDGs berhasil diambil.",
  "data": [
    {
      "id": 3,
      "number": 3,
      "code": "SDG 3",
      "name": "Kehidupan Sehat dan Sejahtera",
      "name_en": "Good Health and Well-Being",
      "color": "#4c9f38"
    }
  ]
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**

---

## 18. POST /api/sippm/luaran/classify-sdgs

> Menjalankan klasifikasi otomatis awal SDGs pada seluruh Proposal, Publikasi Ilmiah, dan HKI/Paten yang belum memiliki `sdg_goals`.

### Request Body

| Field | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `force` | boolean | ❌ | `false` | Set `true` untuk menghitung ulang semua record |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Klasifikasi otomatis SDGs selesai: 5 proposal, 12 publikasi, 4 HKI/buku diperbarui.",
  "data": {
    "proposal_updated": 5,
    "publikasi_updated": 12,
    "hki_updated": 4
  }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**

---

## 19. POST /api/sippm/luaran/publikasi/{id}/verify & /hki/{id}/verify

> Menyetujui (`verified`) atau menolak (`rejected`) verifikasi luaran Publikasi Ilmiah / HKI oleh Admin LPPM beserta catatan opsional.

### Request Body

| Field | Type | Required | Validasi | Deskripsi |
|---|---|---|---|---|
| `status` | string | ❌ | `in:verified,rejected` | Default `verified` |
| `catatan_verifikasi` | string | ❌ | `nullable|string|max:1000` | Alasan penolakan atau catatan verifikasi LPPM |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Publikasi ilmiah telah ditolak. Pemilik data atau admin masih dapat memperbaiki maupun menghapus data ini.",
  "data": {
    "id": 1,
    "is_verified_lppm": false,
    "status_verifikasi": "rejected",
    "catatan_verifikasi": "Mohon lengkapi berkas naskah dan tautan DOI."
  }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **404 Not Found**, **422 Unprocessable Entity**

---

## 20. POST /api/sippm/luaran/publikasi/bulk-verify & /hki/bulk-verify

> Menyetujui (`verified`) atau menolak (`rejected`) verifikasi banyak data luaran Publikasi Ilmiah atau HKI & Paten sekaligus dalam satu transaksi.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ (`sippm.luaran.verify`) |
| `Accept` | `application/json` | ✅ |

### Request Body

| Field | Type | Required | Validasi | Deskripsi |
|---|---|---|---|---|
| `ids` | integer[] | ✅ | `required|array|min:1|max:200` | Daftar ID publikasi atau HKI/buku yang akan diverifikasi massal |
| `status` | string | ❌ | `in:verified,rejected` | Default `verified` |
| `catatan_verifikasi` | string | ❌ | `nullable|string|max:1000` | Catatan verifikasi / alasan penolakan LPPM |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "3 publikasi ilmiah berhasil disetujui dan terverifikasi oleh LPPM.",
  "data": {
    "updated_count": 3,
    "status_verifikasi": "verified",
    "items": []
  }
}
```

### Response Error

* **401 Unauthorized**, **403 Forbidden**, **422 Unprocessable Entity**
