# PembayaranMahasiswaPotonganController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu/pembayaran-mahasiswa`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-10-28  
> **Diperbarui**: 2026-12-26

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/potongan` | Daftar potongan mahasiswa | ✅ |
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/potongan/{id}` | Detail potongan mahasiswa | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/potongan` | Tambah potongan dan aplikasikan ke tagihan | ✅ |
| DELETE | `/api/v1/sikeu/pembayaran-mahasiswa/potongan/{id}` | Batalkan potongan | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/potongan/batch-delete` | Batalkan banyak potongan mahasiswa sekaligus & balik saldo/jurnal | ✅ `sikeu.master.manage` |

---

## GET /api/v1/sikeu/pembayaran-mahasiswa/potongan

> Mengambil daftar potongan mahasiswa dengan pagination, pencarian, dan filter. Setiap item menyertakan referensi arsip `nomor_surat_arsip_id` (`integer|null`) dan `nomor_surat_arsip` (`string|null`).

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama potongan, nama mahasiswa, NIM, nomor SK, atau keterangan |
| `status` | string | ❌ | `all` | Filter status: `aktif`, `nonaktif`, atau `all` |
| `tipe_referensi` | string | ❌ | `all` | Filter: `mahasiswa`, `calon_mahasiswa`, atau `all` |
| `sort_by` | string | ❌ | `created_at` | Kolom urutan (`id`, `created_at`, `nilai_potongan`, `nama_mahasiswa`, `nama_potongan`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar potongan mahasiswa berhasil dimuat",
    "data": [
        {
            "id": 1,
            "mahasiswa_id": 10,
            "calon_mahasiswa_id": null,
            "is_calon_mahasiswa": false,
            "tipe_referensi": "mahasiswa",
            "nim": "B23064",
            "nama_mahasiswa": "SILVI HINDUN MAYROHMAH",
            "prodi": "Teknologi Rekayasa Perangkat Lunak",
            "nama_potongan": "Potongan Prestasi",
            "tipe_potongan": "nominal",
            "nilai_potongan": 1000000,
            "total_terpotong_tagihan": 1000000,
            "jumlah_tagihan_dipotong": 1,
            "nomor_sk": "SK/REK/2026/045",
            "nomor_surat_arsip_id": 123,
            "nomor_surat_arsip": "B/123/UNIV/X/2026",
            "keterangan": "Berdasarkan surat keputusan",
            "status": "aktif",
            "diinput_oleh_nama": "Admin Keuangan",
            "created_at": "2026-12-26 10:00",
            "tagihan_list": []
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
    "summary": {
        "total_potongan": 1,
        "total_aktif": 1,
        "total_nominal_terpotong": 1000000,
        "total_mahasiswa": 1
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
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

---

## GET /api/v1/sikeu/pembayaran-mahasiswa/potongan/{id}

> Mengambil detail potongan mahasiswa beserta daftar tagihan terdampak dan referensi arsip `nomor_surat_arsip_id` (`integer|null`) serta `nomor_surat_arsip` (`string|null`).

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Detail potongan mahasiswa berhasil dimuat",
    "data": {
        "id": 1,
        "mahasiswa_id": 10,
        "calon_mahasiswa_id": null,
        "is_calon_mahasiswa": false,
        "tipe_referensi": "mahasiswa",
        "nim": "B23064",
        "nama_mahasiswa": "SILVI HINDUN MAYROHMAH",
        "prodi": "Teknologi Rekayasa Perangkat Lunak",
        "nama_potongan": "Potongan Prestasi",
        "tipe_potongan": "nominal",
        "nilai_potongan": 1000000,
        "nomor_sk": "SK/REK/2026/045",
        "nomor_surat_arsip_id": 123,
        "nomor_surat_arsip": "B/123/UNIV/X/2026",
        "keterangan": "Berdasarkan surat keputusan",
        "status": "aktif",
        "diinput_oleh_nama": "Admin Keuangan",
        "created_at": "2026-12-26 10:00:00",
        "tagihan_list": []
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
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data potongan mahasiswa tidak ditemukan."
}
```

---

## POST /api/v1/sikeu/pembayaran-mahasiswa/potongan

> Menambahkan potongan wajib dan mengaplikasikannya langsung ke tagihan terpilih. Nomor surat dari Modul Arsip wajib diisi.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Query Parameters
| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Pencarian |
| `status` | string | ❌ | all | Filter status |
| `tipe_referensi` | string | ❌ | all | Filter tipe referensi |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc`/`desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah per halaman (maks. 100) |

### Request Body
```json
{
    "mahasiswa_id": 10,
    "calon_mahasiswa_id": null,
    "is_calon_mahasiswa": false,
    "tipe_referensi": "mahasiswa",
    "nama_potongan": "Potongan Wajib",
    "nomor_sk": null,
    "nomor_surat_arsip_id": 123,
    "nomor_surat_arsip": "B/123/UNIV/X/2026",
    "keterangan": "Berdasarkan surat keputusan",
    "status": "aktif",
    "target_bills": [
        {
            "tagihan_id": 456,
            "nominal_potongan": 1000000,
            "mode_potongan": "nominal"
        }
    ]
}
```

### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Potongan \"Potongan Wajib\" berhasil disimpan dan diterapkan pada 1 tagihan.",
    "data": {
        "potongan": {},
        "total_nominal_potongan": 1000000,
        "impacted_bills": []
    }
}
```

### Response Error
**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi data potongan mahasiswa gagal.",
    "errors": {
        "nomor_surat_arsip_id": ["Nomor surat dari Modul Arsip wajib diisi untuk potongan wajib."]
    }
}
```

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
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data potongan mahasiswa tidak ditemukan."
}
```

---

## POST `/api/v1/sikeu/pembayaran-mahasiswa/potongan/batch-delete`

> Membatalkan banyak potongan mahasiswa sekaligus (maks. 100 ID) serta mengembalikan saldo tagihan, Virtual Account, dan jurnal pembalik potongan. Memerlukan izin `sikeu.master.manage` (atau Admin/Super Admin).

### Request Body

```json
{
    "ids": [1, 2]
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "2 potongan mahasiswa berhasil dibatalkan dan saldo tagihan telah disesuaikan kembali.",
    "data": null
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
    "message": "Anda tidak memiliki izin menghapus potongan mahasiswa."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi penghapusan potongan gagal.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus potongan mahasiswa terpilih."
}
```

### Catatan

- Perubahan pada `sikeu_potongan_mahasiswa`, `sikeu_potongan_tagihan`, `sikeu_tagihan_mahasiswa`, `sikeu_virtual_account`, dan jurnal pembalik dicatat ke `core_audit_logs`.
