# MasterJenisCutiController

> **Modul**: SIMPEG (Sistem Informasi Manajemen Kepegawaian)  
> **Base URL**: `/api/simpeg/master-jenis-cuti`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-09-14  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/simpeg/master-jenis-cuti` | Mengambil daftar jenis cuti/izin dengan pagination, pencarian, dan filter | ✅ User / Admin SIMPEG |
| POST | `/api/simpeg/master-jenis-cuti` | Menambahkan jenis izin/cuti baru | ✅ Admin SDM |
| GET | `/api/simpeg/master-jenis-cuti/{id}` | Mengambil rincian jenis izin/cuti | ✅ User / Admin SIMPEG |
| PUT | `/api/simpeg/master-jenis-cuti/{id}` | Memperbarui data jenis izin/cuti | ✅ Admin SDM |
| DELETE | `/api/simpeg/master-jenis-cuti/{id}` | Menghapus jenis izin/cuti (hard delete dengan proteksi relasi) | ✅ Admin SDM |

---

## GET /api/simpeg/master-jenis-cuti

> Mengambil daftar master jenis izin & cuti pegawai (durasi ditetapkan & fleksibel).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama, kode, atau keterangan |
| `tipe_durasi` | string | ❌ | — | Filter tipe durasi: `ditetapkan` atau `fleksibel` |
| `is_active` | boolean | ❌ | — | Filter status aktif (`1` / `0` atau `true` / `false`) |
| `all` | boolean | ❌ | `false` | Ambil semua data tanpa pagination (misal untuk dropdown) |
| `sort_by` | string | ❌ | `urutan` | Whitelist: `id`, `nama`, `kode`, `tipe_durasi`, `durasi_hari`, `urutan`, `created_at` |
| `sort_order` | string | ❌ | `asc` | `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Limit data per halaman |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data retrieved successfully",
    "data": [
        {
            "id": 1,
            "nama": "Izin Menikah",
            "kode": "IZIN_MENIKAH",
            "tipe_durasi": "ditetapkan",
            "durasi_hari": 14,
            "satuan": "hari",
            "lampiran_wajib": false,
            "keterangan": "Izin melangsungkan pernikahan pegawai. Durasi 14 hari.",
            "is_active": true,
            "created_at": "2026-09-14T11:00:00.000000Z",
            "updated_at": "2026-09-14T11:00:00.000000Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "last_page": 1,
        "from": 1,
        "to": 1
    }
}
```

---

## POST /api/simpeg/master-jenis-cuti

> Menambahkan data master jenis cuti / izin baru.

### Request Body

```json
{
    "nama": "Izin Khitanan Anak",
    "kode": "IZIN_KHITAN",
    "tipe_durasi": "ditetapkan",
    "durasi_hari": 3,
    "satuan": "hari",
    "lampiran_wajib": false,
    "keterangan": "Izin khitanan anak kandung pegawai.",
    "urutan": 1,
    "is_active": true
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Master jenis cuti berhasil ditambahkan",
    "data": {
        "id": 7,
        "nama": "Izin Khitanan Anak",
        "kode": "IZIN_KHITAN",
        "tipe_durasi": "ditetapkan",
        "durasi_hari": 3,
        "satuan": "hari",
        "lampiran_wajib": false,
        "keterangan": "Izin khitanan anak kandung pegawai.",
        "is_active": true,
        "created_at": "2026-09-14T11:25:00.000000Z",
        "updated_at": "2026-09-14T11:25:00.000000Z"
    }
}
```

---

## DELETE /api/simpeg/master-jenis-cuti/{id}

> Menghapus data master jenis cuti / izin.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Master jenis cuti 'Cuti Menikah Anak' berhasil dihapus."
}
```

### Response Error (422 Unprocessable Content)

```json
{
    "status": "error",
    "message": "Master jenis cuti 'Cuti Tahunan' tidak dapat dihapus karena masih digunakan dalam riwayat pengajuan cuti pegawai."
}
```

### Response Error (404 Not Found)

```json
{
    "status": "error",
    "message": "Data tidak ditemukan."
}
```

### Catatan Penting
- Endpoint `DELETE` menerapkan **hard-delete** dengan proteksi integritas relasi. Data master jenis cuti yang masih memiliki riwayat permohonan di tabel `simpeg_pengajuan_cuti` akan ditolak dengan kode status 422. Jika belum pernah digunakan, data akan dihapus permanen dari basis data.
