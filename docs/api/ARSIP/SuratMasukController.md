# SuratMasukController

> **Modul**: ARSIP  
> **Base URL**: `/api/arsip/surat-masuk`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-12-09  
> **Diperbarui**: 2026-12-23

Controller ini mengelola pencatatan surat eksternal yang masuk ke kampus Politeknik Indonusa Surakarta dengan workflow 2 tahap: Admin ARSIP mencatat surat masuk tanpa input disposisi (notifikasi dikirim ke Pimpinan), lalu role **Pimpinan** menunjuk 1 atau lebih pegawai/dosen SIMPEG penerima disposisi (otomatis menerbitkan PDF **Lembar Disposisi** serta mengirim notifikasi ke Admin ARSIP dan pegawai yang ditunjuk pada modul SIMPEG).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/arsip/surat-masuk` | Daftar surat masuk eksternal (filter, sort, pagination) | ✅ `arsip.surat_masuk.read` |
| GET | `/api/arsip/surat-masuk/pegawai-options` | Opsi pegawai SIMPEG untuk penunjukan disposisi & penerbitan nomor surat | ✅ `arsip.surat_masuk.read` / `arsip.surat_masuk.disposisi` / `pimpinan` |
| POST | `/api/arsip/surat-masuk` | Tambah surat masuk eksternal baru (oleh Admin ARSIP, tanpa field disposisi) | ✅ `arsip.surat_masuk.create` |
| GET | `/api/arsip/surat-masuk/{id}` | Detail surat masuk & riwayat disposisi | ✅ `arsip.surat_masuk.read` |
| PUT | `/api/arsip/surat-masuk/{id}` | Ubah metadata surat masuk (mendukung `_method=PUT` multipart; disposisi diabaikan untuk non-pimpinan) | ✅ `arsip.surat_masuk.update` |
| POST | `/api/arsip/surat-masuk/{id}/disposisi` | Tunjuk pegawai penerima disposisi, simpan perintah/catatan lain & terbitkan PDF Lembar Disposisi (khusus Pimpinan) | ✅ `pimpinan` / `arsip.surat_masuk.disposisi` |
| GET | `/api/arsip/surat-masuk/{id}/download-file` | Ambil Signed URL unduh berkas scan surat masuk | ✅ `arsip.surat_masuk.read` |
| GET | `/api/arsip/surat-masuk/{id}/download-lembar-disposisi` | Unduh / tampilkan PDF Lembar Disposisi yang telah disetujui Pimpinan | ✅ `arsip.surat_masuk.read` / `arsip.surat_masuk.disposisi` / `pimpinan` |
| DELETE | `/api/arsip/surat-masuk/{id}` | Hapus data surat masuk (soft delete) | ✅ `arsip.surat_masuk.delete` |

---

## 1. GET /api/arsip/surat-masuk

> Mengambil daftar surat masuk eksternal dengan filter, sorting, dan pagination.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan nomor agenda, nomor surat asal, asal surat, perihal, isi ringkas, catatan disposisi, atau nama/NIP/NIDN pegawai disposisi |
| `status_disposisi` | string | ❌ | — | Filter status disposisi: `belum_disposisi`, `didisposisikan`, `diproses`, `selesai` |
| `sifat_surat` | string | ❌ | — | Filter sifat surat: `biasa`, `rutin`, `penting`, `segera`, `rahasia` |
| `disposisi_pegawai_id` | integer | ❌ | — | Filter ID pegawai penerima disposisi |
| `has_file` | boolean/string | ❌ | — | Filter kelengkapan berkas (`1`/`true` atau `0`/`false`) |
| `tanggal_dari` | date | ❌ | — | Filter `tanggal_terima` minimal (`YYYY-MM-DD`) |
| `tanggal_sampai` | date | ❌ | — | Filter `tanggal_terima` maksimal (`YYYY-MM-DD`) |
| `sort_by` | string | ❌ | `tanggal_terima` | Kolom pengurutan: `id`, `nomor_agenda`, `nomor_surat_asal`, `asal_surat`, `perihal`, `tanggal_surat`, `tanggal_terima`, `sifat_surat`, `status_disposisi`, `disposisi_at`, `created_at` |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` / `desc` (alias `sort_dir`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (`1`–`100`) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar surat masuk berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "nomor_agenda": "SM/ARSIP/2026/0001",
      "nomor_surat_asal": "0412/LL6/KL.01/2026",
      "asal_surat": "LLDIKTI Wilayah VI Jawa Tengah",
      "tanggal_surat": "2026-12-08",
      "tanggal_terima": "2026-12-09",
      "perihal": "Undangan Rapat Koordinasi Mutu Perguruan Tinggi",
      "sifat_surat": "penting",
      "isi_ringkas": "Mohon menugaskan 1 perwakilan dosen.",
      "file_surat_path": "arsip/surat-masuk/2026/12/sample.pdf",
      "file_surat_url": "http://127.0.0.1:8000/api/files/view?path=arsip%2Fsurat-masuk%2F2026%2F12%2Fsample.pdf&signature=...",
      "has_file": true,
      "disposisi_pegawai_id": 12,
      "disposisi_catatan": "Mohon menghadiri acara dan melaporkan hasilnya.",
      "status_disposisi": "didisposisikan",
      "disposisi_at": "2026-12-09T05:30:00.000000Z",
      "disposisi_pegawai": {
        "id": 12,
        "nama_lengkap": "Dr. Budi Santoso",
        "nip": "198501012010011001",
        "nidn": "0601018501"
      }
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1,
    "from": 1,
    "to": 1
  },
  "filters": {
    "search": null,
    "status_disposisi": null,
    "sifat_surat": null,
    "disposisi_pegawai_id": null,
    "sort_by": "tanggal_terima",
    "sort_order": "desc"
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

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melihat daftar surat masuk."
}
```

---

## 2. GET /api/arsip/surat-masuk/pegawai-options

> Mengambil daftar opsi pegawai aktif dari `simpeg_pegawai` untuk dropdown penunjukan disposisi oleh Admin Arsip.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan nama lengkap, NIP, NIDN, atau NUPTK |
| `limit` | integer | ❌ | `25` | Maksimal jumlah data (1–50) |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar pegawai berhasil dimuat.",
  "data": [
    {
      "id": 12,
      "nama_lengkap": "Dr. Budi Santoso",
      "nip": "198501012010011001",
      "nidn": "0601018501",
      "nuptk": "1234567890123456",
      "unit_kerja": "D3 Teknologi Informasi",
      "jabatan": "Lektor"
    }
  ]
}
```

### Response Error

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengambil daftar pegawai."
}
```

---

## 3. POST /api/arsip/surat-masuk

> Mencatat surat masuk eksternal baru (`nomor_agenda` dibuat otomatis dengan format `SM/ARSIP/{YYYY}/{NNNN}`). Dapat langsung disertai penunjukan 1 pegawai disposisi ataupun tanpa disposisi terlebih dahulu.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `multipart/form-data` / `application/json` | ✅ |

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `nomor_surat_asal` | string (max 150) | ✅ | Nomor surat resmi dari instansi pengirim |
| `asal_surat` | string (max 200) | ✅ | Nama instansi / pengirim eksternal |
| `tanggal_surat` | date | ✅ | Tanggal yang tertera pada surat eksternal |
| `tanggal_terima` | date | ✅ | Tanggal surat diterima di kampus |
| `perihal` | string (max 255) | ✅ | Perihal / ringkasan pokok surat |
| `sifat_surat` | string | ❌ | Default `biasa` (`biasa`, `rutin`, `penting`, `segera`, `rahasia`) |
| `isi_ringkas` | string | ❌ | Uraian singkat isi surat |
| `disposisi_pegawai_id` | integer | ❌ | ID pegawai dari `simpeg_pegawai` jika langsung didisposisikan |
| `disposisi_catatan` | string | ❌ | Instruksi/tugas disposisi untuk pegawai |
| `file_surat` | file | ❌ | Berkas scan surat (`pdf,jpg,jpeg,png`, maks 10 MB) |

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Surat masuk eksternal berhasil dicatat ke dalam agenda arsip.",
  "data": {
    "id": 1,
    "nomor_agenda": "SM/ARSIP/2026/0001",
    "nomor_surat_asal": "0412/LL6/KL.01/2026",
    "asal_surat": "LLDIKTI Wilayah VI Jawa Tengah",
    "status_disposisi": "belum_disposisi"
  }
}
```

### Response Error

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk menambah surat masuk."
}
```

* **422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "errors": {
    "nomor_surat_asal": ["Nomor surat asli dari pengirim wajib diisi."]
  }
}
```

---

## 4. GET /api/arsip/surat-masuk/{id}

> Mengambil detail surat masuk beserta data pegawai penerima disposisi dan status tindak lanjut.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail surat masuk berhasil dimuat.",
  "data": {
    "id": 1,
    "nomor_agenda": "SM/ARSIP/2026/0001",
    "nomor_surat_asal": "0412/LL6/KL.01/2026",
    "asal_surat": "LLDIKTI Wilayah VI Jawa Tengah",
    "status_disposisi": "didisposisikan"
  }
}
```

### Response Error

* **404 Not Found**
```json
{
  "status": "error",
  "message": "Data surat masuk tidak ditemukan."
}
```

---

## 5. PUT /api/arsip/surat-masuk/{id}

> Memperbarui metadata surat masuk, berkas scan, atau pegawai disposisi. Untuk unggah file ulang, kirim request `POST` dengan parameter `_method=PUT`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Request Body

```json
{
  "nomor_surat_asal": "0412/LL6/KL.01/2026",
  "asal_surat": "LLDIKTI Wilayah VI Jawa Tengah",
  "perihal": "Revisi Undangan Rapat Koordinasi",
  "sifat_surat": "penting"
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data surat masuk berhasil diperbarui.",
  "data": {
    "id": 1,
    "nomor_agenda": "SM/ARSIP/2026/0001"
  }
}
```

### Response Error

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengubah data surat masuk."
}
```

* **404 Not Found**
```json
{
  "status": "error",
  "message": "Data surat masuk tidak ditemukan."
}
```

---

## 6. POST /api/arsip/surat-masuk/{id}/disposisi

> Menunjuk atau memperbarui 1 atau lebih pegawai/dosen sebagai penerima disposisi dan catatan penugasan. Endpoint ini **khusus untuk role `pimpinan`** (pemegang permission `arsip.surat_masuk.disposisi` atau `superadmin`/`admin`). Setelah disimpan, notifikasi dikirim kembali ke Admin ARSIP dan ke seluruh pegawai yang ditunjuk pada tab **Surat Masuk** di halaman Penomoran Surat Pegawai (SIMPEG) serta Mobile App.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
  "disposisi_pegawai_ids": [12, 15],
  "tanggal_acara": "2026-12-04",
  "disposisi_catatan": "Mohon menghadiri undangan sebagai perwakilan kampus dan kirim notulen.",
  "disposisi_catatan_lain": "Pengajuan WP 2 -> 15 orang.",
  "disposisi_ttd_signature": "data:image/png;base64,iVBORw0KGgoAAA..."
}
```

Atau tetap mendukung format tunggal legacy `"disposisi_pegawai_id": 12` bila `disposisi_pegawai_ids` tidak dikirim, serta unggah file opsional `disposisi_ttd_file` (PNG/JPG maks 2 MB) bila tidak menggunakan `disposisi_ttd_signature`. Setelah disetujui Pimpinan, sistem otomatis menyimpan tanda tangan pimpinan secara privat dan menghasilkan berkas PDF **Lembar Disposisi** (`lembar_disposisi_path`, `lembar_disposisi_url`, `has_lembar_disposisi`) di storage privat.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Disposisi surat masuk berhasil ditetapkan, Lembar Disposisi diterbitkan, dan dikirim ke Admin Arsip serta pegawai bersangkutan.",
  "data": {
    "id": 1,
    "nomor_agenda": "SM/ARSIP/2026/0001",
    "disposisi_pegawai_id": 12,
    "disposisi_pegawai_ids": [12, 15],
    "status_disposisi": "didisposisikan",
    "disposisi_catatan": "Mohon menghadiri undangan sebagai perwakilan kampus dan kirim notulen.",
    "disposisi_catatan_lain": "Pengajuan WP 2 -> 15 orang.",
    "has_disposisi_ttd": true,
    "disposisi_ttd_path": "arsip/disposisi-ttd/2026/12/uuid.png",
    "disposisi_ttd_url": "http://127.0.0.1:8000/api/files/view?path=arsip%2Fdisposisi-ttd%2F2026%2F12%2Fuuid.png&signature=...",
    "has_lembar_disposisi": true,
    "lembar_disposisi_path": "arsip/lembar-disposisi/2026/12/uuid.pdf",
    "lembar_disposisi_url": "http://127.0.0.1:8000/api/files/view?path=arsip%2Flembar-disposisi%2F2026%2F12%2Fuuid.pdf&signature=...",
    "disposisi_pegawais": [
      {
        "id": 12,
        "nama_lengkap": "Dr. Budi Santoso"
      },
      {
        "id": 15,
        "nama_lengkap": "Dr. Bella Dosen"
      }
    ]
  }
}
```

### Response Error

* **403 Forbidden (Non-Pimpinan / Admin ARSIP)**
```json
{
  "status": "error",
  "message": "Hanya Pimpinan yang memiliki hak akses untuk melakukan disposisi surat masuk."
}
```

* **422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Silakan pilih minimal 1 pegawai/dosen penerima disposisi.",
  "errors": {
    "disposisi_pegawai_ids": ["Silakan pilih minimal 1 pegawai/dosen penerima disposisi."]
  }
}
```

---

## 7. GET /api/arsip/surat-masuk/{id}/download-file

> Membuat Signed URL sementara (15 menit) untuk mengunduh/melihat berkas scan surat masuk yang tersimpan di disk privat.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Tautan unduh berkas surat masuk berhasil dibuat.",
  "data": {
    "nomor_agenda": "SM/ARSIP/2026/0001",
    "download_url": "http://127.0.0.1:8000/api/files/view?path=arsip%2Fsurat-masuk%2F2026%2F12%2Fsample.pdf&signature=...",
    "expires_in_minutes": 15
  }
}
```

### Response Error

* **404 Not Found**
```json
{
  "status": "error",
  "message": "Berkas scan surat masuk belum diunggah."
}
```

---

## 8. GET /api/arsip/surat-masuk/{id}/download-lembar-disposisi

> Mengunduh atau menampilkan dokumen PDF **Lembar Disposisi** resmi yang otomatis diterbitkan setelah disposisi disetujui Pimpinan (menyematkan tanda tangan digital Direktur/Pimpinan bila tersedia di `simpeg_tanda_tangan`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/pdf, application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `download` | boolean/integer | ❌ | `0` | Kirim `1` untuk header `Content-Disposition: attachment` |

### Response Sukses (200 OK)

Mengembalikan stream biner PDF (`Content-Type: application/pdf`).

### Response Error

* **400 Bad Request (Belum Disetujui Pimpinan)**
```json
{
  "status": "error",
  "message": "Lembar Disposisi belum tersedia karena surat masuk belum disetujui/didisposisikan oleh Pimpinan."
}
```

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengunduh Lembar Disposisi surat masuk."
}
```

* **404 Not Found**
```json
{
  "status": "error",
  "message": "Data surat masuk tidak ditemukan."
}
```

---

## 9. DELETE /api/arsip/surat-masuk/{id}

> Menghapus data surat masuk secara lunak (*soft delete*).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data surat masuk berhasil dihapus.",
  "data": null
}
```

### Response Error

* **403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk menghapus data surat masuk."
}
```

* **404 Not Found**
```json
{
  "status": "error",
  "message": "Data surat masuk tidak ditemukan."
}
```
