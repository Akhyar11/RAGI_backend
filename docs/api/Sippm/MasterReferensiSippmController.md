# MasterReferensiSippmController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/master`  
> **Autentikasi**: Bearer Token (Passport)  
> **Dibuat**: 2026-12-04  
> **Diperbarui**: 2026-12-04  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/master/{resource}` | Mengambil daftar paginated master referensi (`tipe-mitra`, `jenis-mitra`, `kategori-luaran`, `jenis-luaran`, `sumber-dana`, `template-dokumen`) | ✅ `sippm.master.read` atau `sippm.proposal.read` |
| DELETE | `/api/sippm/master/{resource}/{id}` | Menghapus (soft delete) item master referensi | ✅ `sippm.master.delete` |
| POST | `/api/sippm/master/tipe-mitra` | Menambah Tipe Mitra | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/tipe-mitra/{id}` | Mengubah Tipe Mitra | ✅ `sippm.master.update` |
| POST | `/api/sippm/master/jenis-mitra` | Menambah Jenis Mitra | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/jenis-mitra/{id}` | Mengubah Jenis Mitra | ✅ `sippm.master.update` |
| POST | `/api/sippm/master/kategori-luaran` | Menambah Kategori Luaran | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/kategori-luaran/{id}` | Mengubah Kategori Luaran | ✅ `sippm.master.update` |
| POST | `/api/sippm/master/jenis-luaran` | Menambah Jenis Luaran | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/jenis-luaran/{id}` | Mengubah Jenis Luaran | ✅ `sippm.master.update` |
| POST | `/api/sippm/master/sumber-dana` | Menambah Sumber Dana | ✅ `sippm.master.create` |
| PUT | `/api/sippm/master/sumber-dana/{id}` | Mengubah Sumber Dana | ✅ `sippm.master.update` |
| POST | `/api/sippm/master/template-dokumen` | Menambah & mengunggah Template Dokumen (multipart) | ✅ `sippm.master.create` |
| POST/PUT | `/api/sippm/master/template-dokumen/{id}` | Mengubah & mengganti file Template Dokumen | ✅ `sippm.master.update` |

---

## GET /api/sippm/master/{resource}

> Mengambil daftar paginated master referensi SIPPM dengan dukungan pencarian, filter, dan pengurutan.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Pencarian teks pada `kode`, `nama`, atau `deskripsi`/`kategori` |
| `is_active` | boolean | ❌ | — | Filter status aktif (`true`/`false`) |
| `kategori_luaran_id` | integer | ❌ | — | Khusus `jenis-luaran`: filter kategori induk |
| `jenis_kegiatan` | string | ❌ | — | Khusus `template-dokumen`: `penelitian` / `pengabdian` |
| `tipe_dokumen` | string | ❌ | — | Khusus `template-dokumen`: `proposal` / `laporan` |
| `sort_by` | string | ❌ | `nama` | Kolom pengurutan (`id`, `kode`, `nama`, `is_active`, `created_at`) |
| `sort_order` | string | ❌ | `asc` | Arah pengurutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar Sumber Dana berhasil diambil.",
  "data": [
    {
      "id": 1,
      "kode": "SD-INTERNAL",
      "nama": "Internal Perguruan Tinggi (LPPM)",
      "deskripsi": "Pendanaan hibah internal institusi kampus.",
      "is_active": true,
      "created_at": "2026-12-04T08:00:00.000000Z",
      "updated_at": "2026-12-04T08:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 4,
    "last_page": 1,
    "from": 1,
    "to": 4
  }
}
```

---

## POST /api/sippm/master/{resource}

> Menambahkan item master referensi baru.

### Request Body (Master Sederhana & Sumber Dana)

```json
{
  "kode": "TM-BARU",
  "nama": "Mitra UMKM",
  "deskripsi": "Kelompok UMKM binaan",
  "is_active": true
}
```

### Request Body (`jenis-luaran`)

```json
{
  "kategori_luaran_id": 1,
  "kode": "JL-ART",
  "nama": "Artikel Penelitian",
  "deskripsi": "Artikel hasil riset orisinal",
  "is_active": true
}
```

### Request Body (`template-dokumen` - `multipart/form-data`)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `jenis_kegiatan` | string | ✅ | `penelitian` atau `pengabdian` |
| `tipe_dokumen` | string | ❌ | `proposal` (default) atau `laporan` |
| `nama` | string | ✅ | Nama template dokumen |
| `kategori` | string | ❌ | Kategori skema / hibah |
| `file` | file | ✅ | Berkas PDF/DOC/DOCX (maks. 10 MB) |
| `is_active` | boolean | ❌ | Status aktif |

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Sumber Dana berhasil ditambahkan.",
  "data": {
    "id": 5,
    "kode": "SD-BARU",
    "nama": "Hibah Yayasan",
    "deskripsi": "Pendanaan dari yayasan",
    "is_active": true
  }
}
```

### Response Error

**401 Unauthorized / 403 Forbidden / 422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Data yang diberikan tidak valid.",
  "errors": {
    "nama": ["The nama field is required."]
  }
}
```
