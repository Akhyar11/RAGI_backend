# StandarIku5ProdiController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/iku5-bundles`, `/api/sippm/iku5-standards`, `/api/sippm/iku5-monitoring`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-01  
> **Diperbarui**: 2026-12-11

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/iku5-bundles` | Daftar bundle target IKU 5 tahunan (Admin Prodi hanya melihat status `published`) | ✅ Admin LPPM / Prodi |
| POST | `/api/sippm/iku5-bundles` | Buat bundle target IKU 5 tahunan & otomatis isi seluruh Prodi aktif SIAKAD | ✅ Admin LPPM (`sippm.iku5.create`) |
| GET | `/api/sippm/iku5-bundles/{id}` | Detail bundle beserta target & realisasi seluruh Prodi (read-only lintas prodi) | ✅ Admin LPPM / Prodi |
| PUT | `/api/sippm/iku5-bundles/{id}` | Perbarui nama, tahun akademik, atau keterangan bundle | ✅ Admin LPPM (`sippm.iku5.update`) |
| DELETE | `/api/sippm/iku5-bundles/{id}` | Hapus bundle target IKU 5 | ✅ Admin LPPM (`sippm.iku5.delete`) |
| POST | `/api/sippm/iku5-bundles/{id}/sync-prodi` | Sinkronkan Program Studi aktif SIAKAD baru ke dalam bundle | ✅ Admin LPPM (`sippm.iku5.update`) |
| POST | `/api/sippm/iku5-bundles/{id}/publish` | Publikasikan bundle (ditolak HTTP 422 jika ada Prodi belum diatur) | ✅ Admin LPPM (`sippm.iku5.update`) |
| POST | `/api/sippm/iku5-bundles/{id}/unpublish` | Kembalikan bundle ke status Draft | ✅ Admin LPPM (`sippm.iku5.update`) |
| GET | `/api/sippm/iku5-standards` | Daftar target IKU 5 per prodi | ✅ Admin LPPM / Prodi |
| POST | `/api/sippm/iku5-standards` | Simpan / perbarui (upsert) target 1 Prodi di dalam bundle (`is_configured=true`) | ✅ Admin LPPM (`sippm.iku5.create`) |
| GET | `/api/sippm/iku5-standards/{id}` | Detail 1 baris target IKU 5 prodi | ✅ Admin LPPM / Prodi |
| PUT | `/api/sippm/iku5-standards/{id}` | Perbarui 1 baris target IKU 5 prodi | ✅ Admin LPPM (`sippm.iku5.update`) |
| DELETE | `/api/sippm/iku5-standards/{id}` | Hapus 1 baris target IKU 5 prodi | ✅ Admin LPPM (`sippm.iku5.delete`) |
| GET | `/api/sippm/iku5-monitoring` | Agregasi real-time Target (bundle `published`) vs Realisasi seluruh Prodi | ✅ Admin LPPM / Prodi |
| GET | `/api/sippm/iku5-monitoring/{programStudiId}` | Detail capaian IKU 5 & kontribusi per dosen 1 Prodi (read-only lintas prodi) | ✅ Admin LPPM / Prodi |

---

## GET /api/sippm/iku5-bundles

> Mengambil daftar bundle target IKU 5 per tahun. Admin SIPPM Prodi / Kaprodi hanya menerima bundle dengan `status = "published"`.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama bundle, tahun akademik, atau keterangan |
| `status` | string | ❌ | — | Filter `draft` / `published` (Admin LPPM) |
| `tahun_akademik` | string | ❌ | — | Filter tahun akademik |
| `sort_by` | string | ❌ | `tahun_akademik` | Whitelist: `tahun_akademik`, `nama_bundle`, `status`, `published_at`, `created_at` |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar bundle target IKU 5 berhasil diambil.",
    "data": [
        {
            "id": 1,
            "tahun_akademik": "2025/2026",
            "nama_bundle": "Target IKU 5 TA 2025/2026",
            "keterangan": "Standar capaian tahun akademik 2025/2026",
            "status": "published",
            "total_prodi_count": 3,
            "configured_prodi_count": 3,
            "published_at": "2026-12-11T08:00:00.000000Z"
        }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 },
    "scope": "global",
    "available_years": ["2024/2025", "2025/2026", "2035/2036"],
    "existing_years": ["2025/2026"]
}
```

---

## POST /api/sippm/iku5-bundles

> Membuat bundle baru untuk 1 tahun akademik (`status = "draft"`) dan otomatis mengisi seluruh Program Studi aktif di `siakad_program_studi` dengan `is_configured = false`.

### Request Body

```json
{
    "tahun_akademik": "2025/2026",
    "nama_bundle": "Target IKU 5 TA 2025/2026",
    "keterangan": "Penetapan standar luaran riset & publikasi"
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Bundle target IKU 5 berhasil dibuat dengan 3 Program Studi SIAKAD.",
    "data": {
        "id": 1,
        "tahun_akademik": "2025/2026",
        "nama_bundle": "Target IKU 5 TA 2025/2026",
        "status": "draft",
        "total_prodi_count": 3,
        "configured_prodi_count": 0
    }
}
```

---

## GET /api/sippm/iku5-bundles/{id}

> Membuka isi bundle berupa daftar seluruh Program Studi beserta target dan realisasinya. Bundle berstatus `draft` hanya dapat diakses Admin LPPM (403 untuk Admin Prodi).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama prodi, kode prodi, fakultas, atau kaprodi |
| `fakultas_id` | integer | ❌ | — | Filter ID Fakultas |
| `configured` | string | ❌ | — | Filter `configured` / `unconfigured` |
| `sort_by` | string | ❌ | `nama_prodi` | `nama_prodi`, `kode_prodi`, `fakultas`, `target_scopus`, `target_sinta`, `target_hki`, `target_buku`, `capaian_iku`, `is_configured` |
| `sort_order` | string | ❌ | `asc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah baris per halaman (maks. 100) |

---

## POST /api/sippm/iku5-bundles/{id}/publish

> Mempublikasikan bundle agar muncul pada halaman Standar IKU 5 & Monitoring untuk seluruh Admin Prodi. Mengembalikan HTTP `422` jika masih ada Prodi yang belum diatur (`is_configured = false`).

---

## GET /api/sippm/iku5-monitoring

> Menghitung secara real-time perbandingan Target IKU 5 (hanya dari bundle berstatus `published`) terhadap realisasi luaran terverifikasi seluruh Program Studi. Admin SIPPM Prodi dapat melihat seluruh prodi secara read-only dengan penanda `is_own_prodi`.

### Response Error Umum

- `401 Unauthorized`: Token tidak valid / sesi berakhir.
- `403 Forbidden`: Tidak memiliki hak akses atau mencoba mengakses bundle berstatus `draft` sebagai Admin Prodi.
- `404 Not Found`: Bundle / Program studi tidak ditemukan.
- `422 Unprocessable Entity`: Validasi gagal atau bundle dipublish saat target prodi belum lengkap.
