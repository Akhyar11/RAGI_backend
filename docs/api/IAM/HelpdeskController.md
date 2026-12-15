# HelpdeskController — Chat Pengaduan ke Unit TI

- **Modul:** IAM
- **Base URL:** `/api/v1/helpdesk`
- **Autentikasi:** Bearer Token (`auth:api`)
- **Status:** Dibuat (2026-12-15)

## Request Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer {token}` | Ya |
| `Accept` | `application/json` | Ya |
| `Content-Type` | `multipart/form-data` (hanya kirim pesan) | Untuk POST pesan |

| Method | Endpoint | Keterangan | Izin |
|---|---|---|---|
| GET | `/saya/ringkasan` | Label balasan, jumlah belum dibaca, aturan lampiran | login |
| GET | `/saya` | Pesan milik sendiri (200 terbaru); menandai balasan sudah dibaca | login |
| POST | `/saya/pesan` | Kirim pengaduan (30/menit) | login |
| GET | `/percakapan` | Daftar percakapan | `iam.helpdesk.read` |
| GET | `/percakapan/{id}` | Isi percakapan; ditandai dibaca bila punya izin balas | `iam.helpdesk.read` |
| POST | `/percakapan/{id}/pesan` | Balas sebagai Unit TI (60/menit) | `iam.helpdesk.manage` |

## Query & Body

`GET /percakapan`

| Parameter | Default | Keterangan |
|---|---|---|
| `search` | - | Username atau email, maks 150 |
| `status` | - | `belum_dibaca` |
| `sort_order` | `desc` | `asc` atau `desc` menurut pesan terakhir |
| `page` | `1` | Halaman |
| `per_page` | `15` | Maks 100 |

`POST` pesan: `isi` (maks 4000, wajib bila tanpa lampiran), `lampiran` (jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, ppt, pptx, txt; maks `HELPDESK_MAKS_LAMPIRAN_KB`, default 10240).

## Response Sukses

### `GET /saya/ringkasan` (200)

```json
{
  "status": "success",
  "message": "Ringkasan chat berhasil diambil.",
  "data": {
    "saluran_pengguna": "helpdesk.pengguna.25",
    "label_balasan": "Unit TI",
    "belum_dibaca": 1,
    "notifikasi_belum_dibaca": 1,
    "notifikasi_terakhir_at": "2026-12-15 10:00:00",
    "retensi_lampiran_hari": 7,
    "maks_lampiran_kb": 10240,
    "tipe_lampiran": ["jpg", "jpeg", "png", "webp", "pdf", "doc", "docx", "xls", "xlsx", "ppt", "pptx", "txt"]
  }
}
```

### `GET /saya` dan `GET /percakapan/{id}` (200)

```json
{
  "status": "success",
  "message": "Percakapan berhasil diambil.",
  "data": [
    {
      "id": 1,
      "isi": "Tidak bisa login",
      "is_balasan": false,
      "pengirim": "Budi Santoso",
      "lampiran": { "nama": "bukti.png", "ukuran": 10240, "is_gambar": true, "kedaluwarsa": false, "url": "https://api.contoh.test/api/files/view?path=iam%2Fhelpdesk%2F2026%2F12%2Fa1.png&signature=abc" },
      "status": "dibaca",
      "dikirim_at": "2026-12-15T10:00:00+07:00"
    }
  ]
}
```

### `POST /saya/pesan` dan `POST /percakapan/{id}/pesan` (201)

```json
{
  "status": "success",
  "message": "Pesan terkirim.",
  "data": {
    "id": 1,
    "isi": "Tidak bisa login",
    "is_balasan": false,
    "pengirim": "Budi Santoso",
    "lampiran": { "nama": "bukti.png", "ukuran": 10240, "is_gambar": true, "kedaluwarsa": false, "url": "https://api.contoh.test/api/files/view?path=iam%2Fhelpdesk%2F2026%2F12%2Fa1.png&signature=abc" },
    "status": "terkirim",
    "dikirim_at": "2026-12-15T10:00:00+07:00"
  }
}
```

### `GET /percakapan` (200, pagination)

```json
{
  "status": "success",
  "message": "Daftar percakapan berhasil diambil.",
  "data": [
    {
      "id": 1,
      "pengguna": { "id": 25, "nama": "Budi Santoso", "username": "B25001", "email": "budi@contoh.test" },
      "cuplikan": "Tidak bisa login",
      "belum_dibaca": 1,
      "pesan_terakhir_at": "2026-12-15T10:00:00+07:00"
    }
  ],
  "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 }
}
```

## Response Error

`401` belum login atau token kedaluwarsa:

```json
{ "status": "error", "message": "Token tidak valid atau sesi telah berakhir." }
```

`403` tanpa izin:

```json
{ "status": "error", "message": "Anda tidak memiliki akses ke Pusat Pengaduan." }
```

`404` percakapan tidak ada:

```json
{ "status": "error", "message": "Percakapan tidak ditemukan." }
```

`422` validasi:

```json
{ "status": "error", "message": "Tulis pesan atau pilih lampiran.", "errors": { "isi": ["Tulis pesan atau pilih lampiran."] } }
```

`429` terlalu sering:

```json
{ "status": "error", "message": "Terlalu banyak percobaan. Silakan coba lagi dalam beberapa saat." }
```

## Label balasan dan masa simpan

- Nama pengirim balasan diambil dari pengaturan `helpdesk_label_balasan` (awal: `Unit TI`). Petugas juga melihat username pembalas.
- Berkas dihapus setelah `HELPDESK_RETENSI_LAMPIRAN_HARI` (default 7) oleh `helpdesk:bersihkan-lampiran` (dijadwalkan tiap jam). Teks pesan tetap tersimpan.

## Notifikasi

Setiap pesan memunculkan notifikasi lonceng (tanpa email): pengaduan ke semua pengguna aktif berizin `iam.helpdesk.manage`, balasan ke pemilik percakapan. Maksimal satu notifikasi belum dibaca per percakapan; otomatis ditandai dibaca saat percakapan dibuka. `GET /saya/ringkasan` memuat `notifikasi_belum_dibaca` dan `notifikasi_terakhir_at`.

Server: `upload_max_filesize` PHP harus lebih besar dari batas lampiran (`public/.user.ini` untuk FPM) dan `client_max_body_size` Nginx minimal 13M.

## Status pesan

Setiap pesan memuat `status`: `terkirim` (tersimpan), `diterima` (aplikasi penerima terbuka; ditandai lewat `GET /saya/ringkasan`), `dibaca` (percakapan dibuka oleh pemilik, atau petugas berizin balas).

## Realtime (Laravel Reverb)

- `POST /api/v1/broadcasting/auth` (Bearer) mengotorisasi saluran privat `helpdesk.pengguna.{userId}` (hanya pemilik) dan `helpdesk.petugas` (`iam.helpdesk.read`).
- Event `percakapan.berubah` berisi `{ "percakapan_id": 1 }` saat ada pesan baru, diterima, atau dibaca; isi diambil lewat endpoint di atas. `GET /saya/ringkasan` memuat `saluran_pengguna`.
- Jalankan `php artisan reverb:start` sebagai proses tetap (Supervisor/systemd). Env: `BROADCAST_CONNECTION=reverb`, `REVERB_*`; frontend `NEXT_PUBLIC_REVERB_*`. Bila server realtime mati, klien memuat ulang tiap 30 detik.
