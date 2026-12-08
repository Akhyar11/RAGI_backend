# RubrikIndikatorController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/rubrik`  
> **Autentikasi**: Bearer Token (Passport)  
> **Dibuat**: 2026-12-08  
> **Diperbarui**: 2026-12-08  

Controller ini mengelola master indikator & rubrik penilaian desk evaluation proposal oleh Kaprodi dan Admin LPPM (`sippm_rubrik_indikator`), lengkap dengan filter status aktif, tipe reviewer, serta validasi otorisasi RBAC dinamis (`sippm.rubrik.read|create|update|delete`, `sippm.reviewer.read`, `sippm.proposal.finalize`).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/rubrik` | Mengambil daftar indikator rubrik penilaian (paginated & filterable) | ✅ Bearer |
| POST | `/api/sippm/rubrik` | Menambahkan indikator rubrik penilaian baru | ✅ Bearer |
| GET | `/api/sippm/rubrik/{rubrik}` | Mengambil detail indikator rubrik | ✅ Bearer |
| PUT | `/api/sippm/rubrik/{rubrik}` | Memperbarui indikator rubrik penilaian | ✅ Bearer |
| DELETE | `/api/sippm/rubrik/{rubrik}` | Menghapus indikator rubrik penilaian | ✅ Bearer |

---

## 1. GET /api/sippm/rubrik

> Mengambil daftar indikator rubrik penilaian dengan dukungan filter `search`, `tipe_reviewer`, `is_active` (alias `status`), `sort_by` (alias `orderBy`), `sort_order` (alias `orderDir`), dan `per_page` (alias `limit`, maks 100).

### Headers

| Header | Value | Deskripsi |
|---|---|---|
| `Authorization` | `Bearer {token}` | Token akses Passport pengguna |
| `Accept` | `application/json` | Format respons |

### Query Parameters

| Parameter | Default | Deskripsi |
|---|---|---|
| `search` | - | Pencarian pada `nama_indikator` dan `deskripsi` |
| `tipe_reviewer` | - | Filter tipe reviewer (`kaprodi` \| `admin`) |
| `is_active` | - | Filter status aktif (`1`/`0` atau `true`/`false`; alias `status`: `active`/`inactive`) |
| `sort_by` | `created_at` | Kolom pengurutan (alias `orderBy`) |
| `sort_order` | `desc` | Arah pengurutan `asc` \| `desc` (alias `orderDir`) |
| `per_page` | `15` | Jumlah data per halaman (maks `100`, alias `limit`) |
| `page` | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data rubrik indikator berhasil diambil",
    "data": [
        {
            "id": 1,
            "tipe_reviewer": "kaprodi",
            "nama_indikator": "Kesesuaian Roadmap Penelitian Prodi",
            "deskripsi": "Relevansi topik usulan dengan peta jalan riset program studi",
            "bobot": 30,
            "skor_minimal_default": 70,
            "is_active": true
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
        "tipe_reviewer": null,
        "is_active": null,
        "sort_by": null,
        "sort_order": null
    }
}
```

### Response Error

- **401 Unauthorized**: `{"status": "error", "message": "Unauthenticated."}`
- **403 Forbidden**: `{"status": "error", "message": "Anda tidak memiliki hak akses untuk melihat rubrik penilaian."}`

---

## 2. POST /api/sippm/rubrik

> Membuat indikator rubrik penilaian baru (memerlukan permission `sippm.rubrik.create`).

### Request Body

```json
{
    "tipe_reviewer": "admin",
    "nama_indikator": "Kualitas Metodologi & Kebaruan",
    "deskripsi": "Ketepatan metode dan state of the art",
    "bobot": 35,
    "skor_minimal_default": 75,
    "is_active": true
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Rubrik indikator berhasil dibuat",
    "data": {
        "id": 2,
        "tipe_reviewer": "admin",
        "nama_indikator": "Kualitas Metodologi & Kebaruan",
        "bobot": 35,
        "skor_minimal_default": 75,
        "is_active": true
    }
}
```

### Response Error

- **403 Forbidden**: `{"status": "error", "message": "This action is unauthorized."}`
- **422 Unprocessable Entity**: `{"status": "error", "message": "The given data was invalid.", "errors": {"nama_indikator": ["..."]}}`

---

## 3. GET /api/sippm/rubrik/{rubrik}

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Detail rubrik indikator berhasil diambil",
    "data": {
        "id": 1,
        "tipe_reviewer": "kaprodi",
        "nama_indikator": "Kesesuaian Roadmap Penelitian Prodi",
        "bobot": 30,
        "skor_minimal_default": 70,
        "is_active": true
    }
}
```

### Response Error

- **403 Forbidden** / **404 Not Found**: `{"status": "error", "message": "..."}`

---

## 4. PUT /api/sippm/rubrik/{rubrik}

> Memperbarui indikator rubrik penilaian (memerlukan permission `sippm.rubrik.update`).

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Rubrik indikator berhasil diperbarui",
    "data": {
        "id": 1,
        "nama_indikator": "Kesesuaian Roadmap Penelitian Prodi",
        "bobot": 35,
        "is_active": true
    }
}
```

---

## 5. DELETE /api/sippm/rubrik/{rubrik}

> Menghapus indikator rubrik penilaian (memerlukan permission `sippm.rubrik.delete`).

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Rubrik indikator berhasil dihapus",
    "data": null
}
```

### Response Error

- **401 Unauthorized** / **403 Forbidden** / **404 Not Found**: `{"status": "error", "message": "..."}`
