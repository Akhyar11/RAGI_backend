# PublicSdgPublikasiController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/public/sdgs`  
> **Autentikasi**: API Key (header `X-API-KEY`, env `PUBLIC_WEBSITE_API_KEY`)  
> **Dibuat**: 2026-12-10  
> **Diperbarui**: 2026-12-10

Endpoint publik **read-only** untuk website resmi (Indonusa). Hanya mengembalikan **metadata** publikasi yang memiliki tag SDG. Tidak ada berkas/dokumen, catatan verifikasi, maupun data identitas internal (NIP/NIK/NIM/kontak). Diberi `throttle:60,1`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/public/sdgs/summary` | Jumlah publikasi per SDG (1–17) | 🔑 API Key |
| GET | `/api/public/sdgs/{goal}/publikasi` | Daftar publikasi bertag SDG `{goal}` (1–17) beserta penulis & anggota | 🔑 API Key |

---

## 1. GET /api/public/sdgs/summary

### Headers

| Key | Value | Required |
|---|---|---|
| `X-API-KEY` | `{PUBLIC_WEBSITE_API_KEY}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response 200

```json
{
  "status": "success",
  "message": "Data retrieved successfully",
  "data": { "1": 12, "2": 0, "3": 5, "17": 1 }
}
```

(`data` memuat key `1`..`17`.)

---

## 2. GET /api/public/sdgs/{goal}/publikasi

### Path & Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `goal` | integer | ✅ | - | Nomor SDG 1–17 (di luar rentang → 404) |
| `search` | string (maks 100) | ❌ | - | Cari judul, nama jurnal, DOI, nama penulis/anggota dosen |
| `jenis_publikasi` | string | ❌ | - | Filter jenis publikasi (nilai dari `facets.jenis_publikasi`) |
| `tahun` | 4 digit | ❌ | - | Filter tahun terbit |
| `sort_by` | `created_at`\|`judul_artikel`\|`citation_count` | ❌ | `created_at` | Kolom pengurutan |
| `sort_order` | `asc`\|`desc` | ❌ | `desc` | Arah pengurutan |
| `per_page` | integer | ❌ | `15` | Maksimum `50` |
| `page` | integer | ❌ | `1` | Halaman |

### Response 200

```json
{
  "status": "success",
  "message": "Data retrieved successfully",
  "data": [
    {
      "id": 10,
      "judul": "Judul artikel",
      "jenis_publikasi": "jurnal_nasional_terakreditasi",
      "nama_jurnal": "Jurnal Uji",
      "indexing": "sinta_2",
      "volume_issue_tahun": "Vol. 3 (2026)",
      "tahun": 2026,
      "doi": "10.1234/uji",
      "url_artikel": "https://doi.org/10.1234/uji",
      "citation_count": 0,
      "publisher": null,
      "sdg_goals": [1, 4],
      "penulis": "Dr. Penulis Utama",
      "anggota": [
        { "nama": "Dosen Anggota", "peran": "Anggota", "jenis_tim": "dosen" }
      ]
    }
  ],
  "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 },
  "filters": { "search": null, "jenis_publikasi": null, "tahun": null, "sort_by": "created_at", "sort_order": "desc" },
  "facets": { "jenis_publikasi": { "jurnal_nasional_terakreditasi": 1 } }
}
```

`url_artikel` hanya berisi tautan `http(s)` eksternal; path berkas lokal diubah menjadi `null`.

### Error Responses

| Status | Kondisi |
|---|---|
| 401 | API Key tidak ada/tidak valid |
| 404 | `goal` di luar 1–17 |
| 422 | Parameter query tidak valid (mis. `sort_by` tidak diizinkan) |
| 429 | Melebihi rate limit |
| 503 | `PUBLIC_WEBSITE_API_KEY` belum dikonfigurasi di server |

**401 Unauthorized**

```json
{
  "status": "error",
  "message": "Akses ditolak: API Key tidak valid."
}
```

**404 Not Found** (`goal` = 18)

```json
{
  "status": "error",
  "message": "SDG tidak ditemukan."
}
```

**422 Unprocessable Entity** (`sort_by=password`)

```json
{
  "status": "error",
  "message": "The selected sort by is invalid.",
  "errors": {
    "sort_by": ["The selected sort by is invalid."]
  }
}
```

**429 Too Many Requests**

```json
{
  "status": "error",
  "message": "Terlalu banyak percobaan. Silakan coba lagi dalam beberapa saat.",
  "retry_after": 60
}
```

**503 Service Unavailable**

```json
{
  "status": "error",
  "message": "Layanan integrasi website belum dikonfigurasi."
}
```

> [!NOTE]
> Publikasi yang tampil: semua yang memiliki tag SDG (belum dibatasi status verifikasi), tidak termasuk yang di-soft-delete.
