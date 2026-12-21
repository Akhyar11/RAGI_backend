# ReviewerKegiatanController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-11-11  
> **Diperbarui**: 2026-12-07  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/reviewer/proposals` | Daftar proposal antrean Evaluasi Reviewer (3 tahap: Kaprodi, Admin SIPPM, & Reviewer Eksternal) | ✅ Bearer |
| POST | `/api/sippm/reviewer/proposals/{proposalId}/assign-external-reviewer` | Plotting/pembagian proposal lolos administrasi ke Reviewer Eksternal spesifik sesuai `kelompok_ilmu` | ✅ Bearer |
| POST | `/api/sippm/reviewer/proposals/{proposalId}/evaluate` | Menyimpan penilaian rubrik Tahap 1/2/3 & menghasilkan PDF Form Penilaian Usulan saat lolos Tahap 3 (`eksternal`) | ✅ Bearer |
| GET | `/api/sippm/proposal/{proposalId}/form-penilaian` | Mengunduh/pratinjau PDF Formulir Penilaian Usulan (`F-INDO-PPM-10/11`) | ✅ Bearer |
| GET | `/api/sippm/reviewer/assigned` | Mengambil daftar usulan yang ditugaskan ke reviewer login | ✅ Bearer |
| POST | `/api/sippm/reviewer/{id}/penilaian` | Menyimpan penilaian desk evaluation reviewer | ✅ Bearer |
| POST | `/api/sippm/proposal/{id}/finalize` | Menetapkan status akhir proposal (lolos/ditolak) | ✅ Admin LPPM |

---

## 0A. GET /api/sippm/reviewer/proposals

> Mengambil antrean proposal non-draft untuk evaluasi Prodi/LPPM (ter-scope otomatis ke program studi binaan bagi Admin SIPPM Prodi).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `stage` | string | ❌ | `all` | Filter tahap (`tahap1`, `tahap2`, `tahap3`, `revisi`, `final`, `all`) |
| `jenis_kegiatan` | string | ❌ | — | Filter `penelitian` / `pengabdian` |
| `program_studi_id` | integer | ❌ | — | Filter program studi |
| `search` | string | ❌ | — | Cari judul, kode proposal, atau ketua |
| `sort_by` | string | ❌ | `created_at` | Kolom urut |
| `sort_order` | string | ❌ | `desc` | Arah urut (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Antrean evaluasi proposal berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "kode_proposal": "PKM-2026-004",
      "judul": "Pendampingan Digitalisasi Pemasaran UMKM Kuliner",
      "status": "diajukan"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1
  },
  "stage_counts": {
    "tahap1": 1,
    "tahap2": 0,
    "revisi": 0,
    "tahap3": 0
  },
  "is_prodi_scoped": true
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melihat antrean evaluasi."
}
```

---

## 0B. POST /api/sippm/reviewer/proposals/{proposalId}/evaluate

> Menyimpan hasil evaluasi tahap Prodi (`disetujui_kaprodi`, tidak menghasilkan file) atau tahap LPPM (`lolos` + menghasilkan file PDF Formulir Penilaian Usulan & auto-kontrak).

### Request Body

```json
{
  "stage": "tahap2",
  "decision": "lolos",
  "catatan": "Proposal memenuhi standar luaran dan RAB.",
  "anggaran_disetujui": 4500000,
  "scores": [
    { "rubrik_id": 1, "skor": 6 }
  ]
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Evaluasi proposal berhasil disimpan.",
  "data": {
    "id": 1,
    "status": "lolos",
    "file_form_penilaian_path": "sippm/penilaian/form_1.pdf"
  }
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak untuk mengevaluasi proposal di luar program studi binaan."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Proposal tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "decision": ["Keputusan evaluasi wajib dipilih."]
  }
}
```

---

## 0C. GET /api/sippm/proposal/{proposalId}/form-penilaian

> Mengunduh/pratinjau dokumen PDF Formulir Penilaian Usulan (`F-INDO-PPM-10/11`) yang digenerate otomatis setelah disetujui LPPM.

### Response Sukses (200 OK)

- `Content-Type: application/pdf`
- `Content-Disposition: inline; filename="Form_Penilaian_{kode}.pdf"`

### Response Error

**404 Not Found**
```json
{
  "status": "error",
  "message": "Formulir penilaian belum tersedia."
}
```

---

## 1. GET /api/sippm/reviewer/assigned

> Mengambil daftar penugasan evaluasi proposal yang dibebankan kepada reviewer yang sedang login.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `reviewer_pegawai_id` | integer | ❌ | — | Filter ID pegawai reviewer |
| `sort_by` | string | ❌ | `tgl_penugasan` | Kolom pengurutan data |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Pagination limit |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar penugasan reviewer berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "proposal_id": 1,
      "reviewer_pegawai_id": 2,
      "peran_reviewer": "reviewer_1",
      "status_penilaian": "belum_dinilai",
      "proposal": {
        "id": 1,
        "judul": "Pengembangan Sistem Cerdas Pengenalan Pola",
        "abstrak": "Penelitian implementasi sistem cerdas...",
        "anggaran_diajukan": 20000000
      }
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

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Permintaan tidak valid atau parameter tidak sesuai."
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
  "message": "Anda tidak memiliki otorisasi sebagai reviewer penugasan."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data penugasan reviewer tidak ditemukan."
}
```

---

## 2. POST /api/sippm/reviewer/{id}/penilaian

> Menyimpan penilaian desk evaluation oleh reviewer.

### Request Body

```json
{
  "skor_rekam_jejak": 85,
  "skor_substansi": 90,
  "skor_rencana_anggaran": 80,
  "rekomendasi": "diterima",
  "catatan_revisi": "Proposal sangat baik dan memenuhi kriteria pendanaan."
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Penilaian reviewer berhasil disimpan.",
  "data": {
    "id": 1,
    "reviewer_kegiatan_id": 1,
    "skor_rekam_jejak": 85,
    "skor_substansi": 90,
    "skor_rencana_anggaran": 80,
    "skor_total": 86.25,
    "rekomendasi": "diterima",
    "catatan_revisi": "Proposal sangat baik dan memenuhi kriteria pendanaan.",
    "created_at": "2026-11-11T10:00:00.000000Z",
    "updated_at": "2026-11-11T10:00:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Permintaan tidak valid atau format data salah."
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
  "message": "Anda tidak memiliki otorisasi untuk menilai proposal ini."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data penugasan reviewer tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "skor_substansi": ["Skor substansi wajib diisi dan berupa angka 0-100."],
    "rekomendasi": ["Rekomendasi wajib dipilih (diterima/ditolak/revisi)."]
  }
}
```

---

## 3. POST /api/sippm/proposal/{id}/finalize

> Menetapkan status keputusan akhir proposal (lolos/ditolak) serta alokasi anggaran disetujui.

### Request Body

```json
{
  "status_final": "lolos",
  "dana_disetujui": 18000000,
  "catatan_komite": "Disetujui dengan penyesuaian anggaran komponen sewa alat."
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Keputusan akhir proposal berhasil disimpan.",
  "data": {
    "id": 1,
    "status": "lolos",
    "anggaran_disetujui": 18000000,
    "updated_at": "2026-11-11T10:30:00.000000Z"
  }
}
```

### Response Error

**400 Bad Request**
```json
{
  "status": "error",
  "message": "Permintaan tidak valid atau status proposal tidak sesuai."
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
  "message": "Anda tidak memiliki hak akses untuk memfinalisasi proposal."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Proposal kegiatan tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "status_final": ["Status final wajib berupa lolos atau ditolak."],
    "dana_disetujui": ["Dana disetujui wajib diisi jika proposal dinyatakan lolos."]
  }
}
```

---

## 4. POST /api/sippm/reviewer/proposals/{proposalId}/assign-external-reviewer

> Menetapkan/membagi proposal berstatus `lolos_administrasi` ke Reviewer Eksternal Tahap 3 spesifik sesuai `kelompok_ilmu` (`sains` atau `soshum`).

### Request Body

```json
{
  "reviewer_eksternal_id": 2,
  "kelompok_ilmu": "sains"
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Proposal berhasil dibagi ke Reviewer Eksternal.",
  "data": {
    "id": 12,
    "status": "lolos_administrasi",
    "kelompok_ilmu": "sains",
    "reviewer_eksternal_id": 2,
    "tgl_plot_eksternal": "2026-12-21T07:00:00.000000Z"
  }
}
```

---

## 5. POST /api/sippm/reviewer/proposals/{proposalId}/evaluate

> Menyimpan penilaian 3 tahap:
> - `kaprodi` atau `tahap1` (Tahap 1 — Prodi / Roadmap; `tahap1` dinormalisasi menjadi `kaprodi`): `diajukan` → `disetujui_kaprodi` (atau `revisi` / `ditolak`)
> - `admin` (Tahap 2 — Admin SIPPM / Kelengkapan & Template): `disetujui_kaprodi` → `lolos_administrasi` (belum generate Form Penilaian PDF/Kontrak, tanpa input `anggaran_disetujui`)
> - `eksternal` (Tahap 3 — Reviewer Eksternal / Isi Proposal): `lolos_administrasi` → `lolos` (generate Form Penilaian PDF & auto-create `KontrakKegiatan`, tanpa input `anggaran_disetujui`). Jika `keputusan = "revisi"`, proposal ditandai `revisi_dari_stage = "eksternal"` dan saat dikirim ulang dosen langsung kembali ke Tahap 3 (`lolos_administrasi`).

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `stage` | string | ❌ | Tahap evaluasi: `kaprodi`, `tahap1` (alias Tahap 1), `admin`, atau `eksternal` (otomatis terdeteksi dari status jika kosong) |
| `scores` | object | ❌ | Peta `{ [rubrik_id]: skor }` (0–100) |
| `keputusan` | string | ❌ | Override keputusan (`lanjut`, `revisi`, `ditolak`) |
| `kelompok_ilmu` | string | ❌ | Konfirmasi kelompok ilmu pada Tahap 2 (`sains` / `soshum`) |
| `reviewer_eksternal_id` | integer | ❌ | Plotting Reviewer Eksternal langsung pada Tahap 2 |
| `catatan` | string | ❌ | Catatan / umpan balik reviewer (maks. 2000 karakter) |
| `penilai_nama` | string | ❌ | Nama penilai pada PDF Form Penilaian Usulan |

```json
{
  "stage": "eksternal",
  "scores": {
    "11": 88,
    "12": 90
  },
  "keputusan": "lanjut",
  "catatan": "Substansi metodologi dan kebaruan usulan sudah sangat baik."
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Evaluasi tahap Reviewer Eksternal berhasil disimpan.",
  "data": {
    "proposal_id": 12,
    "stage": "eksternal",
    "next_status": "lolos",
    "total_score": 89,
    "form_penilaian_generated": true
  }
}
```
