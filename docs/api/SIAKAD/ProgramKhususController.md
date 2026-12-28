# ProgramKhususController

> **Modul**: SIAKAD  
> **Base URL**: `/api/v1/siakad/program-khusus`  
> **Autentikasi**: Bearer Token (Sanctum) — Permission `siakad.master.manage`  
> **Dibuat**: 2026-12-19  
> **Diperbarui**: 2026-12-19

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/program-khusus` | Daftar master program khusus | ✅ `siakad.master.manage` |

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan kode atau nama |
| `is_active` | boolean | ❌ | — | Filter status aktif |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan (`id`, `kode`, `nama`, `created_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data program khusus berhasil dimuat.",
    "data": [
        {
            "id": 1,
            "kode": "RPL",
            "nama": "Rekognisi Pembelajaran Lampau (RPL)",
            "is_active": true,
            "created_at": "2026-12-19T02:00:00.000000Z",
            "updated_at": "2026-12-19T02:00:00.000000Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 3,
        "last_page": 1,
        "from": 1,
        "to": 3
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

> Catatan: Parameter query `per_page`, `sort_by`, dan `sort_order` menggunakan clamping/fallback ke nilai default sehingga tidak mengembalikan `422`.
>
> Daftar kode master pada `ProgramKhususSeeder` (idempoten via `updateOrCreate`): `RPL` (`is_active = false`, kompatibilitas FK), `RPL_PEROLEHAN`, `RPL_TRANSFER`, `K2`, `K3`, `PINDAHAN`, `PETANG`, dan `VHS`.
