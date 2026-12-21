# PengumumanSippmController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/pengumuman`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-12-04  
> **Diperbarui**: 2026-12-08

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/pengumuman/lolos-proposals` | Daftar proposal lolos Tahap 1, 2, & 3 (`status = lolos`) beserta status penguncian `is_pengumuman_locked` | ✅ Bearer (`sippm.pengumuman.read` / `sippm.proposal.read`) |
| PATCH | `/api/sippm/pengumuman/lolos-proposals/{proposalId}/anggaran` | Mengubah `anggaran_disetujui` (sekaligus sinkron kontrak non-TTD) sebelum proposal diterbitkan di dokumen pengumuman | ✅ Admin LPPM (`sippm.pengumuman.create` / `sippm.proposal.finalize`) |
| POST | `/api/sippm/pengumuman/publish-lolos` | Menerbitkan Pengumuman Proposal Lolos & generate PDF otomatis | ✅ Admin LPPM (`sippm.pengumuman.create` / `sippm.proposal.finalize`) |
| GET | `/api/sippm/pengumuman/{id}/pdf-lolos` | Mengunduh/pratinjau PDF Pengumuman Proposal Lolos & Lampiran | ✅ Bearer (`sippm.pengumuman.read` / `sippm.proposal.read`) |
| GET | `/api/sippm/pengumuman/active` | Mengambil pengumuman aktif untuk dosen/tendik | ✅ Bearer (`sippm.pengumuman.read` / `sippm.proposal.read`) |
| GET | `/api/sippm/pengumuman` | Daftar riwayat surat pengumuman terpaginasi | ✅ Bearer (`sippm.pengumuman.read` / `sippm.proposal.read`) |
| POST | `/api/sippm/pengumuman` | Membuat draf surat pengumuman hibah | ✅ Admin LPPM (`sippm.pengumuman.create`) |
| POST | `/api/sippm/pengumuman/{id}/upload-signed` | Mengunggah scan surat ber-TTD basah | ✅ Admin LPPM (`sippm.pengumuman.update`) |
| POST | `/api/sippm/pengumuman/{id}/upload-template` | Mengunggah template proposal mitra | ✅ Admin LPPM (`sippm.pengumuman.update`) |
| POST | `/api/sippm/pengumuman/{id}/publish` | Mempublish draf pengumuman & generate PDF hasil lolos | ✅ Admin LPPM (`sippm.pengumuman.publish`) |

---

## 1. GET /api/sippm/pengumuman/lolos-proposals

> Menampilkan daftar proposal yang telah lulus evaluasi Tahap 1 (Prodi) dan Tahap 2 (LPPM) untuk ditayangkan otomatis di halaman Pengumuman Hibah Internal.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `program_studi_id` | integer | ❌ | — | Filter berdasarkan ID Program Studi |
| `jenis_kegiatan` | string | ❌ | — | Filter `penelitian` / `pengabdian` |
| `periode_id` | integer | ❌ | — | Filter berdasarkan ID Periode Hibah |
| `search` | string | ❌ | — | Cari judul, kode proposal, atau nama ketua |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan (`created_at`, `tgl_penilaian_lppm`, `judul`, `anggaran_disetujui`, `id`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar proposal lolos evaluasi berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "kode_proposal": "PKM-2026-004",
      "jenis_kegiatan": "pengabdian",
      "judul": "Pendampingan Digitalisasi Pemasaran UMKM Kuliner",
      "anggaran_disetujui": 4500000,
      "status": "lolos",
      "is_pengumuman_locked": false
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1,
    "from": 1,
    "to": 1
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Parameter filter tidak valid."
}
```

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
  "message": "Anda tidak memiliki hak akses."
}
```

---

## 2. POST /api/sippm/pengumuman/publish-lolos

> Menerbitkan surat Pengumuman Proposal Lolos secara langsung dengan inputan ringkas dan otomatis mengambil proposal lolos sebagai tabel **LAMPIRAN PROPOSAL LOLOS** di halaman 2 PDF.

### Request Body (`application/json`)

```json
{
  "nomor_surat": "101/DII/INDO/X/2026",
  "tgl_surat": "2026-12-04",
  "hal_surat": "Pengumuman Proposal PPM Lolos Hibah Institusi 2026",
  "tahun_anggaran": "2026/2027",
  "periode_id": 1,
  "program_studi_id": null,
  "jenis_kegiatan": "pengabdian",
  "tgl_batas_revisi": "2026-12-11",
  "nama_direktur": "Ir. Suci Purwandari, M.M., Ph.D",
  "nik_direktur": "0630076601",
  "nama_ketua_uppm": "Dr. Ratna Susanti, S.S., M.Pd.",
  "nik_ketua_uppm": "0617067301"
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Pengumuman Proposal Lolos berhasil diterbitkan dan file PDF berhasil dibuat.",
  "data": {
    "id": 5,
    "nomor_surat": "101/DII/INDO/X/2026",
    "tgl_surat": "2026-12-04",
    "status": "published",
    "file_draft_pdf_path": "sippm/pengumuman/lolos/file.pdf"
  }
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk menerbitkan pengumuman."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "errors": {
    "nomor_surat": ["The nomor surat field is required."],
    "tgl_surat": ["The tgl surat field is required."]
  }
}
```

---

## 3. GET /api/sippm/pengumuman/{id}/pdf-lolos

> Mengunduh/pratinjau dokumen PDF Surat Pengumuman Proposal Lolos beserta tabel lampiran proposal lolos.

### Response Sukses (200 OK)

- `Content-Type: application/pdf`
- `Content-Disposition: inline; filename="Pengumuman_Proposal_Lolos_{nomor_surat}.pdf"`

### Response Error

**401 Unauthorized**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Pengumuman tidak ditemukan."
}
```

---

## 3. PATCH /api/sippm/pengumuman/lolos-proposals/{proposalId}/anggaran

> Mengubah nominal `anggaran_disetujui` proposal berstatus `lolos` langsung dari halaman Pengumuman Hibah Internal (sekaligus menyinkronkan `dana_disetujui` & dokumen kontrak yang belum ditandatangani). Dikunci otomatis (HTTP 422) apabila proposal tersebut sudah masuk ke dokumen `PengumumanHibah` (`hasil_lolos`) yang telah diterbitkan.

### Request Body

```json
{
  "anggaran_disetujui": 8500000
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Anggaran disetujui berhasil diperbarui pada halaman Pengumuman Hibah.",
  "data": {
    "id": 12,
    "kode_proposal": "PPM-2026-012",
    "anggaran_disetujui": 8500000,
    "is_pengumuman_locked": false
  }
}
```

### Response Error

**422 Unprocessable Entity (Terkunci Pengumuman)**
```json
{
  "status": "error",
  "message": "Anggaran disetujui tidak dapat diubah karena proposal sudah tercantum dalam dokumen Pengumuman Hibah yang diterbitkan."
}
```
