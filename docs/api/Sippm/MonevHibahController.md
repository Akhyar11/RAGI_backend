# MonevHibahController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Diperbarui**: 2026-12-08

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/monev` | Mengambil daftar Monev Hibah (otomatis sinkron proposal dengan Termin 1 Sudah Dicairkan) | ✅ Bearer (`sippm.monev.read` / `sippm.kontrak.read` / `sippm.proposal.read`) |
| GET | `/api/sippm/monev/{id}` | Mengambil detail instrumen Monev Hibah | ✅ Bearer (`sippm.monev.read` / `sippm.kontrak.read` / `sippm.proposal.read`) |
| PUT | `/api/sippm/monev/{id}` | Memperbarui data instrumen Monev Hibah dan men-generate ulang PDF | ✅ Admin LPPM (`sippm.monev.update` / `sippm.kontrak.update`) |
| GET | `/api/sippm/monev/{id}/pdf` | Mengunduh dokumen PDF Instrumen Monitoring dan Evaluasi (`F-INDO-PPM-14`) | ✅ Bearer (`sippm.monev.read` / `sippm.kontrak.read` / `sippm.proposal.read`) |

---

## 1. GET /api/sippm/monev

> Mengambil daftar proposal yang Termin 1 pencairannya telah berstatus `Sudah Dicairkan` beserta status isian Monev.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `periode_id` | integer | ❌ | — | Filter berdasarkan ID Periode Hibah |
| `jenis_kegiatan` | string | ❌ | — | Filter `penelitian` atau `pengabdian` |
| `search` | string | ❌ | — | Cari judul proposal, kode proposal, nomor kontrak, atau nama ketua |
| `sort_by` | string | ❌ | `id` | Kolom urut (`id`, `created_at`, `tanggal_monev`, `persentase_capaian`, `tanggal_pelaksanaan`) |
| `sort_dir` | string | ❌ | `desc` | Arah urut (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar Monev Hibah berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "proposal_id": 5,
      "kontrak_id": 2,
      "persentase_capaian": 50,
      "kesesuaian_waktu": true,
      "pemonev_nama": "Tim Pemonev UPPM",
      "tanggal_monev": "2026-12-05"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1
  }
}
```

### Response Error

**401 Unauthorized**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melihat Monev Hibah."
}
```

---

## 2. GET /api/sippm/monev/{id}

> Mengambil detail instrumen Monev Hibah berdasarkan ID.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail Monev Hibah berhasil dimuat.",
  "data": {
    "id": 1,
    "proposal_id": 5,
    "kontrak_id": 2,
    "capaian_tahapan": "pelaksanaan",
    "persentase_capaian": 50,
    "kesesuaian_waktu": true,
    "potensi_hki": "tidak_ada",
    "status_bahan_ajar": "tidak_ada",
    "penilaian_umum": "Kegiatan pengabdian kepada masyarakat telah dicairkan dana termin 1."
  }
}
```

### Response Error

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data Monev Hibah tidak ditemukan."
}
```

---

## 3. PUT /api/sippm/monev/{id}

> Memperbarui isian 17 butir Instrumen Monitoring dan Evaluasi, menandai `status_monev = 'selesai'`, men-generate ulang berkas PDF resmi, serta otomatis memperbarui status Termin 2 (30%) pada Pencairan Dana menjadi **Siap Dicairkan** (`waiting_disburse`).

### Request Body

```json
{
  "tanggal_pelaksanaan": "2026-08-26",
  "bidang_keahlian": "Pemasaran",
  "lokasi_jenis": "lapangan",
  "nama_alamat_lokasi": "Desa Singopuran, Kartasura, Sukoharjo",
  "cara_pemantauan": "wawancara",
  "capaian_tahapan": "pelaksanaan",
  "persentase_capaian": 85,
  "kesesuaian_waktu": true,
  "publikasi_ada": false,
  "potensi_hki": "hak_cipta",
  "status_bahan_ajar": "direncanakan",
  "penilaian_umum": "Kegiatan Pengabdian kepada Masyarakat sudah dilaksanakan sesuai jadwal.",
  "pemonev_nama": "Wahyu Tri Hastiningsih, M.M.",
  "tanggal_monev": "2026-08-26"
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Instrumen Monev Hibah berhasil diperbarui dan PDF telah digenerate ulang.",
  "data": {
    "id": 1,
    "persentase_capaian": 85
  }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "errors": {
    "penilaian_umum": ["The penilaian umum field is required."]
  }
}
```

---

## 4. GET /api/sippm/monev/{id}/pdf

> Mengunduh berkas PDF Instrumen Monitoring dan Evaluasi (`F-INDO-PPM-14`) dengan header UPPM Politeknik Indonusa Surakarta.

### Response Sukses (200 OK)

- `Content-Type: application/pdf`
- `Content-Disposition: inline; filename="Instrumen_Monev_{kode}.pdf"`

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengunduh dokumen Monev Hibah."
}
```
