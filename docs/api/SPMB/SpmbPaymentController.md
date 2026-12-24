# SpmbPaymentController

> **Modul:** SPMB / SIKEU
> **Base URL:** `/api/spmb`
> **Autentikasi:** Bearer Passport
> **Diperbarui:** 2026-12-24

## Daftar endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/spmb/master/payment-gateway-options` | Pilihan kanal untuk komponen biaya | ✅ `spmb.manage` |
| GET | `/api/spmb/pembayaran` | Tagihan calon yang login | ✅ Pemilik pendaftaran atau `spmb.manage` / `spmb.pendaftaran.read` |
| GET | `/api/spmb/pembayaran/riwayat` | Riwayat transaksi akun yang login | ✅ Sama dengan daftar tagihan; data selalu milik sendiri |
| POST | `/api/spmb/pembayaran/{id}/checkout` | Siapkan pembayaran tagihan | ✅ Pemilik atau petugas pembayaran |

## Request Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Accept` | `application/json` | Ya, pada semua endpoint |
| `Authorization` | `Bearer {token}` | Ya, pada semua endpoint |
| `Content-Type` | `application/json` | Ya, untuk request POST |

## GET /api/spmb/master/payment-gateway-options

Menampilkan katalog kanal yang dapat dikonfigurasi SIKEU, termasuk kanal yang belum memiliki konfigurasi. Setiap opsi berisi `id` konfigurasi nullable, nama, environment nullable, status aktif/konfigurasi, dan apakah adapter pembayaran SPMB tersedia. Credential provider tidak dikembalikan.

| Query parameter | Tipe | Default | Keterangan |
|---|---|---|---|
| `search` | string | - | Pencarian nama gateway, maksimum 200 karakter |
| `page` | integer | `1` | Halaman data, minimum 1 |
| `per_page` | integer | `15` | Jumlah per halaman, minimum 1 dan dipotong ke maksimum 100 |
| `sort_by` | string | `gateway_name` | `gateway_name` atau `id` |
| `sort_order` | string | `asc` | `asc` atau `desc` |

```json
{
  "status": "success",
  "message": "Pilihan kanal pembayaran berhasil dimuat.",
  "data": [
    {"id": null, "gateway_name": "midtrans", "environment": null, "is_active": false, "is_configured": false, "is_spmb_supported": true}
  ],
  "meta": {"current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1}
}
```

Opsi mencakup `xendit`, `midtrans`, `duitku`, `bsn_h2h`, dan `rekening_manual` meskipun belum dikonfigurasi. Pilihan yang belum disiapkan tetap dapat disimpan sebagai `payment_gateway_name` pada komponen; penerbitan tagihan hanya berjalan setelah gateway didukung dan aktif. Nama pilihan kosong berarti mengikuti default SIKEU ketika tagihan baru diterbitkan. Credential provider tidak pernah dikembalikan.

## GET /api/spmb/pembayaran

Hanya menampilkan tagihan milik pendaftaran pengguna yang login. Petugas dengan `spmb.manage` atau `spmb.pendaftaran.read` dapat membuka endpoint, tetapi data tetap dibatasi pada kepemilikan akun. Pengguna tanpa pendaftaran dan tanpa permission tersebut menerima 403.

| Query parameter | Tipe | Default | Keterangan |
|---|---|---|---|
| `tahap` | string | semua | `pendaftaran` atau `daftar_ulang` |
| `search` | string | - | Pencarian nomor tagihan |
| `page` | integer | `1` | Halaman data, minimum 1 |
| `per_page` | integer | `15` | Jumlah per halaman, minimum 1 dan dipotong ke maksimum 100 |
| `sort_by` | string | `id` | `id`, `nomor_tagihan`, atau `created_at` |
| `sort_order` | string | `asc` | `asc` atau `desc` |

```json
{
  "status": "success",
  "message": "Tagihan pembayaran SPMB berhasil dimuat.",
  "data": [
    {
      "id": 91,
      "nomor_tagihan": "INV-SPMB-20261111-ABC12",
      "status": "belum_bayar",
      "tipe_referensi": "spmb_pendaftaran",
      "payment_gateway_config_id": 12,
      "gateway_name": "midtrans",
      "environment": "sandbox",
      "total_tagihan": 104440,
      "biaya_admin": 4440,
      "total_potongan": 10000,
      "total_denda": 0,
      "total_bayar": 0,
      "sisa_tagihan": 94440,
      "jatuh_tempo": "2026-12-11",
      "details": [{"id": 101, "keterangan": "Biaya pendaftaran", "nominal": 100000}, {"id": 102, "keterangan": "Biaya Layanan Virtual Account (fee + PPN)", "nominal": 4440}],
      "virtual_account": null
    }
  ],
  "meta": {"current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1}
}
```

`biaya_admin` (number) adalah biaya gateway yang **sudah termasuk** dalam `total_tagihan`, sehingga tidak dijumlahkan lagi; `0` bila tidak ada.

Envelope list hanya memakai `status`, `message`, `data`, dan `meta`. Daftar kosong menghasilkan 200 dan `data: []`.

## GET /api/spmb/pembayaran/riwayat

Pembayaran yang tercatat di SIKEU atas tagihan SPMB milik akun yang login, ditambah checkout online yang masih menunggu atau kedaluwarsa. Diperbarui 2026-12-24.

| Query | Tipe | Keterangan |
|---|---|---|
| `search` | string | Nomor tagihan, kode transaksi, atau metode |
| `tahap` | `pendaftaran` \| `daftar_ulang` | Filter tahap tagihan |
| `status` | lihat nilai `status` di bawah | Filter status |
| `metode` | string | Sebagian nama metode |
| `tanggal_dari`, `tanggal_sampai` | `Y-m-d` | Rentang tanggal transaksi |
| `nominal_min`, `nominal_max` | number | Rentang nominal |
| `sort_by` | `waktu` \| `nominal` | Default `waktu` |
| `sort_order` | `asc` \| `desc` | Default `desc` |
| `page`, `per_page` | integer | Default 1 dan 15, maksimum 100 |

**200 OK**
```json
{
    "status": "success",
    "message": "Riwayat transaksi SPMB berhasil dimuat.",
    "data": [
        {
            "id": "bayar-12",
            "kode_transaksi": "SPMB-CHECKOUT-7",
            "waktu": "2026-12-22T09:15:00+07:00",
            "nominal": 2000000,
            "biaya_bank": 0,
            "metode": "MIDTRANS_BANK_TRANSFER",
            "status": "success",
            "status_label": "Berhasil",
            "punya_kwitansi": true,
            "nomor_tagihan": "INV-SPMB-20261221-ABCDE",
            "tahap": "daftar_ulang"
        }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 }
}
```

Nilai `status`: `success`, `pending`, `failed`, `reversed`, `rejected`, `menunggu`, `expired`. Hanya `success` yang sudah mengurangi tagihan.

**401 Unauthorized** (belum login)
```json
{ "status": "error", "message": "Token tidak valid atau sesi telah berakhir." }
```

**403 Forbidden** (akun tanpa pendaftaran dan tanpa izin SPMB)
```json
{ "status": "error", "message": "This action is unauthorized." }
```

**422 Unprocessable Content** (mis. `?sort_by=abc`)
```json
{ "status": "error", "message": "The selected sort by is invalid.", "errors": { "sort_by": ["The selected sort by is invalid."] } }
```

---

## POST /api/spmb/pembayaran/{id}/checkout

> **Nominal bebas (daftar ulang):** body opsional `nominal` (numeric, rupiah bulat, >= 1) hanya berlaku untuk tagihan `spmb_daftar_ulang` berkanal Midtrans/Xendit. Tanpa `nominal` = bayar seluruh sisa. `nominal` > sisa, non-bulat, atau dikirim untuk tagihan pendaftaran, VA lama, atau H2H = `422` (`errors.nominal`). Tanpa nominal minimal dan tanpa jatuh tempo sisa. Tiap checkout yang settle mencatat satu pembayaran sebesar `nominal`; status tagihan menjadi `sebagian` bila `sisa_tagihan` > 0 dan `lunas` bila 0. Daftar ulang baru lunas (NIM/konversi diproses) setelah semua tagihan daftar ulang `lunas`. `amount` dan `payment_gateway_config_id` tetap dilarang.

Pemilik ditentukan melalui relasi `tagihan.calonMahasiswa.user_id`. Petugas dapat menyiapkan checkout dengan permission `sikeu.paymentgateway.manage` atau `sikeu.pembayaran.create`. Body bersifat opsional: tanpa body = bayar seluruh sisa tagihan. Browser tidak menentukan provider maupun status lunas. Field `amount` dan `payment_gateway_config_id` dilarang (`422`). Field `nominal` hanya diizinkan untuk tagihan `spmb_daftar_ulang` berkanal Midtrans/Xendit; untuk tagihan lain, VA lama, atau H2H nilainya harus sama dengan sisa atau ditolak `422`.

**Contoh request (daftar ulang, bayar sebagian):**

```json
{ "nominal": 100000 }
```

**422 — nominal melebihi sisa:**

```json
{
  "message": "Nominal melebihi sisa tagihan (Rp 200.000).",
  "errors": { "nominal": ["Nominal melebihi sisa tagihan (Rp 200.000)."] }
}
```

**200 — Midtrans Snap popup:**

```json
{
  "status": "success",
  "message": "Instruksi pembayaran berhasil disiapkan.",
  "data": {
    "method": "snap",
    "gateway_name": "midtrans",
    "environment": "sandbox",
    "order_id": "SPMB-91-01JEXAMPLE",
    "amount": 90000,
    "snap_token": "<snap-token>",
    "client_key": "SB-Mid-client-example",
    "redirect_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/example",
    "expires_at": "2026-11-12T00:00:00.000000Z"
  }
}
```

Frontend memuat Snap JS sesuai `environment` dan membuka popup pada halaman yang sama menggunakan `snap_token`. `client_key` adalah key publik, bukan Server Key. `redirect_url` hanya sebagai informasi/fallback provider dan tidak ditampilkan sebagai tombol tambahan untuk Midtrans. Callback/browser selesai tidak menandai lunas; hanya konfirmasi backend yang mengubah status.

**200 — Xendit invoice redirect:**

```json
{
  "status": "success",
  "message": "Instruksi pembayaran berhasil disiapkan.",
  "data": {
    "method": "redirect",
    "gateway_name": "xendit",
    "environment": "sandbox",
    "order_id": "SPMB-91-01JEXAMPLE",
    "amount": 90000,
    "redirect_url": "https://checkout.xendit.co/web/example",
    "expires_at": "2026-11-12T00:00:00.000000Z"
  }
}
```

Checkout pending dengan nominal yang sama dipakai ulang selama masih berlaku. Semua order disimpan di `sikeu_payment_checkouts`, termasuk percobaan gagal, agar callback tidak ditebak dari ID calon/tagihan.

**200 — H2H bank:**

```json
{
  "status": "success",
  "message": "Instruksi pembayaran berhasil disiapkan.",
  "data": {
    "method": "h2h",
    "gateway_name": "bsn_h2h",
    "amount": 90000,
    "bank_name": "BTN Syariah",
    "id_billing": 991,
    "id_tagihan": "bridge-991",
    "custid": "REG-2026-123",
    "nominal": 90000,
    "va_fee": 1500,
    "total_bridge": 91500,
    "reused": false
  }
}
```

Billing dibuat melalui bridge yang dikonfigurasi di SIKEU. Billing yang sudah diterbitkan dipakai ulang. Fee bridge tetap berada di luar tagihan RAG; sinkronisasi mengalokasikan maksimal sisa tagihan.

Tagihan lama tanpa mapping dapat mengembalikan `method: "virtual_account"`, `va_number`, `bank_name`, `amount`, dan `expires_at` dari VA yang benar-benar tersimpan dan aktif. Tidak membuat VA lokal pengganti untuk kegagalan kanal eksplisit.

**Biaya admin per transaksi (Diperbarui 2026-12-24).** Bila tagihan memuat biaya gateway (`biaya_admin`), pembayaran sebagian menagih `nominal + biaya_admin`; sisa tagihan berkurang sebesar `nominal`. Pelunasan menagih sisa saja karena sudah memuat biaya tersebut. `nominal` sebagian harus lebih kecil dari `sisa_tagihan - biaya_admin` (422). Respons Midtrans/Xendit memuat `data.admin_fee` (biaya tambahan di atas nominal, `0` pada pelunasan).

```json
{ "status": "success", "message": "Instruksi pembayaran berhasil disiapkan.", "data": { "method": "snap", "gateway_name": "midtrans", "amount": 2004440, "admin_fee": 4440 } }
```

## Response Error

| Status | Kondisi |
|---|---|
| 400 | Format request/body tidak dapat diproses |
| 401 | Token login tidak tersedia/tidak valid |
| 403 | Tidak memiliki permission opsi atau bukan pemilik/petugas checkout |
| 404 | ID tagihan tidak ditemukan |
| 422 | Parameter tidak valid, tagihan lunas/belum disetujui, VA lama kedaluwarsa, kanal nonaktif/berubah, credential belum lengkap, atau checkout sedang dibuat |
| 502 | Provider/bridge gagal atau respons checkout tidak valid |

### Response Error (400 Bad Request)

```json
{
  "status": "error",
  "message": "Format request tidak dapat diproses."
}
```

### Response Error (401 Unauthorized)

```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

### Response Error (403 Forbidden)

```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melakukan aksi ini."
}
```

### Response Error (404 Not Found)

```json
{
  "status": "error",
  "message": "Data tagihan tidak ditemukan."
}
```

### Response Error (422 Unprocessable Content)

```json
{
  "status": "error",
  "message": "Kanal pembayaran tagihan tidak aktif atau konfigurasinya telah berubah. Hubungi panitia SPMB.",
  "errors": {
    "payment_gateway_config_id": [
      "Kanal pembayaran tagihan tidak aktif atau konfigurasinya telah berubah. Hubungi panitia SPMB."
    ]
  }
}
```

### Response Error (502 Bad Gateway)

```json
{
  "status": "error",
  "message": "Layanan pembayaran belum dapat membuat checkout. Silakan coba kembali."
}
```

## Operasional

Terapkan migrasi `2026_11_11_140000_add_spmb_payment_channels.php`, aktifkan kanal dan credential yang sesuai melalui SIKEU, lalu pilih kanal pada komponen biaya SPMB. Pemetaan COA dan unit kas kanal harus lengkap; kegagalan pembukuan menyebabkan rollback pelunasan untuk diproses ulang setelah konfigurasi diperbaiki. Konfigurasi sandbox dan produksi tidak boleh dicampur. Pengubahan environment ditolak selama kanal masih memiliki tagihan yang belum lunas.

Untuk H2H, jalankan sinkronisasi bank yang sudah tersedia (`php artisan sikeu:sync-h2h`). Email memakai worker queue `notifications,default`. Credential produksi, callback dashboard provider, dan pembayaran bank nyata perlu diverifikasi pada deployment.
