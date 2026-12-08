# LuaranSippmController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/luaran`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-11-11  
> **Diperbarui**: 2026-12-08

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/luaran/publikasi` | Mengambil daftar publikasi ilmiah (ter-scope per pengguna untuk non-admin; support `search`, `indexing`, `sort_by`, `sort_order`, `per_page`) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/publikasi` | Mendaftarkan artikel publikasi ilmiah baru (non-admin dibatasi untuk `pegawai_id` miliknya) | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/hki` | Mengambil daftar sertifikat HKI, paten, dan buku (ter-scope per pengguna untuk non-admin) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/hki` | Mendaftarkan HKI / paten / buku baru (non-admin dibatasi untuk `pegawai_id` miliknya) | ✅ Bearer (`sippm.luaran.create`) |
| POST | `/api/sippm/luaran/fetch-external` | Menarik metadata artikel dari Scopus, SINTA, atau DOI | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/import-external` | Mengimpor hasil penarikan eksternal ke basis data lokal | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/sister/dosen-options` | Mengambil daftar dosen bertaut `sister_id_sdm` (non-admin hanya menampilkan dirinya sendiri) | ✅ Bearer (`sippm.luaran.read`) |
| POST | `/api/sippm/luaran/sister/sync` | Menarik data Publikasi atau HKI & Paten dari SISTER WS 1.0 + resolusi otomatis index SINTA/Scopus/WoS (`mode=all` khusus Admin LPPM) | ✅ Bearer (`sippm.luaran.create`) |
| GET | `/api/sippm/luaran/sister/progress/{progressId}` | Memantau progres sinkronisasi batch SISTER milik peminta | ✅ Bearer (`sippm.luaran.create`) |
| POST | `/api/sippm/luaran/publikasi/{id}/verify` | Memvalidasi dan memverifikasi kelayakan luaran publikasi oleh LPPM | ✅ Admin LPPM |
| POST | `/api/sippm/luaran/hki/{id}/verify` | Memvalidasi dan memverifikasi sertifikat HKI/paten oleh LPPM | ✅ Admin LPPM |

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
| `is_verified_lppm` | string/bool | ❌ | — | Filter status verifikasi LPPM (`verified`/`true` atau `pending`/`false`) |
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
