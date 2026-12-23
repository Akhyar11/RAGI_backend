# MasterAsalPengadaanController

> **Modul**: SINAPRA (Sarana, Prasarana, & Aset)  
> **Base URL**: `/api/sinapra/master/asal-pengadaan`  
> **Autentikasi**: Bearer Token (Passport / Sanctum)  
> **Dibuat**: 2026-12-23  
> **Diperbarui**: 2026-12-23  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sinapra/master/asal-pengadaan` | Daftar master asal pengadaan (paginated atau `all=1`) | ✅ |
| POST | `/api/sinapra/master/asal-pengadaan` | Tambah master asal pengadaan baru | ✅ |
| GET | `/api/sinapra/master/asal-pengadaan/{id}` | Detail master asal pengadaan | ✅ |
| PUT | `/api/sinapra/master/asal-pengadaan/{id}` | Perbarui master asal pengadaan | ✅ |
| DELETE | `/api/sinapra/master/asal-pengadaan/{id}` | Hapus master asal pengadaan (soft delete) | ✅ |

---

## GET /api/sinapra/master/asal-pengadaan

Deskripsi: Mengambil daftar master data asal/sumber pengadaan aset beserta jumlah aset terhubung (`aset_count`).

### Query Parameters
- `search` (string, optional) - Pencarian kode, nama, atau keterangan.
- `is_active` (boolean, optional) - Filter status aktif (`1`/`0`/`true`/`false`).
- `all` (boolean, optional) - Jika `1`, mengembalikan seluruh record tanpa pagination.
- `sort_by` (string, default: `urutan`) - Whitelist: `id`, `kode`, `nama`, `urutan`, `is_active`, `created_at`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `asc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar master asal pengadaan berhasil diambil",
    "data": [
        {
            "id": 1,
            "kode": "YAYASAN",
            "nama": "Dana Investasi Sarpras Yayasan",
            "keterangan": "Pendanaan pengadaan barang oleh yayasan",
            "is_active": true,
            "urutan": 1,
            "aset_count": 4
        }
    ]
}
```

### Response Error
- `401 Unauthorized`: Token tidak valid.
- `403 Forbidden`: User tidak memiliki izin (`sinapra.asal_pengadaan.read`).

---

## POST /api/sinapra/master/asal-pengadaan & PUT /api/sinapra/master/asal-pengadaan/{id}

### Request Body
```json
{
    "kode": "HIBAH",
    "nama": "Hibah Kompetisi / Lembaga Mitra",
    "keterangan": "Bantuan hibah eksternal / kemitraan",
    "urutan": 2,
    "is_active": true
}
```

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `kode` | string | ✅ | Kode unik (maks 50 karakter) |
| `nama` | string | ✅ | Nama asal pengadaan (maks 150 karakter) |
| `keterangan` | string | ❌ | Deskripsi singkat |
| `urutan` | integer | ❌ | Urutan tampil |
| `is_active` | boolean | ❌ | Status aktif |

### Response Error Validasi (422 Unprocessable Entity)
```json
{
    "status": "error",
    "message": "Validasi data gagal.",
    "errors": {
        "kode": [
            "Kode asal pengadaan sudah digunakan."
        ]
    }
}
```
