# PelaporanSuratTugasController

> **Modul**: SIMPEG (Sistem Informasi Manajemen Kepegawaian)  
> **Base URL**: `/api/simpeg/pelaporan-surat-tugas`  
> **Autentikasi**: Bearer Token (Passport)  
> **Dibuat**: 2026-12-02  
> **Diperbarui**: 2026-12-02  

Modul ini mengelola **pelaporan kegiatan surat tugas yang sudah selesai** beserta unggah **LPJ (wajib)**, **Scan Surat Tugas (opsional)**, pencatatan **anggota tim (dosen maupun tendik)**, serta **verifikasi oleh Admin SIMPEG**, menggunakan tabel `simpeg_surat_tugas` dengan `mode = 'pelaporan'` tanpa memicu pengajuan panjar SIKEU, penomoran ARSIP, maupun perubahan presensi otomatis.

---

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/simpeg/pelaporan-surat-tugas` | Daftar pelaporan kegiatan & LPJ | ✅ `simpeg.surat_tugas.read` |
| GET | `/api/simpeg/pelaporan-surat-tugas/{id}` | Detail pelaporan, anggota tim, & berkas | ✅ `simpeg.surat_tugas.read` |
| POST | `/api/simpeg/pelaporan-surat-tugas` | Kirim pelaporan kegiatan selesai & LPJ | ✅ `simpeg.surat_tugas.create` |
| POST/PUT | `/api/simpeg/pelaporan-surat-tugas/{id}` | Perbarui / ajukan ulang pelaporan | ✅ `simpeg.surat_tugas.update` |
| POST | `/api/simpeg/pelaporan-surat-tugas/{id}/verifikasi` | Verifikasi / tolak LPJ oleh Admin SIMPEG | ✅ `simpeg.surat_tugas.approve` |
| DELETE | `/api/simpeg/pelaporan-surat-tugas/{id}` | Hapus pelaporan surat tugas | ✅ `simpeg.surat_tugas.delete` |

---

## GET /api/simpeg/pelaporan-surat-tugas

> Mengambil daftar pelaporan surat tugas dengan filter, pencarian, dan pagination.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nomor surat, nama kegiatan, penyelenggara, lokasi, nama pelapor/anggota |
| `status` | string | ❌ | — | Filter status (`menunggu_verifikasi`, `selesai`, `ditolak`) |
| `kategori_kegiatan_id` | integer | ❌ | — | Filter kategori kegiatan |
| `tahun` | integer | ❌ | — | Filter tahun `tanggal_mulai` |
| `sort_by` | string | ❌ | `created_at` | Kolom urutan (`created_at`, `tanggal_mulai`, `tanggal_selesai`, `nama_kegiatan`, `nomor_surat`, `status`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Daftar pelaporan surat tugas berhasil diambil",
    "data": [
        {
            "id": 15,
            "mode": "pelaporan",
            "nomor_surat": "045/ST/REK/XI/2026",
            "pegawai_id": 10,
            "kategori_kegiatan_id": 1,
            "nama_kegiatan": "Seminar Nasional Informatika",
            "penyelenggara": "APTIKOM",
            "lokasi_tujuan": "Yogyakarta",
            "tanggal_mulai": "2026-11-20",
            "tanggal_selesai": "2026-11-21",
            "laporan_kegiatan": "Kegiatan berjalan lancar dan menghasilkan luaran artikel.",
            "file_surat_tugas": null,
            "file_surat_tugas_url": null,
            "file_lpj": "simpeg/lpj/2026/12/uuid.pdf",
            "file_lpj_url": "https://...",
            "status": "menunggu_verifikasi"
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
        "search": "",
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

---

## POST /api/simpeg/pelaporan-surat-tugas

> Membuat pelaporan kegiatan surat tugas baru (`multipart/form-data`). Berkas LPJ (`PDF`) wajib diunggah, sedangkan scan surat tugas bersifat opsional.

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `pegawai_id` | integer | ✅ | ID Pegawai pelapor utama (otomatis dikunci untuk non-admin) |
| `kategori_kegiatan_id` | integer | ✅ | ID Master Kategori Kegiatan Tugas |
| `nomor_surat` | string | ✅ | Nomor surat tugas |
| `nama_kegiatan` | string | ✅ | Nama kegiatan |
| `penyelenggara` | string | ❌ | Lembaga penyelenggara |
| `lokasi_tujuan` | string | ✅ | Lokasi pelaksanaan kegiatan |
| `tanggal_mulai` | date | ✅ | Tanggal mulai (YYYY-MM-DD) |
| `tanggal_selesai` | date | ✅ | Tanggal selesai (`>= tanggal_mulai`) |
| `laporan_kegiatan` | string | ✅ | Ringkasan hasil kegiatan (min 10 karakter) |
| `keterangan` | string | ❌ | Catatan tambahan |
| `file_surat_tugas` | file | ❌ | Scan surat tugas (PDF/JPG/JPEG/PNG, maks. 10MB) |
| `file_lpj` | file | ✅ | Berkas LPJ resmi (PDF, maks. 10MB) |
| `anggota` | array | ❌ | Daftar anggota tim (dosen atau tendik): `pegawai_id`, `peran`, `keterangan` |

---

## POST /api/simpeg/pelaporan-surat-tugas/{id}/verifikasi

> Verifikasi pelaporan kegiatan dan LPJ oleh Admin SIMPEG (`simpeg.surat_tugas.approve`).

### Request Body

```json
{
    "status": "selesai",
    "catatan_approval": "LPJ lengkap dan sesuai."
}
```

* `status`: `selesai` (Terverifikasi) atau `ditolak` (Perlu Revisi — `catatan_approval` wajib diisi).

### Response Error

* **401 Unauthorized** — Token tidak valid.
* **403 Forbidden** — Tidak memiliki hak akses.
* **404 Not Found** — Pelaporan tidak ditemukan.
* **422 Unprocessable Entity** — Validasi input gagal.
