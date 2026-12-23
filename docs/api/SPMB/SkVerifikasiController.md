# SkVerifikasiController

> **Modul**: SPMB / **Base URL**: `/api/v1/spmb/sk` / **Autentikasi**: tidak ada (publik) / **Dibuat**: 2026-12-23

Memeriksa keaslian SK Tanda Lulus lewat QR pada surat. QR berisi `{FRONTEND_URL}/validasi-sk/{token}`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/spmb/sk/validasi/{token}` | Memeriksa keaslian SK Tanda Lulus dari token QR | Publik |

## GET `/api/v1/spmb/sk/validasi/{token}`

### Request Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Accept` | `application/json` | Disarankan |

Tidak memerlukan header `Authorization`.

### Path Parameter

| Nama | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `token` | string (40 karakter) | Ya | Token acak dari URL pada QR |

Tidak ada query parameter maupun request body (bukan endpoint daftar, tanpa pagination).

### Response

Throttle 30 permintaan per menit.

**200**
```json
{
    "status": "success",
    "message": "Surat ini diterbitkan oleh sistem.",
    "data": {
        "nomor_sk": "001/DI/INDO/XII/2026",
        "no_pendaftaran": "SPMB-2026-0001",
        "nama": "AHMAD FAUZI",
        "program_studi": "Farmasi",
        "jenjang": "D3",
        "hasil": "diterima",
        "jalur": "Jalur A",
        "gelombang": "Gelombang I",
        "tanggal_penetapan": "23 Desember 2026",
        "nama_penandatangan": "Nama Pejabat",
        "jabatan_penandatangan": "Rektor",
        "diterbitkan_at": "23 Desember 2026 10:00",
        "verified_at": "23 Desember 2026 11:00"
    }
}
```

**404**: token tidak terdaftar, data diubah, QR dicabut, atau status pendaftar tidak lagi lulus.
```json
{ "status": "error", "message": "Surat tidak terdaftar atau sudah tidak berlaku." }
```

**429**: melebihi batas permintaan.
```json
{ "message": "Too Many Attempts." }
```

`data.nomor_sk` bernilai `null` untuk surat yang diterbitkan tanpa nomor.

## Konfigurasi

- `FRONTEND_URL` harus alamat publik agar QR bisa dipindai dari ponsel.
- `APP_KEY` menandatangani data surat. Saat merotasi kunci, masukkan kunci lama ke `APP_PREVIOUS_KEYS`.
