# HibahPublikasiController

> **Modul**: SIPPM  
> **Base URL**: `/api/sippm/hibah-publikasi`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-12-23  
> **Diperbarui**: 2026-12-23

Controller ini mengelola alur **HIBAH PUBLIKASI** pada modul SIPPM yang terdiri dari dua skema:
1. **Publikasi Syarat LK/GB** (`syarat-lk-gb`): khusus dosen berjabatan fungsional **Lektor**, sumber dari publikasi terverifikasi UPPM dengan indeks `Sinta 1`, `Sinta 2`, `Scopus Q1–Q4`, berlaku **1 kali seumur hidup** (setelah lolos/disetujui, menu hilang dan akses dikunci).
2. **Publikasi Kewajiban LK** (`kewajiban-lk`): khusus dosen berjabatan fungsional **Lektor Kepala ke atas** (`Lektor Kepala`, `Guru Besar`, `Profesor`), sumber dari publikasi terverifikasi UPPM dengan indeks `Scopus Q1–Q4`, berlaku **3 tahun sekali** berbasis tahun kalender (pengajuan ditolak tidak memicu masa tunggu 3 tahun).

Setiap pengajuan yang **disetujui** oleh Admin UPPM beserta nominalnya otomatis dikirim **1-per-1** ke modul **SIKEU** (`Pengajuan Operasional` → Tab **Hibah Internal (SIPPM)**) dan memicu notifikasi sistem.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/sippm/hibah-publikasi/{jenis}/eligibility` | Cek status kelayakan dosen & informasi rekening | ✅ `sippm.hibah_publikasi.read` |
| GET | `/api/sippm/hibah-publikasi/{jenis}/eligible-publikasi` | Daftar publikasi terverifikasi UPPM milik dosen yang memenuhi syarat indeks & belum disetujui | ✅ `sippm.hibah_publikasi.read` |
| GET | `/api/sippm/hibah-publikasi/{jenis}` | Daftar pengajuan hibah publikasi (filter, sort, pagination) | ✅ `sippm.hibah_publikasi.read` |
| POST | `/api/sippm/hibah-publikasi/{jenis}` | Ajukan hibah publikasi baru + unggah dokumen pendukung | ✅ `sippm.hibah_publikasi.create` |
| GET | `/api/sippm/hibah-publikasi/{id}` | Rincian pengajuan hibah publikasi | ✅ `sippm.hibah_publikasi.read` |
| POST | `/api/sippm/hibah-publikasi/{id}/verify` | Verifikasi Admin UPPM (`setujui` + nominal / `tolak` + alasan) | ✅ `sippm.hibah_publikasi.verify` |
| GET | `/api/sippm/hibah-publikasi/{id}/download-dokumen` | Signed URL dokumen pendukung pengajuan | ✅ `sippm.hibah_publikasi.read` |
| GET | `/api/sippm/hibah-publikasi/{id}/download-bukti-transfer` | Signed URL bukti transfer pencairan dari SIKEU | ✅ `sippm.hibah_publikasi.read` |

---

## 1. GET /api/sippm/hibah-publikasi/{jenis}/eligibility

> Memeriksa kelayakan jabatan fungsional dan riwayat persetujuan dosen pada skema `syarat-lk-gb` atau `kewajiban-lk`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Informasi kelayakan hibah publikasi berhasil dimuat.",
  "data": {
    "jenis_hibah": "syarat_lk_gb",
    "jenis_hibah_label": "Publikasi Syarat LK/GB",
    "allowed_indexing": ["sinta_1", "sinta_2", "scopus_q1", "scopus_q2", "scopus_q3", "scopus_q4"],
    "is_verifier": false,
    "pegawai_id": 15,
    "nama_lengkap": "Dr. Andi Dosen, M.Kom.",
    "jabatan_fungsional": "Lektor",
    "jabatan_eligible": true,
    "can_access_page": true,
    "can_submit": true,
    "has_approved_lifetime": false,
    "has_pending": false,
    "last_approved_year": null,
    "next_eligible_year": null,
    "reason": null,
    "bank_info": {
      "nama_bank": "BNI",
      "nomor_rekening": "0123456789",
      "nama_rekening": "Dr. Andi Dosen, M.Kom."
    }
  }
}
```

---

## 2. GET /api/sippm/hibah-publikasi/{jenis}/eligible-publikasi

> Mengambil daftar publikasi milik dosen login yang sudah terverifikasi UPPM (`is_verified_lppm = true`), berindeks sesuai skema, dan judulnya belum pernah diajukan-diterima/menunggu verifikasi.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan judul artikel, nama jurnal, atau DOI |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar publikasi yang memenuhi syarat berhasil dimuat.",
  "data": [
    {
      "id": 42,
      "judul_artikel": "Implementasi Model AI pada Pendidikan Vokasi",
      "nama_jurnal_prosiding": "Journal of Applied Informatics",
      "indexing": "scopus_q2",
      "is_verified_lppm": true
    }
  ]
}
```

---

## 3. GET /api/sippm/hibah-publikasi/{jenis}

> Mengambil daftar pengajuan hibah publikasi (Admin UPPM melihat seluruh dosen; dosen hanya melihat pengajuan miliknya).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari kode pengajuan, judul artikel, indeks, atau nama/NIP/NIDN dosen |
| `status` | string | ❌ | — | Filter status (`menunggu_verifikasi`, `disetujui`, `ditolak`, `cair`) |
| `indexing` | string | ❌ | — | Filter indeks publikasi (`sinta_1`, `sinta_2`, `scopus_q1`–`scopus_q4`) |
| `sort_by` | string | ❌ | `created_at` | Kolom urut: `id`, `kode_pengajuan`, `judul_publikasi_snapshot`, `indexing_snapshot`, `status`, `nominal_disetujui`, `verified_at`, `created_at` |
| `sort_order` | string | ❌ | `desc` | Arah urut: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (`1`–`100`) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar pengajuan hibah publikasi berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "kode_pengajuan": "HP-LKGB-2026-0001",
      "jenis_hibah": "syarat_lk_gb",
      "jenis_hibah_label": "Publikasi Syarat LK/GB",
      "judul_publikasi_snapshot": "Implementasi Model AI pada Pendidikan Vokasi",
      "indexing_snapshot": "scopus_q2",
      "jabatan_fungsional_snapshot": "Lektor",
      "status": "disetujui",
      "nominal_disetujui": "7500000.00",
      "sikeu_pengajuan_id": 88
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

* **403 Forbidden** — Jabatan fungsional tidak memenuhi syarat atau dosen sudah lolos skema 1x seumur hidup.

---

## 4. POST /api/sippm/hibah-publikasi/{jenis}

> Mengajukan hibah publikasi baru (wajib `multipart/form-data` karena mengunggah dokumen pendukung).

### Request Body (`multipart/form-data`)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `publikasi_id` | integer | ✅ | ID publikasi pada `sippm_publikasi_ilmiah` yang terverifikasi UPPM |
| `dokumen_pendukung` | file | ✅ | Berkas pendukung (`pdf,jpg,jpeg,png,doc,docx`, maks 10 MB) |
| `catatan_pengusul` | string | ❌ | Catatan tambahan dari dosen pengusul (maks 2000 karakter) |

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Pengajuan hibah publikasi berhasil dikirim dan menunggu verifikasi Admin UPPM.",
  "data": {
    "id": 1,
    "kode_pengajuan": "HP-LKGB-2026-0001",
    "status": "menunggu_verifikasi",
    "has_dokumen_pendukung": true
  }
}
```

### Response Error

* **422 Unprocessable Entity** — Publikasi belum terverifikasi UPPM, indeks tidak sesuai, judul sudah pernah diterima, atau cooldown 3 tahun belum terpenuhi.
* **403 Forbidden** — Jabatan fungsional tidak sesuai atau sudah lolos seumur hidup.

---

## 5. GET /api/sippm/hibah-publikasi/{id}

> Mengambil rincian lengkap pengajuan hibah publikasi beserta relasi pegawai, publikasi, verifikator, dan status pengajuan SIKEU.

---

## 6. POST /api/sippm/hibah-publikasi/{id}/verify

> Verifikasi pengajuan hibah publikasi oleh Admin UPPM. Jika `action = setujui`, otomatis menerbitkan 1 entri `sikeu_pengajuan_pencairan_kas` (`sumber_type = hibah_sippm`, `kanal = sippm_hibah_publikasi`) agar tampil pada SIKEU Tab **Hibah Internal (SIPPM)**.

### Request Body

```json
{
  "action": "setujui",
  "nominal_disetujui": 7500000,
  "catatan_verifikasi": "Dokumen lengkap dan valid, disetujui untuk pencairan."
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Pengajuan hibah publikasi disetujui dan telah dikirim ke SIKEU (Tab Hibah Internal).",
  "data": {
    "id": 1,
    "status": "disetujui",
    "nominal_disetujui": "7500000.00",
    "tahun_disetujui": 2026,
    "sikeu_pengajuan_id": 88
  }
}
```

### Response Error

* **403 Forbidden** — Selain Admin UPPM / Admin.
* **422 Unprocessable Entity** — Nominal tidak diisi saat menyetujui atau alasan penolakan kosong saat menolak.

---

## 7. GET /api/sippm/hibah-publikasi/{id}/download-dokumen & download-bukti-transfer

> Menghasilkan Signed URL sementara (15 menit) untuk mengunduh dokumen pendukung atau bukti transfer pencairan SIKEU dari disk privat.
