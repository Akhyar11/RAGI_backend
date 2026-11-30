# BerkasRequirementController

> **Modul**: SPMB / **Base URL**: `/api/spmb/master/berkas-requirement` / **Autentikasi**: Bearer Token / **Dibuat/Diperbarui**: 2026-11-30

Mengelola **persyaratan berkas per jalur masuk** (`spmb_berkas_requirement`). Persyaratan aktif dan `wajib` menentukan dokumen yang harus diunggah calon mahasiswa sebelum finalisasi pendaftaran. `jenis_dokumen` adalah slug dari `label` dan dipakai sebagai kunci pencocokan unggahan.

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST/PUT |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/spmb/master/berkas-requirement` | Daftar persyaratan (berpaginasi, filter `jalur_masuk_id`, `is_active`, `search`) | Publik |
| POST | `/api/spmb/master/berkas-requirement` | Tambah persyaratan (satu baris atau banyak jalur × label) | ✅ `spmb.manage` |
| GET | `/api/spmb/master/berkas-requirement/{id}` | Detail | ✅ |
| PUT | `/api/spmb/master/berkas-requirement/{id}` | Ubah satu baris | ✅ |
| DELETE | `/api/spmb/master/berkas-requirement/{id}` | Hapus lunak | ✅ |

## POST `/api/spmb/master/berkas-requirement`

### Mode tunggal

Body: `jalur_masuk_id` (wajib, ada di `spmb_jalur_masuk`), `label` (wajib, maks 255), `wajib` (boolean), `is_active` (boolean), `urutan` (opsional; default max urutan jalur + 1), `jenis_dokumen` (opsional; default slug label).

**201 Created**
```json
{
    "status": "success",
    "message": "Berkas requirement berhasil ditambahkan.",
    "data": { "id": 1, "jalur_masuk_id": 1, "jenis_dokumen": "akta-lahir", "label": "Akta Lahir", "wajib": true, "urutan": 1, "is_active": true }
}
```

### Mode banyak (jalur × label)

Aktif bila body memuat `jalur_masuk_ids` atau `items`. Backend membuat **satu baris per kombinasi jalur × label** dalam satu transaksi; `urutan` bertambah berurutan per jalur sesuai urutan `items`.

| Field | Tipe | Aturan |
|---|---|---|
| `jalur_masuk_ids` | array<int> | wajib, 1–50, tanpa duplikat, id harus ada |
| `items` | array<object> | wajib, 1–50 |
| `items.*.label` | string | wajib, 3–255 karakter |
| `items.*.wajib` | boolean | wajib (diatur per label) |
| `is_active` | boolean | wajib, berlaku untuk semua baris |

Batas total 200 kombinasi (`jalur_masuk_ids` × `items`) per permintaan; lebih dari itu ditolak 422.

Kombinasi dilewati (tidak ditimpa) dan dilaporkan pada `dilewati` dengan `alasan`: `sudah_ada` (slug sudah ada pada jalur), `terhapus` (ada sebagai baris terhapus lunak), `duplikat_input` (slug kembar di dalam permintaan).

Aksi dicatat pada audit log (`SPMB` / `berkas_requirement_dibuat_massal`).

Contoh request:
```json
{
    "jalur_masuk_ids": [1, 2],
    "items": [
        { "label": "Ijazah SMA", "wajib": true },
        { "label": "Rapor Semester 1", "wajib": false }
    ],
    "is_active": true
}
```

**201 Created**
```json
{
    "status": "success",
    "message": "4 syarat berkas berhasil ditambahkan.",
    "data": {
        "dibuat": [
            { "id": 10, "jalur_masuk_id": 1, "jenis_dokumen": "ijazah-sma", "label": "Ijazah SMA", "wajib": true, "urutan": 1, "is_active": true }
        ],
        "dilewati": [
            { "jalur_masuk_id": 2, "label": "Ijazah SMA", "jenis_dokumen": "ijazah-sma", "alasan": "sudah_ada" }
        ],
        "ringkasan": { "total": 4, "dibuat": 3, "dilewati": 1 }
    }
}
```

## Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```

**403 Forbidden** (tidak memiliki `spmb.manage`)
```json
{ "status": "error", "message": "Akses ditolak." }
```

**422 Unprocessable Entity** (validasi gagal)
```json
{
    "status": "error",
    "message": "The jalur masuk ids field is required.",
    "errors": { "jalur_masuk_ids": ["The jalur masuk ids field is required."] }
}
```

**422 Unprocessable Entity** (mode banyak, seluruh kombinasi dilewati)
```json
{
    "status": "error",
    "message": "Semua kombinasi jalur dan label sudah ada.",
    "errors": {
        "items": ["Semua kombinasi jalur dan label yang diajukan sudah ada atau terhapus."],
        "dilewati": [
            { "jalur_masuk_id": 1, "label": "KTP", "jenis_dokumen": "ktp", "alasan": "sudah_ada" }
        ]
    }
}
```
