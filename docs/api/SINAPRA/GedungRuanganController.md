# GedungRuanganController

> **Modul**: SINAPRA (Sarana, Prasarana, & Aset)  
> **Base URL**: `/api/sinapra`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-19  
> **Diperbarui**: 2026-10-05  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sinapra/gedung` | Listing gedung kampus dengan pagination & filter | ✅ |
| POST | `/api/sinapra/gedung` | Tambah gedung baru | ✅ |
| GET | `/api/sinapra/gedung/{id}` | Detail gedung beserta daftar ruangan | ✅ |
| PUT | `/api/sinapra/gedung/{id}` | Update data gedung | ✅ |
| DELETE | `/api/sinapra/gedung/{id}` | Soft delete gedung | ✅ |
| GET | `/api/sinapra/ruangan` | Listing ruangan dengan filter gedung/tipe/status | ✅ |
| POST | `/api/sinapra/ruangan` | Tambah ruangan baru | ✅ |
| POST | `/api/sinapra/ruangan/check-ketersediaan` | Cek ketersediaan jam ruangan | ✅ |
| GET | `/api/sinapra/ruangan/{id}` | Detail ruangan beserta daftar aset | ✅ |
| PUT | `/api/sinapra/ruangan/{id}` | Update data ruangan | ✅ |
| DELETE | `/api/sinapra/ruangan/{id}` | Soft delete ruangan | ✅ |
| GET | `/api/sinapra/ruangan/{id}/laboran` | Daftar staf laboran pada ruangan | ✅ |
| POST | `/api/sinapra/ruangan/{id}/laboran` | Penugasan laboran ke ruangan | ✅ |
| DELETE | `/api/sinapra/ruangan/{id}/laboran/{userId}` | Hapus penugasan laboran dari ruangan | ✅ |

---

## Headers Standar
- `Authorization: Bearer {token}`
- `Accept: application/json`
- `Content-Type: application/json`

---

## GET /api/sinapra/gedung

Deskripsi: Mengambil daftar gedung yang terdaftar dalam sistem.

### Query Parameters
- `search` (string, optional) - Filter pencarian kode, nama, atau alamat.
- `status` (enum: `aktif`, `renovasi`, `nonaktif`, `tidak_aktif`, optional) - Filter status gedung (mendukung `nonaktif` maupun `tidak_aktif`).
- `sort_by` (string, default: `created_at`) - Whitelist: `created_at`, `updated_at`, `kode`, `nama`, `jumlah_lantai`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `desc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.
- `page` (integer, default: 1) - Halaman data yang diambil.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar gedung berhasil diambil",
    "data": [
        {
            "id": 1,
            "kode": "GDG-A",
            "nama": "Gedung Rektorat Utama",
            "jumlah_lantai": 4,
            "alamat": "Jl. Kampus Utama No. 1",
            "tahun_bangun": 2018,
            "luas_m2": 2500.0,
            "status": "aktif",
            "ruangan_count": 12,
            "created_at": "2026-08-19T09:00:00.000000Z"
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
        "status": null,
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```

---

## GET /api/sinapra/ruangan

Deskripsi: Mengambil daftar ruangan kampus dengan relasi tipe ruangan, gedung, dan laboran.

### Query Parameters
- `search` (string, optional) - Filter pencarian kode atau nama ruangan.
- `gedung_id` (integer, optional) - Filter berdasarkan ID gedung.
- `tipe_ruangan_id` (integer, optional) - Filter relasi master tipe ruangan.
- `program_studi_id` (integer|string, optional) - Filter ruangan berdasarkan Program Studi SIAKAD (`null` atau `umum` untuk ruangan umum kampus).
- `tipe` (string, optional) - Filter kode tipe ruangan (mencakup data legacy atau relasi kode master tipe ruangan).
- `status` (enum: `aktif`, `maintenance`, `nonaktif`, `tidak_aktif`, optional) - Filter status operasional ruangan (mendukung `nonaktif` maupun `tidak_aktif`).
- `sort_by` (string, default: `created_at`) - Whitelist: `created_at`, `updated_at`, `kode`, `nama`, `kapasitas`, `lantai`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `desc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.
- `page` (integer, default: 1) - Halaman data yang diambil.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar ruangan berhasil diambil",
    "data": [
        {
            "id": 1,
            "gedung_id": 1,
            "tipe_ruangan_id": 1,
            "kode": "R-101",
            "nama": "Ruang Kuliah Teori A1",
            "lantai": 1,
            "tipe": "kelas",
            "kapasitas": 40,
            "luas_m2": 64.0,
            "ada_ac": true,
            "ada_proyektor": true,
            "ada_wifi": true,
            "program_studi_id": 1,
            "status": "aktif",
            "gedung": {
                "id": 1,
                "kode": "GDG-A",
                "nama": "Gedung Rektorat Utama"
            },
            "tipe_ruangan": {
                "id": 1,
                "kode": "KELAS",
                "nama": "Ruang Kelas Teori"
            },
            "program_studi": {
                "id": 1,
                "kode_prodi": "TI-S1",
                "nama": "S1 Teknik Informatika",
                "jenjang": "S1"
            },
            "created_at": "2026-08-19T09:00:00.000000Z",
            "updated_at": "2026-09-24T18:00:00.000000Z"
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
        "gedung_id": null,
        "tipe_ruangan_id": null,
        "tipe": null,
        "status": null,
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```

---

## POST /api/sinapra/ruangan

Deskripsi: Menambahkan data ruangan kampus baru.

### Request Body
```json
{
    "gedung_id": 1,
    "tipe_ruangan_id": 1,
    "kode": "R-102",
    "nama": "Ruang Kuliah Teori A2",
    "lantai": 1,
    "tipe": "kelas",
    "program_studi_id": 1,
    "kapasitas": 40,
    "luas_m2": 64.0,
    "ada_ac": true,
    "jumlah_ac": 2,
    "ada_proyektor": true,
    "jumlah_proyektor": 1,
    "ada_wifi": true,
    "jumlah_wifi": 1,
    "keterangan": "Dilengkapi smart TV dan sound",
    "status": "aktif"
}
```

### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Ruangan berhasil ditambahkan",
    "data": {
        "id": 2,
        "gedung_id": 1,
        "tipe_ruangan_id": 1,
        "program_studi_id": 1,
        "kode": "R-102",
        "nama": "Ruang Kuliah Teori A2",
        "lantai": 1,
        "tipe": "kelas",
        "kapasitas": 40,
        "luas_m2": 64.0,
        "ada_ac": true,
        "jumlah_ac": 2,
        "ada_proyektor": true,
        "jumlah_proyektor": 1,
        "ada_wifi": true,
        "jumlah_wifi": 1,
        "status": "aktif",
        "gedung": {
            "id": 1,
            "nama": "Gedung Rektorat Utama"
        },
        "tipe_ruangan": {
            "id": 1,
            "kode": "KELAS",
            "nama": "Ruang Kelas Teori"
        },
        "program_studi": {
            "id": 1,
            "kode_prodi": "TI-S1",
            "nama": "S1 Teknik Informatika"
        },
        "created_at": "2026-09-24T18:00:00.000000Z",
        "updated_at": "2026-09-24T18:00:00.000000Z"
    }
}
```

### Response Error (422 Unprocessable Content)
```json
{
    "status": "error",
    "message": "Validasi gagal.",
    "errors": {
        "tipe_ruangan_id": [
            "Tipe ruangan yang dipilih tidak valid."
        ]
    }
}
```

---

## GET /api/sinapra/ruangan/{id}

Deskripsi: Mengambil detail satu ruangan beserta daftar aset dan staf laboran terkait.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Detail ruangan berhasil diambil",
    "data": {
        "id": 1,
        "gedung_id": 1,
        "tipe_ruangan_id": 1,
        "kode": "R-101",
        "nama": "Ruang Kuliah Teori A1",
        "lantai": 1,
        "tipe": "kelas",
        "kapasitas": 40,
        "luas_m2": 64.0,
        "ada_ac": true,
        "ada_proyektor": true,
        "ada_wifi": true,
        "status": "aktif",
        "gedung": {
            "id": 1,
            "kode": "GDG-A",
            "nama": "Gedung Rektorat Utama"
        },
        "tipe_ruangan": {
            "id": 1,
            "kode": "KELAS",
            "nama": "Ruang Kelas Teori"
        },
        "aset": [],
        "laboran": [],
        "created_at": "2026-08-19T09:00:00.000000Z",
        "updated_at": "2026-09-24T18:00:00.000000Z"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **404 Not Found**
```json
{
    "status": "error",
    "message": "Ruangan tidak ditemukan."
}
```

---

## PUT /api/sinapra/ruangan/{id}

Deskripsi: Memperbarui data ruangan kampus.

### Request Body
```json
{
    "gedung_id": 1,
    "tipe_ruangan_id": 1,
    "kode": "R-101",
    "nama": "Ruang Kuliah Teori A1 (Renovasi)",
    "lantai": 1,
    "tipe": "kelas",
    "kapasitas": 45,
    "luas_m2": 64.0,
    "ada_ac": true,
    "ada_proyektor": true,
    "ada_wifi": true,
    "status": "aktif"
}
```

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Ruangan berhasil diperbarui",
    "data": {
        "id": 1,
        "gedung_id": 1,
        "tipe_ruangan_id": 1,
        "kode": "R-101",
        "nama": "Ruang Kuliah Teori A1 (Renovasi)",
        "lantai": 1,
        "tipe": "kelas",
        "kapasitas": 45,
        "luas_m2": 64.0,
        "ada_ac": true,
        "ada_proyektor": true,
        "ada_wifi": true,
        "status": "aktif",
        "gedung": {
            "id": 1,
            "nama": "Gedung Rektorat Utama"
        },
        "tipe_ruangan": {
            "id": 1,
            "kode": "KELAS",
            "nama": "Ruang Kelas Teori"
        },
        "created_at": "2026-08-19T09:00:00.000000Z",
        "updated_at": "2026-09-24T18:15:00.000000Z"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **404 Not Found**
```json
{
    "status": "error",
    "message": "Ruangan tidak ditemukan."
}
```
- **422 Unprocessable Content**
```json
{
    "status": "error",
    "message": "Validasi gagal.",
    "errors": {
        "nama": [
            "Nama ruangan wajib diisi."
        ]
    }
}
```

---

## DELETE /api/sinapra/ruangan/{id}

Deskripsi: Menghapus data ruangan kampus dengan mekanisme soft-delete.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Ruangan berhasil dihapus",
    "data": null
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **404 Not Found**
```json
{
    "status": "error",
    "message": "Ruangan tidak ditemukan."
}
```

---

## POST /api/sinapra/ruangan/check-ketersediaan

Deskripsi: Mengecek ketersediaan waktu/jam pemakaian ruangan untuk mencegah bentrok jadwal.

### Request Body
```json
{
    "ruangan_id": 1,
    "tanggal": "2026-08-25",
    "jam_mulai": "09:00",
    "jam_selesai": "11:00"
}
```

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Ruangan tersedia untuk dipinjam",
    "data": {
        "is_available": true
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **422 Unprocessable Content**
```json
{
    "status": "error",
    "message": "Validasi gagal.",
    "errors": {
        "jam_selesai": [
            "Jam selesai harus setelah jam mulai."
        ]
    }
}
```

---

## GET /api/sinapra/ruangan/{id}/laboran

Deskripsi: Mengambil daftar staf laboran yang ditugaskan mengelola ruangan laboratorium terkait dengan paginasi.

### Query Parameters
- `search` (string, optional) - Pencarian nama, username, atau email laboran.
- `sort_by` (string, default: `created_at`) - Whitelist: `created_at`, `name`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `desc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.
- `page` (integer, default: 1) - Halaman data yang diambil.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar laboran ruangan berhasil diambil",
    "data": [
        {
            "id": 2,
            "name": "Bayu Pratama",
            "username": "bayu_laboran",
            "email": "bayu@kampus.ac.id",
            "pivot": {
                "ruangan_id": 1,
                "user_id": 2,
                "is_primary": true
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
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **404 Not Found**
```json
{
    "status": "error",
    "message": "Ruangan tidak ditemukan."
}
```

---

## POST /api/sinapra/ruangan/{id}/laboran

Deskripsi: Menugaskan staf laboran ke suatu ruangan laboratorium.

### Request Body
```json
{
    "user_id": 2,
    "is_primary": true
}
```

### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Laboran berhasil ditugaskan ke ruangan",
    "data": {
        "id": 1,
        "ruangan_id": 1,
        "user_id": 2,
        "is_primary": true,
        "created_at": "2026-09-23T14:30:00.000000Z"
    }
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **422 Unprocessable Content**
```json
{
    "status": "error",
    "message": "Validasi gagal.",
    "errors": {
        "user_id": [
            "Pengguna laboran yang dipilih tidak valid."
        ]
    }
}
```

---

## DELETE /api/sinapra/ruangan/{id}/laboran/{userId}

Deskripsi: Menghapus penugasan laboran dari ruangan.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Penugasan laboran berhasil dihapus",
    "data": null
}
```

### Response Error
- **401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```
- **403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```
- **404 Not Found**
```json
{
    "status": "error",
    "message": "Ruangan atau penugasan laboran tidak ditemukan."
}
```

---

## Catatan
- Penghapusan gedung dan ruangan menggunakan mekanisme soft-delete (`deleted_at`).
- Data kredensial dan password tidak dikembalikan dalam response API.
