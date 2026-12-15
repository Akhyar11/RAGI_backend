# RpsMahasiswaController

> **Modul**: SIAKAD / **Base URL**: `/api/v1/siakad/perkuliahan` / **Autentikasi**: Bearer Token / **Dibuat**: 2026-12-10

RPS (Rencana Pembelajaran Semester) **hanya-baca** untuk mahasiswa yang login. Daftar bersumber dari mata kuliah pada KRS milik mahasiswa itu sendiri; hanya RPS berstatus `disetujui` yang dapat dibuka. Tidak ada parameter `mahasiswa_id`: mahasiswa lain tidak dapat dilihat.

## Request Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | Ya |
| `Accept` | `application/json` | Ya |

Izin yang dibutuhkan: `siakad.krs.read` (dimiliki peran mahasiswa).

## Daftar Endpoint

| Method | Endpoint | Deskripsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/perkuliahan/rps-saya` | Mata kuliah pada KRS beserta ketersediaan RPS | ✅ |
| GET | `/api/v1/siakad/perkuliahan/rps-saya/{mataKuliahId}` | Detail RPS disetujui satu mata kuliah | ✅ |

## [GET] /api/v1/siakad/perkuliahan/rps-saya

### Query Parameters

| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `tahun_akademik_id` | integer | Tidak | Periode (harus ada di `siakad_tahun_akademik`); default semester aktif. Hanya baris KRS berstatus aktif |
| `search` | string (maks 150) | Tidak | Cari nama/kode mata kuliah |
| `kurikulum` | string (maks 100) | Tidak | Cari kode/nama kurikulum |
| `dosen` | string (maks 150) | Tidak | Cari nama dosen koordinator/pengembang RPS |
| `status_rps` | `tersedia`\|`belum` | Tidak | Filter ketersediaan RPS disetujui |
| `sort_by` | `semester`\|`nama`\|`kode` | Tidak | Kolom urut (default `semester`) |
| `sort_order` | `asc`\|`desc` | Tidak | Arah urutan (default `desc`) |
| `page` / `per_page` | integer | Tidak | Paginasi, `per_page` 1–100 (default 15) |

Satu baris per kombinasi semester + mata kuliah, semester terbaru lebih dulu.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar RPS mata kuliah KRS berhasil diambil.",
  "data": [
    {
      "tahun_akademik_id": 5,
      "tahun_akademik": { "id": 5, "kode": "20232", "nama": "2023/2024 Genap" },
      "semester_anjuran": 2,
      "mata_kuliah": { "id": 12, "kode_mk": "IF102", "nama": "Basis Data", "total_sks": 3 },
      "rps": { "id": 4, "kode_rps": "RPS-IF102", "tahun_ajaran": "2023/2024" }
    }
  ],
  "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 }
}
```

`rps` bernilai `null` bila belum ada RPS disetujui untuk mata kuliah tersebut.

### Response Error

401 Unauthorized (token tidak ada/kedaluwarsa):
```json
{ "status": "error", "message": "Unauthenticated." }
```
403 Forbidden (tanpa izin `siakad.krs.read`):
```json
{ "status": "error", "message": "Anda tidak memiliki akses melihat RPS dari KRS." }
```
404 Not Found (akun bukan mahasiswa):
```json
{ "status": "error", "message": "Data mahasiswa tidak ditemukan." }
```
422 Unprocessable Entity (parameter tidak valid):
```json
{ "message": "The status rps field must be one of: tersedia, belum.", "errors": { "status_rps": ["The selected status rps is invalid."] } }
```

Setiap baris juga memuat `program_studi_nama` (string|null) dan `dosen` (array nama dosen pengampu rombel dari distribusi mengajar).

## [GET] /api/v1/siakad/perkuliahan/rps-saya/{mataKuliahId}

### Path Parameters

| Parameter | Tipe | Keterangan |
|---|---|---|
| `mataKuliahId` | integer | ID mata kuliah yang tercatat pada KRS mahasiswa |

Detail RPS untuk mata kuliah yang ada di KRS mahasiswa: RPS disetujui terbaru, jika belum ada RPS terbaru apa pun statusnya (`rps.status`). Bila RPS belum disusun, `rps` = null dan `mingguan` kosong. 404 hanya bila mata kuliah tidak ada di KRS. Isi: identitas mata kuliah, deskripsi, bahan kajian, mata kuliah syarat, pustaka, daftar CPMK, dan rencana mingguan (urut `minggu_ke`).

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail RPS berhasil diambil.",
  "data": {
    "mata_kuliah": { "id": 12, "kode_mk": "IF102", "nama": "Basis Data", "total_sks": 3, "semester_anjuran": 2 },
    "rps": { "id": 4, "kode_rps": "RPS-IF102", "tahun_ajaran": "2023/2024", "deskripsi_singkat": "…", "pustaka_utama": "…" },
    "cpmk": [{ "kode_cpmk": "CPMK-1", "deskripsi": "…" }],
    "mingguan": [{ "minggu_ke": 1, "topik_materi": "Pengantar", "bobot_penilaian": "5.00" }]
  }
}
```

### Response Error

401 Unauthorized:
```json
{ "status": "error", "message": "Unauthenticated." }
```
403 Forbidden (tanpa izin `siakad.krs.read`):
```json
{ "status": "error", "message": "Anda tidak memiliki akses melihat RPS dari KRS." }
```
404 Not Found (mata kuliah tidak ada di KRS mahasiswa, milik mahasiswa lain, atau belum ada RPS `disetujui`):
```json
{ "status": "error", "message": "RPS yang disetujui untuk mata kuliah ini tidak tersedia pada KRS Anda." }
```
