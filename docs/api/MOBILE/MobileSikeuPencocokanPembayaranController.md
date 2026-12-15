# MobileSikeuPencocokanPembayaranController

> **Modul**: MOBILE / SIKEU  
> **Base URL**: `/api/v1/mobile/mahasiswa/sikeu/payment-matches`  
> **Autentikasi**: Bearer Token (Passport) ✅  
> **Dibuat**: 2026-12-14  
> **Diperbarui**: 2026-12-14

API mandiri untuk aplikasi Flutter dan portal mahasiswa. Mahasiswa hanya dapat melihat transaksi migrasi miliknya dan mengirim usulan; pembayaran tidak berubah sebelum disetujui Admin Keuangan.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/mobile/mahasiswa/sikeu/payment-matches` | Daftar transaksi migrasi milik sendiri dan opsi tagihan/komponen tujuan | ✅ Mahasiswa (`sikeu.tagihan.read`) |
| POST | `/api/v1/mobile/mahasiswa/sikeu/payment-matches` | Mengirim usulan pencocokan pembayaran | ✅ Mahasiswa (`sikeu.pembayaran.create`) |

## Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {access_token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST |

## GET `/api/v1/mobile/mahasiswa/sikeu/payment-matches`

Mengambil pembayaran sukses yang memiliki `legacy_source` dan terhubung ke tagihan milik mahasiswa pada token. Respons menyertakan daftar tagihan beserta sisa setiap komponen untuk pemilihan tujuan.

### Response Sukses

```json
{
    "status": "success",
    "message": "Data pembayaran migrasi dan tagihan tujuan berhasil dimuat.",
    "data": {
        "pembayaran": [
            {
                "id": 31,
                "kode_transaksi": "LEG-2024-0031",
                "jumlah_bayar": 1500000,
                "waktu_bayar": "2024-08-12T10:00:00.000000Z",
                "channel_bayar": "MIGRASI",
                "tagihan_asal": {
                    "id": 81,
                    "nomor_tagihan": "INV-MIG-0081"
                },
                "is_eligible": true,
                "status_pencocokan": null,
                "alasan_tidak_eligible": null
            }
        ],
        "tagihan_tujuan": [
            {
                "id": 92,
                "nomor_tagihan": "INV-2024-0092",
                "status": "belum_bayar",
                "details": [
                    {
                        "id": 146,
                        "nama_biaya": "UKT Semester 1",
                        "nominal_bersih": 3000000,
                        "terbayar": 0,
                        "sisa": 3000000
                    }
                ]
            }
        ]
    }
}
```

`status_pencocokan` dapat bernilai `pending`, `approved`, `rejected`, atau `null`. Pengajuan pending/approved tidak dapat diajukan ulang. Pengajuan yang ditolak dapat diajukan kembali setelah memperbaiki pilihan/alasan.

## POST `/api/v1/mobile/mahasiswa/sikeu/payment-matches`

Menyimpan usulan. `to_detail_tagihan_id` menentukan komponen tujuan; pemilik tagihan tujuan, sisa komponen, status transaksi, dan status pengajuan divalidasi ulang di server.

### Request Body

```json
{
    "pembayaran_id": 31,
    "to_detail_tagihan_id": 146,
    "alasan": "Pembayaran ini untuk UKT semester 1, bukan tagihan sementara migrasi."
}
```

### Response Sukses

**201 Created**

```json
{
    "status": "success",
    "message": "Usulan pencocokan pembayaran berhasil dikirim dan menunggu persetujuan admin keuangan.",
    "data": {
        "pembayaran_id": 31,
        "mahasiswa_id": 12,
        "from_tagihan_id": 81,
        "to_tagihan_id": 92,
        "to_detail_tagihan_id": 146,
        "alasan": "Pembayaran ini untuk UKT semester 1, bukan tagihan sementara migrasi.",
        "status": "pending",
        "diajukan_oleh": 367,
        "id": 4
    }
}
```

## Error Responses

**403 Forbidden** — permission tidak dimiliki.

```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**422 Unprocessable Entity** — input tidak valid, pembayaran bukan milik akun, target tidak sesuai kepemilikan, atau sisa komponen tidak cukup.

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "pembayaran_id": [
            "Pembayaran tidak ditemukan pada akun mahasiswa ini."
        ]
    }
}
```

## Catatan

- Flutter mengirim hanya ID pembayaran dan ID detail tagihan. `mahasiswa_id` selalu ditentukan dari relasi profil pada akun token, bukan dari payload klien.
- Pengajuan tidak mengubah alokasi maupun `tagihan_id`; hanya keputusan Admin Keuangan yang menerapkan pencocokan.
