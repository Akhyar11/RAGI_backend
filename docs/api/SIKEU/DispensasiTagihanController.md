# DispensasiTagihanController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-05  
> **Diperbarui**: 2026-12-14

## Otorisasi

- Mahasiswa dengan `sikeu.dispensasi.read` hanya dapat melihat, membuka detail, dan mencetak dispensasi miliknya sendiri.
- Mahasiswa dengan `sikeu.dispensasi.create` hanya dapat mengajukan dispensasi untuk tagihan miliknya sendiri, termasuk bila memiliki role tambahan seperti Admin LPPM.
- Pengelola memerlukan permission `sikeu.dispensasi.read` untuk daftar/detail dan `sikeu.dispensasi.approve` atau `sikeu.dispensasi.reject` untuk menghapus.
- Role administratif modul tanpa permission dispensasi yang sesuai tidak otomatis mendapat akses; request tanpa izin menerima `403 Forbidden`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/dispensasi` | List permohonan dispensasi pembayaran (mahasiswa: hanya milik sendiri) | ✅ Bearer |
| POST | `/api/v1/sikeu/dispensasi` | Pengajuan permohonan dispensasi baru | ✅ Bearer |
| GET | `/api/v1/sikeu/dispensasi/{id}` | Detail permohonan dispensasi | ✅ Bearer |
| GET | `/api/v1/sikeu/dispensasi/{id}/cetak-bukti` | Cetak Surat Bukti Dispensasi Resmi (+hash QR, mahasiswa: hanya milik sendiri) | ✅ Bearer |
| DELETE | `/api/v1/sikeu/dispensasi/{id}` | Hapus dispensasi (khusus pengelola berizin; ditolak bila sudah ada pembayaran cicilan) | ✅ Bearer |
| POST | `/api/v1/sikeu/dispensasi/batch-delete` | Hapus banyak dispensasi sekaligus (maks. 100 ID, atomik) | ✅ `sikeu.dispensasi.approve` / `reject` |
| GET | `/api/v1/sikeu/dispensasi/validasi/{signature_hash}` | Verifikasi publik surat via QR Code | ❌ Publik |

---

## GET /api/v1/sikeu/dispensasi

> List server-side (paginasi 15/halaman). Filter prodi + angkatan dulu ala legacy agar tidak memuat seluruh data.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari ID / mahasiswa_id / alasan / nomor tagihan |
| `status` | string | ❌ | — | `pending`, `approved`, `rejected` |
| `mahasiswa_id` | integer | ❌ | — | Filter satu mahasiswa |
| `program_studi_id` | integer | ❌ | — | Filter prodi (via relasi mahasiswa) |
| `angkatan` | integer | ❌ | — | Filter tahun angkatan (via relasi mahasiswa) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "data": {
        "current_page": 1,
        "data": [
            {
                "id": 3,
                "mahasiswa_id": 12,
                "nama_mahasiswa": "Ahmad Dahlan",
                "nim": "2401001",
                "prodi": "Teknik Informatika",
                "status": "pending",
                "has_unpaid_previous_dispensation": false
            }
        ],
        "total": 42,
        "per_page": 15,
        "last_page": 3
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

---

## POST /api/v1/sikeu/dispensasi

> Mengajukan permohonan penundaan atau cicilan pembayaran tagihan. Memeriksa otomatis tunggakan dispensasi sebelumnya (`has_unpaid_previous_dispensation`).

### Request Body

```json
{
    "tagihan_id": 1,
    "mahasiswa_id": 101,
    "tipe_dispensasi": "penundaan_jatuh_tempo",
    "jatuh_tempo_baru": "2026-10-15",
    "jumlah_cicilan": 1,
    "nominal_per_cicilan": 3000000,
    "alasan": "Menunggu bantuan dana orang tua akhir bulan",
    "nomor_surat_arsip_id": 123,
    "nomor_surat_arsip": "B/123/UNIV/X/2026"
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Permohonan dispensasi berhasil diajukan dan menunggu persetujuan pimpinan.",
    "warning_unpaid_previous": false,
    "data": {
        "id": 4,
        "tagihan_id": 1,
        "mahasiswa_id": 101,
        "status": "pending"
    }
}
```

---

## DELETE /api/v1/sikeu/dispensasi/{id}

> Hapus permohonan dispensasi. Status tagihan dikembalikan normal (`belum_bayar`/`sebagian`) bila masih berstatus `dispensasi`. Aksi tercatat di audit log.

### Guard record pembayaran

Ditolak (`422`) hanya bila tagihan terkait sudah memiliki pembayaran cicilan **beneran**, yaitu pembayaran sukses yang tercatat **setelah skema dispensasi disetujui** (atau diajukan bila belum disetujui). Pembayaran biasa sebelum dispensasi ada tidak dihitung:

### Jurnal memorandum persetujuan

Saat dispensasi disetujui, sistem mencatat jurnal memorandum `JRN-DSP-*` bernilai nol (tanpa efek saldo) sebagai jejak di buku. Cicilan/penundaan tidak memindahkan nilai sehingga tidak ada jurnal berpasangan; mutasi kas tetap dicatat normal (`Dr Kas / Cr Piutang`) saat cicilan dibayar.

```json
{
    "status": "error",
    "message": "Dispensasi tidak dapat dihapus karena tagihan INV-... sudah memiliki 2 pembayaran cicilan tercatat (... IDR). Hapus/batalkan pembayaran terlebih dahulu bila memang harus dihapus.",
    "data": { "payment_count": 2, "total_bayar": 2000000 }
}
```

---

## GET /api/v1/sikeu/dispensasi/validasi/{signature_hash}

> Verifikasi publik surat dispensasi via QR Code (tanpa login). `signature_hash` (`SIG-DISP-XXXX`) disimpan saat approval dan tercetak di surat.

### Response Sukses

```json
{
    "status": "success",
    "message": "Surat dispensasi sah dan terverifikasi di sistem keuangan kampus.",
    "data": {
        "nomor_dispensasi": "DISP-2026-00012",
        "status": "approved",
        "is_valid": true,
        "tipe_dispensasi": "cicilan",
        "nominal_per_cicilan": 1000000,
        "mahasiswa": { "nama_mahasiswa": "...", "nim": "..." },
        "tagihan": { "nomor_tagihan": "INV-...", "sisa": 3000000 },
        "security_hash": "SIG-DISP-XXXX"
    }
}
```

---

## POST `/api/v1/sikeu/dispensasi/batch-delete`

> Menghapus banyak pengajuan dispensasi sekaligus (maks. 100 ID). Memerlukan izin `sikeu.dispensasi.approve` atau `sikeu.dispensasi.reject`.

### Request Body

```json
{
    "ids": [1, 2]
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "2 dispensasi berhasil dihapus.",
    "data": null
}
```

### Response Error

**400 Bad Request**
```json
{
    "status": "error",
    "message": "Terdapat 1 dispensasi yang sudah memiliki pembayaran cicilan tercatat sehingga tidak dapat dihapus."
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
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi penghapusan dispensasi gagal.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus dispensasi terpilih."
}
```

### Catatan

- Status tagihan yang masih `dispensasi` dikembalikan otomatis (`lunas`/`sebagian`/`belum_bayar`) dan ikut dicatat pada `core_audit_logs`.
