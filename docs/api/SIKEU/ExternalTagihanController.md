# ExternalTagihanController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-05  
> **Diperbarui**: 2026-12-28  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/v1/sikeu/tagihan/external` | Penerbitan Tagihan Eksternal (SPMB, SIAKAD, SIMPEG, SIPPM) | ✅ Bearer |
| GET | `/api/v1/sikeu/pembayaran` | Riwayat transaksi pembayaran tagihan mahasiswa | ✅ Bearer |
| GET | `/api/v1/sikeu/pembayaran/validasi/{kode_transaksi}` | Verifikasi publik bukti pembayaran via QR Code (mendukung kode batch `TRX-LOKET-...`) | ❌ Publik |

---

## POST /api/v1/sikeu/tagihan/external

> Memproses pembuatan invoice/tagihan baru dari sistem eksternal (SPMB/SIAKAD/SIMPEG/SIPPM). Mendukung mahasiswa aktif (`mahasiswa_id`) maupun Calon Mahasiswa SPMB (`calon_mahasiswa_id`). Otomatis membuatkan Virtual Account jika tidak membutuhkan persetujuan pimpinan.

### Request Body

```json
{
    "mahasiswa_id": null,
    "calon_mahasiswa_id": 888,
    "tipe_referensi": "calon_mahasiswa",
    "tahun_akademik_id": 1,
    "source_system": "SPMB",
    "requires_approval": false,
    "jatuh_tempo": "2026-09-05",
    "keterangan": "Pendaftaran Jalur Reguler",
    "details": [
        {
            "jenis_biaya_kode": "SPMB_ADM",
            "nominal": 250000,
            "keterangan": "Biaya Formulir SPMB"
        }
    ],
    "potongan": [
        {
            "tipe": "diskon",
            "nominal_potongan": 50000,
            "keterangan": "Diskon Pendaftaran Early Bird"
        }
    ]
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Tagihan eksternal berhasil diterbitkan dan Virtual Account aktif.",
    "data": {
        "tagihan": {
            "id": 12,
            "mahasiswa_id": null,
            "calon_mahasiswa_id": 888,
            "tipe_referensi": "calon_mahasiswa",
            "nomor_tagihan": "INV-SPMB-20260805-ABC12",
            "total_tagihan": 250000.00,
            "total_potongan": 50000.00,
            "total_bayar": 200000.00,
            "status": "belum_bayar",
            "source_system": "SPMB"
        },
        "virtual_account": {
            "id": 8,
            "va_number": "88826080500012",
            "bank_kode": "BNI",
            "nominal": 200000.00,
            "status": "aktif"
        }
    }
}
```

---

## GET /api/v1/sikeu/pembayaran

> Mengambil riwayat transaksi pembayaran mahasiswa dengan pagination dan filter. Field `bukti_bayar_url` kini mengembalikan *signed URL* untuk berkas privat melalui `FileStorageService::signedUrl()`, tanpa mengekspos path penyimpanan internal (`bukti_bayar_path`). Pengecekan status tutup buku dilakukan lewat *prefetch* `sikeu_periode_akuntansi` (bebas N+1 query).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari kode transaksi, NIM, nama, nomor tagihan, VA, atau catatan |
| `status` | string | ❌ | — | Filter status: `success`, `pending`, `reversed`, `rejected` |
| `channel` | string | ❌ | — | Filter kanal pembayaran (`LOKET_TUNAI`, `LOKET_TRANSFER`, dll.) |
| `tgl_mulai` | date | ❌ | — | Filter tanggal mulai (`YYYY-MM-DD`) |
| `tgl_selesai` | date | ❌ | — | Filter tanggal selesai (`YYYY-MM-DD`) |
| `sort_by` | string | ❌ | `created_at` | `waktu_bayar`, `jumlah_bayar`, `kode_transaksi`, `id`, `created_at`, `status` |
| `sort_order` | string | ❌ | `desc` | `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data retrieved successfully",
    "data": [
        {
            "id": 10,
            "kode_transaksi": "TRX-LOKET-20261226-ABC12-1",
            "nim": "B23064",
            "no_pendaftaran": null,
            "is_calon_mahasiswa": false,
            "nama_mahasiswa": "SILVI HINDUN MAYROHMAH",
            "program_studi": "Teknologi Rekayasa Perangkat Lunak",
            "rincian_pembayaran": "SPP Semester Ganjil",
            "is_legacy": false,
            "has_detail_rincian": true,
            "catatan_bersih": "Setoran loket",
            "status_pencocokan": null,
            "details": [
                {
                    "id": 21,
                    "nama_biaya": "SPP Semester Ganjil",
                    "keterangan": "SPP Semester Ganjil",
                    "nominal": 500000,
                    "potongan": 0,
                    "nominal_bersih": 500000,
                    "terbayar": 500000
                }
            ],
            "tagihan_id": 155108,
            "tagihan": {
                "id": 155108,
                "nomor_tagihan": "INV-MHS-B23064-20261226085933-BRY",
                "mahasiswa_id": 2672,
                "calon_mahasiswa_id": null,
                "total_tagihan": 500000,
                "total_bayar": 500000,
                "status": "lunas",
                "source_system": "SIKEU",
                "rincian": "SPP Semester Ganjil"
            },
            "jumlah_bayar": 500000,
            "kode_unik": null,
            "nominal_transfer": 500000,
            "waktu_bayar": "2026-12-26 14:20:00",
            "channel_bayar": "LOKET_TRANSFER",
            "bank_pengirim": null,
            "unit_kas": {
                "id": 1,
                "nama_kas": "Kas Loket Kampus",
                "kanal": "tunai"
            },
            "is_loket": true,
            "is_periode_ditutup": false,
            "periode_ditutup_nama": null,
            "bukti_bayar_url": "https://api.example.ac.id/api/files/view?expires=1798293068&path=sikeu%2Fbukti_loket%2F2026%2F12%2Fuuid.jpg&signature=...",
            "bukti_uploaded_at": "2026-12-26 14:25:00",
            "alasan_batal": null,
            "dibatalkan_pada": null,
            "auditor_status": null,
            "auditor_catatan": null,
            "auditor_confirmed_at": null,
            "status": "success",
            "catatan": "Setoran loket"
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
    "message": "Permintaan tidak dapat diproses."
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
    "message": "Unauthorized access. Menu ini belum diaktifkan untuk role Anda di database."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "tgl_mulai": ["Format tanggal tidak valid."]
    }
}
```

| Field Baru | Type | Deskripsi |
|---|---|---|
| `is_loket` | boolean | `true` jika kanal adalah `LOKET_TUNAI` atau `LOKET_TRANSFER` |
| `is_periode_ditutup` | boolean | `true` jika tanggal bayar atau hari ini berada pada periode akuntansi berstatus `ditutup` |
| `periode_ditutup_nama` | string\|null | Nama periode akuntansi tertutup terkait |
| `bukti_bayar_url` | string\|null | *Signed URL* privat bukti transfer/setoran bank |
| `bukti_uploaded_at` | string\|null | Waktu unggah bukti bank (`Y-m-d H:i:s`) |
| `alasan_batal` | string\|null | Alasan penghapusan/pembatalan atau pengajuan ke auditor |
| `dibatalkan_pada` | string\|null | Waktu pembatalan (`Y-m-d H:i:s`) |
| `auditor_status` | string\|null | Status konfirmasi auditor (`pending_auditor`, `approved`, `rejected`) |
| `auditor_catatan` | string\|null | Catatan keputusan Auditor Keuangan |
| `auditor_confirmed_at` | string\|null | Waktu konfirmasi Auditor Keuangan (`Y-m-d H:i:s`) |

---

## GET /api/v1/sikeu/pembayaran/validasi/{kode_transaksi}

> Endpoint publik untuk verifikasi keaslian bukti pembayaran melalui QR Code atau tautan `/validasi-pembayaran/{kode_transaksi}`. Mencari `kode_transaksi` secara eksak terlebih dahulu; bila tidak ditemukan dan berformat kode batch loket (`TRX-LOKET-YYYYMMDD-XXXXX`), sistem menggabungkan seluruh baris alokasi batch (`TRX-LOKET-YYYYMMDD-XXXXX-{n}`). Transaksi berstatus `reversed` tetap mengembalikan `200` dengan `is_valid: false`, `alasan_batal`, dan `dibatalkan_pada`.

### Response Sukses (`200 OK` — Valid)

```json
{
    "status": "success",
    "message": "Dokumen pembayaran sah dan terverifikasi di sistem keuangan kampus.",
    "data": {
        "kode_transaksi": "TRX-LOKET-20261228-AB12C",
        "status": "success",
        "is_valid": true,
        "verified_at": "2026-12-28 17:30:00",
        "waktu_bayar": "2026-12-28 17:00:00",
        "jumlah_bayar": 500000,
        "channel_bayar": "LOKET_TUNAI",
        "channel_label": "Tunai di Loket Kasir Kampus",
        "kasir": "Petugas Administrasi Keuangan (Loket Kasir Kampus)",
        "catatan": "Setoran loket",
        "alasan_batal": null,
        "dibatalkan_pada": null,
        "mahasiswa": {
            "nama_mahasiswa": "Budi Santoso",
            "nim": "2026001001",
            "no_pendaftaran": null,
            "is_calon_mahasiswa": false,
            "program_studi": "Teknik Informatika",
            "tahun_angkatan": 2026
        },
        "tagihan": {
            "id": 10,
            "nomor_tagihan": "INV-MHS-20261228-AB12",
            "uraian": "SPP Semester 1",
            "total_tagihan": 500000,
            "total_bayar": 500000,
            "sisa": 0,
            "status": "lunas"
        },
        "security_hash": "sha256..."
    }
}
```

### Response Error

**404 Not Found — Kode Transaksi Tidak Ditemukan**
```json
{
    "status": "error",
    "message": "Dokumen transaksi pembayaran tidak ditemukan atau tidak valid.",
    "data": null
}
```
