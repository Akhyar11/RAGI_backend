# SippmPeriodeAkademikController

> **Modul**: SIPPM (Master Referensi)  
> **Base URL**: `/api/sippm/master/periode-akademik`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Request Headers**: `Authorization: Bearer {token}`, `Accept: application/json`, `Content-Type: application/json`  
> **Status**: Aktif  
> **Dibuat**: 2026-12-11  
> **Diperbarui**: 2026-12-11

## Ringkasan Bisnis

Mengelola rentang tanggal khusus (`tanggal_mulai` s.d. `tanggal_selesai`) per Tahun Akademik dan Semester (`tahunan`, `ganjil`, `genap`) untuk penarikan luaran IKU 5 (Publikasi, HKI/Paten, Buku, dan Hibah). Periode aktif dijaga agar **tidak saling bertumpang tindih tanggalnya** sehingga satu luaran tidak pernah terhitung ganda di dua bundle tahunan yang berbeda.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/master/periode-akademik` | Daftar periode akademik khusus IKU 5 (paginated & filterable) | ✅ `sippm.master.read` / `sippm.iku5.read` |
| POST | `/api/sippm/master/periode-akademik` | Buat periode akademik khusus baru (anti-overlap aktif) | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/periode-akademik/{id}` | Perbarui tanggal / status periode akademik khusus | ✅ `sippm.master.update` |
| DELETE | `/api/sippm/master/periode-akademik/{id}` | Hapus (soft-delete) periode akademik khusus | ✅ `sippm.master.delete` |

---

## GET /api/sippm/master/periode-akademik

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama periode, tahun akademik, semester, atau keterangan |
| `tahun_akademik` | string | ❌ | — | Filter tahun akademik (mis. `2025/2026`) |
| `semester` | string | ❌ | — | Filter `tahunan` / `ganjil` / `genap` |
| `is_active` | boolean | ❌ | — | Filter status aktif (`true` / `false`) |
| `sort_by` | string | ❌ | `created_at` / `tanggal_mulai` | Whitelist: `tahun_akademik`, `semester`, `nama_periode`, `tanggal_mulai`, `tanggal_selesai`, `is_active`, `created_at` |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar periode akademik SIPPM berhasil diambil.",
    "data": [
        {
            "id": 1,
            "tahun_akademik": "2025/2026",
            "semester": "tahunan",
            "nama_periode": "Periode IKU 5 TA 2025/2026",
            "tanggal_mulai": "2025-09-01",
            "tanggal_selesai": "2026-08-31",
            "is_active": true,
            "keterangan": "Periode standar 1 tahun akademik"
        }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 },
    "available_years": ["2024/2025", "2025/2026", "2035/2036"]
}
```

---

## POST /api/sippm/master/periode-akademik

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `tahun_akademik` | string | ✅ | Contoh: `2025/2026` |
| `semester` | string | ✅ | `tahunan`, `ganjil`, atau `genap` |
| `nama_periode` | string | ❌ | Nama tampilan periode (otomatis jika kosong) |
| `tanggal_mulai` | date | ✅ | Format `YYYY-MM-DD` |
| `tanggal_selesai` | date | ✅ | Format `YYYY-MM-DD`, wajib `>= tanggal_mulai` |
| `is_active` | boolean | ❌ | Default `true` |
| `keterangan` | string | ❌ | Catatan kebijakan periode |

### Response Error Overlap (422 Unprocessable Entity)

```json
{
    "status": "error",
    "message": "The given data was invalid.",
    "errors": {
        "tanggal_mulai": [
            "Rentang tanggal bertabrakan dengan 'Periode IKU 5 TA 2025/2026' (TA 2025/2026: 2025-09-01 s.d. 2026-08-31). Atur tanggal yang tidak tumpang tindih agar luaran tidak terhitung ganda di beberapa bundle."
        ]
    }
}
```

### Response Error Lainnya (401 / 403 / 404)

```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses untuk melihat periode akademik SIPPM."
}
```

---

## DELETE /api/sippm/master/periode-akademik/{id}

```json
{
    "status": "success",
    "message": "Periode akademik khusus IKU 5 berhasil dihapus.",
    "data": null
}
```
