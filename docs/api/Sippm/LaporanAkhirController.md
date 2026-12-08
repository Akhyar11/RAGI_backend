# LaporanAkhirController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Diperbarui**: 2026-12-08

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/laporan-akhir` | Mengambil daftar proposal yang Termin 2-nya sudah dicairkan untuk Laporan Akhir | ✅ Bearer (`sippm.kontrak.read` / `sippm.proposal.read`) |
| GET | `/api/sippm/laporan-akhir/{kontrakId}` | Mengambil informasi lengkap dari pengajuan proposal, kontrak, pencairan, monev, logbook, luaran, hingga laporan akhir | ✅ Bearer (`sippm.kontrak.read` / `sippm.proposal.read`) |
| POST | `/api/sippm/laporan-akhir/{kontrakId}/upload` | Mengunggah dokumen Laporan Akhir, Logbook PDF, dan Penggunaan Anggaran (`multipart/form-data`) | ✅ Ketua / Admin LPPM (`sippm.kontrak.update` / `sippm.proposal.update`) |
| POST | `/api/sippm/laporan-akhir/{kontrakId}/verify` | Memverifikasi Laporan Akhir (`disetujui` / `revisi`) dan menyelesaikan kontrak | ✅ Admin LPPM (`sippm.kontrak.update` / `sippm.pencairan.verify`) |
| GET | `/api/sippm/laporan-akhir/{kontrakId}/file/{type}` | Mengunduh/pratinjau dokumen (`laporan`, `logbook`, `anggaran`) | ✅ Bearer (`sippm.kontrak.read` / `sippm.proposal.read`) |

---

## 1. GET /api/sippm/laporan-akhir

> Mengambil daftar kontrak kegiatan yang telah mencairkan Termin 2 (`status = 'cair'` / `status_termin = 'already_disburse'`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `periode_id` | integer | ❌ | — | Filter berdasarkan ID Periode Hibah |
| `jenis_kegiatan` | string | ❌ | — | Filter `penelitian` / `pengabdian` |
| `status_verifikasi` | string | ❌ | — | `belum_unggah`, `diajukan`, `revisi`, `disetujui` |
| `search` | string | ❌ | — | Cari judul, kode proposal, nomor kontrak, atau nama ketua |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar Laporan Akhir berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "nomor_kontrak": "001/UPPM-INDONUSA/PM/XII/2026",
      "dana_disetujui": 3000000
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

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melihat Laporan Akhir."
}
```

---

## 2. GET /api/sippm/laporan-akhir/{kontrakId}

> Mengambil rekam jejak lengkap penelitian/pengabdian mulai dari proposal, anggota, mitra, target luaran, penilaian LPPM, kontrak SPK, riwayat pencairan Termin 1 & 2, hasil Monev, logbook, realisasi luaran (publikasi & HKI/Buku), sampai dokumen Laporan Akhir.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Detail lengkap penelitian/pengabdian dan Laporan Akhir berhasil dimuat.",
  "data": {
    "id": 1,
    "nomor_kontrak": "001/UPPM-INDONUSA/PM/XII/2026",
    "proposal": {
      "judul": "Pendampingan Manajemen Pemasaran UMKM Desa Singopuran",
      "publikasi": [],
      "hki_dan_buku": []
    },
    "monev": {
      "persentase_capaian": 85
    },
    "laporan": []
  }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Proposal ini belum menyelesaikan pencairan Termin 2."
}
```

---

## 3. POST /api/sippm/laporan-akhir/{kontrakId}/upload

> Mengunggah berkas PDF Laporan Akhir, Logbook, serta SPJ Penggunaan Anggaran.

### Request Body (`multipart/form-data`)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `persentase_capaian` | integer | ✅ | Persentase capaian akhir (0 - 100) |
| `catatan_lppm` | string | ❌ | Catatan / ringkasan tambahan |
| `file_laporan` | file (PDF) | ✅ (jika belum ada) | File Laporan Akhir |
| `file_logbook` | file (PDF) | ❌ | File Logbook |
| `file_penggunaan_anggaran` | file (PDF) | ❌ | File SPJ penggunaan anggaran |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Laporan Akhir berhasil diunggah dan menunggu verifikasi UPPM/LPPM.",
  "data": {
    "id": 1,
    "jenis_laporan": "akhir",
    "status_verifikasi": "diajukan"
  }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "File Laporan Akhir (PDF) wajib diunggah.",
  "errors": {
    "file_laporan": ["File Laporan Akhir (PDF) wajib diunggah."]
  }
}
```

---

## 4. POST /api/sippm/laporan-akhir/{kontrakId}/verify

> Verifikasi Laporan Akhir oleh Admin LPPM. Jika disetujui, status kontrak dan proposal otomatis berubah menjadi `selesai`.

### Request Body

```json
{
  "status_verifikasi": "disetujui",
  "catatan_lppm": "Laporan akhir dan luaran telah lengkap."
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Laporan Akhir disetujui. Status kegiatan dan kontrak diperbarui menjadi Selesai.",
  "data": {
    "id": 1,
    "status_verifikasi": "disetujui"
  }
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk memverifikasi Laporan Akhir."
}
```

---

## 5. GET /api/sippm/laporan-akhir/{kontrakId}/file/{type}

> Mengunduh dokumen Laporan Akhir berdasarkan `{type}` (`laporan`, `logbook`, atau `anggaran`).

### Response Sukses (200 OK)

- `Content-Type: application/pdf`
- `Content-Disposition: inline; filename="Laporan_Akhir_{type}_{kode}.pdf"`

### Response Error

**404 Not Found**
```json
{
  "status": "error",
  "message": "Berkas Laporan Akhir belum diunggah."
}
```
