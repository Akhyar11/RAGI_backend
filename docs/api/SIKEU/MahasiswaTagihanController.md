# MahasiswaTagihanController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-05  
> **Diperbarui**: 2026-12-30  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/mahasiswa/tagihan` | Portal rincian tagihan semester mahasiswa aktif | ✅ Mahasiswa |
| GET | `/api/v1/sikeu/mahasiswa/invoice/{id}` | Unduh / Generate Surat Invoice Tagihan Resmi | ✅ Mahasiswa |
| GET | `/api/v1/sikeu/mahasiswa/rekening-tujuan` | Rekening kampus tujuan transfer manual — hanya bank_manual BNI/BSN aktif bernomor rekening (tanpa saldo) | ✅ Mahasiswa |
| POST | `/api/v1/sikeu/pembayaran/manual-init` | Inisiasi transfer manual: kunci nominal + kode unik 1-499 per tagihan (`nominal_transfer = jumlah + kode`). Idempoten: kombinasi tagihan + rekening + nominal yang sama mengembalikan kode yang sudah ada (`reused: true`); ganti rekening/nominal → kode baru | ✅ Mahasiswa |
| POST | `/api/v1/sikeu/pembayaran/manual-upload` | Unggah bukti transfer manual — mode `pembayaran_id` (lampirkan ke inisiasi) atau legacy (`tagihan_id` + rekening + nominal, kode unik dibuat otomatis) | ✅ Mahasiswa |
| GET | `/api/v1/sikeu/mahasiswa/payment-channels` | Daftar seluruh kanal pembayaran aktif (multi-channel: Midtrans, Xendit, BSN H2H) beserta biaya admin masing-masing | ✅ Mahasiswa |
| GET | `/api/v1/sikeu/mahasiswa/akses-pembayaran` | Daftar mahasiswa & pengaturan batas semester pembayaran mandiri | ✅ `sikeu.tagihan.update` |
| PUT | `/api/v1/sikeu/mahasiswa/{id}/akses-pembayaran` | Perbarui batas semester bayar & izin bayar mendatang per mahasiswa | ✅ `sikeu.tagihan.update` |
| POST | `/api/v1/sikeu/mahasiswa/akses-pembayaran/bulk` | Terapkan batas semester bayar & izin bayar mendatang secara massal | ✅ `sikeu.tagihan.update` |

> **Penguncian menunggu validasi**: tagihan yang punya pembayaran manual `pending` berbukti dikunci untuk pembayaran lain (`pay-bills`, `manual-init`, `manual-upload` → 422) sampai disetujui/ditolak. `myBills` menyertakan `pending_verification` dan `last_rejection` (alasan penolakan keuangan).

---

## GET /api/v1/sikeu/mahasiswa/tagihan

> Menampilkan tagihan yang tercatat untuk profil mahasiswa yang terhubung ke akun login. Tagihan bersumber dari penetapan admin keuangan; mahasiswa tidak dapat mengganti identitas pemilik melalui parameter request.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "data": [
        {
            "id": 1,
            "nomor_tagihan": "INV-SIAKAD-20260801-001",
            "source_system": "SIAKAD",
            "total_tagihan": 3500000.00,
            "total_potongan": 500000.00,
            "total_bayar": 0.00,
            "sisa_tagihan": 3000000.00,
            "status": "belum_bayar",
            "requires_approval": true,
            "status_approval": "approved",
            "can_pay": true,
            "h2h_billing_id": 9911,
            "h2h_id_tagihan": "BILL-9911",
            "h2h_custid": "20240001",
            "h2h_base_amount": 3000000,
            "h2h_admin_fee": 2750,
            "h2h_total_bridge": 3002750,
            "jatuh_tempo": "2026-09-01",
            "virtual_account": {
                "va_number": "8882026080001",
                "bank_nama": "Bank BNI",
                "status": "aktif"
            }
        }
    ]
}
```

Field `h2h_base_amount`, `h2h_admin_fee`, dan `h2h_total_bridge` merepresentasikan nominal billing H2H yang diterbitkan dan fee snapshot-nya. Nilainya `null` sebelum billing H2H diterbitkan; perubahan konfigurasi fee setelah penerbitan tidak mengubah nominal billing yang sudah ada.


---

## GET /api/v1/sikeu/mahasiswa/payment-channels

> Mengambil seluruh daftar kanal pembayaran yang berstatus aktif (`midtrans`, `xendit`, `bsn_h2h`). Setiap kanal menyertakan `gateway_name` dan `fee` (biaya admin termasuk PPN jika `charge_fee_to_payer` aktif, atau `0` jika ditanggung kampus).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Daftar saluran pembayaran berhasil diambil.",
    "data": [
        {
            "id": "XENDIT",
            "gateway_name": "xendit",
            "name": "Xendit Checkout",
            "code": "XENDIT",
            "type": "CHECKOUT",
            "category": "instant",
            "prefix": "XENDIT",
            "logo_color": "from-blue-700 to-indigo-800",
            "badge": "Utama",
            "description": "Pilih metode pembayaran yang tersedia pada halaman checkout Xendit.",
            "fee": 4500,
            "is_active": true,
            "is_direct_gateway": true,
            "checkout_label": "Lanjut ke Xendit"
        },
        {
            "id": "MIDTRANS",
            "gateway_name": "midtrans",
            "name": "Multi Channel Bank",
            "code": "MIDTRANS",
            "type": "SNAP",
            "category": "instant",
            "prefix": "SNAP",
            "logo_color": "from-blue-600 to-indigo-700",
            "badge": "Gateway aktif",
            "description": "Bayar via Transfer Bank, Virtual Account (VA), QRIS, e-wallet, atau kartu.",
            "fee": 4440,
            "is_active": true,
            "is_direct_gateway": true,
            "checkout_label": "Bayar via Multi Channel Bank"
        },
        {
            "id": "BSN",
            "gateway_name": "bsn_h2h",
            "name": "VA BSN",
            "code": "BSN",
            "type": "VIRTUAL_ACCOUNT",
            "category": "va",
            "prefix": "H2H",
            "logo_color": "from-teal-700 to-emerald-800",
            "badge": "Billing H2H",
            "description": "Terbitkan nomor Virtual Account BSN (BTN Syariah) untuk 1 atau lebih tagihan dalam 1 transaksi.",
            "fee": 1500,
            "is_active": true,
            "is_direct_gateway": true,
            "checkout_label": "Terbitkan VA BSN"
        }
    ]
}
```

---

## GET /api/v1/sikeu/mahasiswa/akses-pembayaran

> Daftar mahasiswa beserta pengaturan `batas_semester_bayar` dan `izinkan_bayar_mendatang` (mendukung filter `search`, `angkatan`, `program_studi_id`, `per_page`).
>
> Memerlukan permission `sikeu.tagihan.update` (juga dipakai pencarian mahasiswa pada koreksi pencocokan). Didaftarkan lewat migrasi `2026_12_30_000001` dan diberikan ke role `admin_keuangan_pembayaran`.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data akses pembayaran mahasiswa berhasil dimuat.",
    "data": [
        {
            "id": 2672,
            "nim": "B23064",
            "nama_lengkap": "SILVI HINDUN MAYROHMAH",
            "angkatan": 2023,
            "program_studi_id": 9,
            "batas_semester_bayar": 7,
            "izinkan_bayar_mendatang": false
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

---

## PUT /api/v1/sikeu/mahasiswa/{id}/akses-pembayaran

> Memperbarui `batas_semester_bayar` (nullable, 1–14) dan `izinkan_bayar_mendatang` (boolean) untuk satu mahasiswa.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Batas semester pembayaran untuk SILVI HINDUN MAYROHMAH berhasil diperbarui.",
    "data": {
        "id": 2672,
        "nim": "B23064",
        "nama_lengkap": "SILVI HINDUN MAYROHMAH",
        "batas_semester_bayar": 7,
        "izinkan_bayar_mendatang": false
    }
}
```

### Response Error (422 Unprocessable Entity)

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "izinkan_bayar_mendatang": ["The izinkan bayar mendatang field is required."]
    }
}
```

---

## POST /api/v1/sikeu/mahasiswa/akses-pembayaran/bulk

> Menerapkan pengaturan `batas_semester_bayar` dan `izinkan_bayar_mendatang` secara massal berdasarkan `angkatan`, `program_studi_id`, atau `mahasiswa_ids`.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Batas semester pembayaran berhasil diterapkan ke 120 mahasiswa.",
    "data": {
        "updated_count": 120
    }
}
```

### Response Error (422 Unprocessable Entity)

```json
{
    "status": "error",
    "message": "Pilih minimal Angkatan, Program Studi, atau daftar mahasiswa."
}
```

---

## Pembaruan Program Khusus & Visibilitas Nominal

- **`GET /api/v1/sikeu/mahasiswa/tagihan-saya` (`myBills`) & `GET /api/v1/sikeu/mahasiswa/riwayat-pembayaran` (`myPaymentHistory`)**:
  - Menambahkan field `program_khusus_id` (`integer|null`) dan `is_nominal_hidden` (`boolean`).
  - Apabila `is_nominal_hidden = true`, seluruh field nominal (`total_tagihan`, `total_potongan`, `total_denda`, `total_bayar`, `sisa_bayar`, `jumlah_bayar`, `kode_unik`, `nominal_transfer`, `h2h_*`, serta `details[].nominal/potongan/nominal_bersih`) dikembalikan sebagai `null`.
- **`GET /api/v1/sikeu/mahasiswa/akses-pembayaran`, `PUT .../akses-pembayaran`, & `POST .../akses-pembayaran/bulk`**:
  - Mendukung filter & input `program_khusus_id` (`nullable|integer|exists:siakad_program_khusus,id`) dan `is_nominal_hidden` (`boolean`). Mengembalikan `422 Unprocessable Entity` jika `program_khusus_id` tidak ditemukan di `siakad_program_khusus`.

---

## Pembaruan Riwayat Pembayaran Migrasi & Rincian Komponen

- **`GET /api/v1/sikeu/mahasiswa/riwayat-pembayaran` (`myPaymentHistory`)**:
  - Tagihan dengan `source_system = LEGACY_MIGRATOR` dan `tahun_akademik_id = null` kini menampilkan `periode_label = "Riwayat Migrasi"` (bukan `"Semester 1"`).
  - `rincian_pembayaran` menggunakan prioritas `sikeu_detail_tagihan` → `catatan_approval` → `catatan_bersih` (prefix `NIM: ... | ` dibersihkan) → `"Pembayaran Migrasi (belum dirinci)"`.
  - Field tambahan: `is_legacy` (`boolean`), `has_detail_rincian` (`boolean`), `catatan_bersih` (`string|null`), dan `details[].terbayar` (`float|null`).
- **Komponen Pembayaran Mahasiswa (`MobileMahasiswaService::getKomponenPembayaran`)**:
  - Status komponen kini mendukung `sebagian` ketika total `sikeu_detail_tagihan.terbayar` (termasuk dari migrasi) > 0 namun masih di bawah tarif komponen, serta mengembalikan `terbayar`, `sisa`, `is_legacy_paid`, dan `riwayat_pembayaran_refs`.
