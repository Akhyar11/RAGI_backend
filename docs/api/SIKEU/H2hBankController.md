# H2hBankController

> **Modul**: SIKEU (Sistem Informasi Keuangan Kampus)  
> **Base URL**: `/api/v1/h2h/btns` (dan alias `/api/btns`)  
> **Autentikasi**: Checksum SHA1 sesuai spesifikasi MAJA/BTNS; tidak memerlukan header token tambahan<br>
> **Dibuat**: 10 November 2026  
> **Diperbarui**: 26 Desember 2026<br>
> **Status**: API native RAG siap untuk uji sandbox; mode bridge lama tetap menjadi default sampai cutover

## Deskripsi Singkat

API ini menyiapkan integrasi Host-to-Host (H2H) native RAG untuk MAJA/BTNS. Inquiry, payment, dan reversal diproses langsung pada tagihan, pembayaran, kas, serta jurnal RAG. Mode integrasi mahasiswa tetap `bridge` secara default agar deployment yang sedang berjalan tidak terputus.
Response transaksi menyertakan envelope API (`status`, `message`, `data`) dan mengulang field protokol MAJA di root JSON; MAJA dapat membaca field `rc` dan data transaksi langsung dari root.

---

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/h2h/btns/tes` | Health check & ping konektivitas perbankan | Publik |
| POST | `/api/v1/h2h/btns` | Router utama MAJA/BTNS (Inquiry, Payment, Reversal) | ✅ Checksum SHA1 |

> Untuk melihat riwayat request & response yang terekam pada `sikeu_h2h_request_logs`, gunakan endpoint admin di [BsnH2hController.md](BsnH2hController.md) (`GET /api/v1/sikeu/h2h/logs`).

---

## 1. GET /api/v1/h2h/btns/tes

Digunakan oleh Network Operations Center (NOC) Bank atau sistem pemantau kampus untuk menguji status ketersediaan endpoint H2H BTN Syariah secara berkala.

### Headers

| Key | Value | Required |
|---|---|---|
| `Accept` | `application/json` | ✅ |

### Query Parameters

Tidak memerlukan parameter kueri.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Berhasil Akses POLINUS-API H2H Native RAG Via BTNS",
  "data": {
    "rc": "OK",
    "msg": "Berhasil Akses POLINUS-API H2H Native RAG Via BTNS",
    "system": "RAG Unified Core SIKEU",
    "timestamp": "2026-11-10T10:00:00.000000Z"
  },
  "rc": "OK",
  "msg": "Berhasil Akses POLINUS-API H2H Native RAG Via BTNS",
  "system": "RAG Unified Core SIKEU",
  "timestamp": "2026-11-10T10:00:00.000000Z"
}
```

---

## 2. POST /api/v1/h2h/btns (Action: Inquiry)

Digunakan oleh ATM, Mobile Banking, atau Teller Bank BTN Syariah untuk mengecek tagihan mahasiswa menggunakan CUSTID (Nomor Pembayaran).

### Headers

| Key | Value | Required |
|---|---|---|
| `Content-Type` | `application/json` | ✅ |
| `Accept` | `application/json` | ✅ |

### Request Body

```json
{
  "action": "inquiry",
  "kodeBank": "BTNS",
  "kodeBiller": "31310",
  "kodeChannel": "MBANK",
  "kodeTerminal": "ATM_01",
  "nomorPembayaran": "13202110065",
  "totalNominal": "0",
  "tanggalTransaksi": "20261110100000",
  "idTransaksi": "02006104591116095401",
  "checksum": "3d53bdecab86be84b4b3636cf318dacd87778a27"
}
```
*Formula Checksum Inquiry*: `SHA1(nomorPembayaran + secret MAJA/BTNS + tanggalTransaksi)`. Timestamp menggunakan `YYYYMMDDhhmmss`. Secret dibaca dari konfigurasi H2H RAG (`webhook_token_encrypted`) atau environment `SECRET_KEY_BTNS`.
`totalNominal` pada request inquiry bersifat opsional (`nullable`, tanpa separator jika diisi); nilai tagihan yang ditampilkan tetap dihitung ulang dari tagihan RAG.
Pada seluruh action (`inquiry`, `payment`, `reversal`), `kodeChannel` menerima string tidak kosong apa pun (maks. 50 karakter) mengikuti perilaku bridge Go lama (`indonusa_h2h_v2`) agar tidak menolak channel baru dari MAJA.
Respons error mengikuti standar HTTP REST semantik (`400` untuk checksum/bank/nominal/aturan bisnis, `404` untuk identitas/tagihan tidak ditemukan, `422` untuk validasi payload, `500` untuk kesalahan server/konfigurasi secret) sekaligus menyertakan field protokol `rc` dan `msg` pada root JSON serta mencatat `outcome` ke `sikeu_h2h_request_logs`.
Pada action `reversal`, field `tanggalTransaksiAsal` diterima secara *case-insensitive* (menerima `tanggalTransaksiAsal` maupun `TanggalTransaksiAsal`).
Format `idTagihan` baru yang dihasilkan RAG adalah **14 digit** (`YYYYMMDD` + 6 digit ID, contoh: `20261226000001`) agar kompatibel dengan batas `varchar(15)` pada skema lama MAJA/BTNS; `h2h_id_tagihan` lama yang sudah terbit tetap dipertahankan.
Setiap request yang masuk ke endpoint ini — termasuk kegagalan validasi (`outcome: "validation_error"`), kegagalan checksum/auth (`outcome: "auth_error"`), penolakan kode RC (`outcome: "bank_error"`), server error (`outcome: "server_error"`), maupun sukses (`outcome: "success"`) — dicatat secara non-blocking ke tabel `sikeu_h2h_request_logs`.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Inquiry Success",
  "data": {
    "id": "1320211006520261226000001",
    "rc": "00",
    "msg": "Inquiry Success",
    "nomorPembayaran": "13202110065",
    "idPelanggan": "13202110065",
    "idTagihan": "20261226000001",
    "nama": "PUTRI SHELLA NOVITA SARI",
    "apiBank": "BTNS",
    "createdAt": "2026-12-26 08:30:00",
    "tanggalTransaksi": "20261110100000",
    "informasi": [
      { "label_key": "NIM", "label_value": "F21027" },
      { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
    ],
    "rincian": [
      { "kode_rincian": "Sumbangan Pembinaan Pendidikan", "nominal": "1500000" },
      { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
    ],
    "totalNominal": "1502750"
  },
  "id": "1320211006520261226000001",
  "rc": "00",
  "msg": "Inquiry Success",
  "nomorPembayaran": "13202110065",
  "idPelanggan": "13202110065",
  "idTagihan": "20261226000001",
  "nama": "PUTRI SHELLA NOVITA SARI",
  "apiBank": "BTNS",
  "createdAt": "2026-12-26 08:30:00",
  "tanggalTransaksi": "20261110100000",
  "informasi": [
    { "label_key": "NIM", "label_value": "F21027" },
    { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
  ],
  "rincian": [
    { "kode_rincian": "Sumbangan Pembinaan Pendidikan", "nominal": "1500000" },
    { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
  ],
  "totalNominal": "1502750"
}
```

---

## 3. POST /api/v1/h2h/btns (Action: Payment)

Digunakan oleh Core Banking saat pembayaran berhasil. Transaksi atomik mengunci tagihan, memeriksa CUSTID + ID tagihan dan nominal gross secara exact, lalu mencatat pembayaran serta jurnal SIKEU. Pokok tagihan masuk ke `jumlah_bayar`, fee disimpan terpisah pada `fee_amount`; fee tidak menambah piutang maupun saldo kas RAG.

### Request Body

```json
{
  "action": "payment",
  "kodeBank": "BTNS",
  "kodeBiller": "31310",
  "kodeChannel": "6017",
  "kodeTerminal": "ATM_01",
  "nomorPembayaran": "13202110065",
  "tanggalTransaksi": "20261110100500",
  "idTransaksi": "02006104591116095401",
  "idTagihan": "2026111001",
  "totalNominal": "1502750",
  "nomorJurnalPembukuan": "1045900000005679125642085",
  "checksum": "1254d8fa387d226be080e5930bf1bfad37d8b17a"
}
```
*Formula Checksum Payment*: `SHA1(nomorPembayaran + secret MAJA/BTNS + tanggalTransaksi + totalNominal + nomorJurnalPembukuan)`

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Payment Success",
  "data": {
    "id": "1320211006520261226000001",
    "rc": "00",
    "msg": "Payment Success",
    "nomorPembayaran": "13202110065",
    "idPelanggan": "13202110065",
    "idTagihan": "20261226000001",
    "nama": "PUTRI SHELLA NOVITA SARI",
    "apiBank": "BTNS",
    "createdAt": "2026-12-26 08:35:00",
    "tanggalTransaksi": "20261110100500",
    "informasi": [
      { "label_key": "NIM", "label_value": "F21027" },
      { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
    ],
    "rincian": [
      { "kode_rincian": "Pembayaran tagihan", "nominal": "1500000" },
      { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
    ],
    "totalNominal": "1502750"
  },
  "id": "1320211006520261226000001",
  "rc": "00",
  "msg": "Payment Success",
  "nomorPembayaran": "13202110065",
  "idPelanggan": "13202110065",
  "idTagihan": "20261226000001",
  "nama": "PUTRI SHELLA NOVITA SARI",
  "apiBank": "BTNS",
  "createdAt": "2026-12-26 08:35:00",
  "tanggalTransaksi": "20261110100500",
  "informasi": [
    { "label_key": "NIM", "label_value": "F21027" },
    { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
  ],
  "rincian": [
    { "kode_rincian": "Pembayaran tagihan", "nominal": "1500000" },
    { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
  ],
  "totalNominal": "1502750"
}
```

---

## 4. POST /api/v1/h2h/btns (Action: Reversal)

Digunakan jika core banking perlu membatalkan transaksi yang telah dieksekusi (timeout settlement atau kesalahan terminal). Mendukung pembayaran tunggal maupun pembayaran gabungan (*batch* `PaymentCheckout`).

### Request Body

```json
{
  "action": "reversal",
  "kodeBank": "BTNS",
  "kodeBiller": "31310",
  "kodeChannel": "6017",
  "kodeTerminal": "ATM_01",
  "nomorPembayaran": "13202110065",
  "tanggalTransaksi": "20261110101000",
  "tanggalTransaksiAsal": "20261110100500",
  "idTransaksi": "REV-02006104591116",
  "idTagihan": "2026111001",
  "totalNominal": "1502750",
  "nomorJurnalPembukuan": "1045900000005679125642085",
  "checksum": "a66bc50a302f7d4fe380f820015ec6e0e6fa85a5"
}
```

*Formula Checksum Reversal*: `SHA1(nomorPembayaran + secret MAJA/BTNS + tanggalTransaksi + totalNominal + nomorJurnalPembukuan)`.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Reversal Success",
  "data": {
    "id": "1320211006520261226000001",
    "rc": "00",
    "msg": "Reversal Success",
    "nomorPembayaran": "13202110065",
    "idPelanggan": "13202110065",
    "idTagihan": "20261226000001",
    "nama": "PUTRI SHELLA NOVITA SARI",
    "apiBank": "BTNS",
    "createdAt": "2026-12-26 08:40:00",
    "tanggalTransaksi": "20261110101000",
    "informasi": [
      { "label_key": "NIM", "label_value": "F21027" },
      { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
    ],
    "rincian": [
      { "kode_rincian": "Pembayaran tagihan", "nominal": "1500000" },
      { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
    ],
    "totalNominal": "1502750"
  },
  "id": "1320211006520261226000001",
  "rc": "00",
  "msg": "Reversal Success",
  "nomorPembayaran": "13202110065",
  "idPelanggan": "13202110065",
  "idTagihan": "20261226000001",
  "nama": "PUTRI SHELLA NOVITA SARI",
  "apiBank": "BTNS",
  "createdAt": "2026-12-26 08:40:00",
  "tanggalTransaksi": "20261110101000",
  "informasi": [
    { "label_key": "NIM", "label_value": "F21027" },
    { "label_key": "Program Studi", "label_value": "D4-Manajemen Informasi Kesehatan" }
  ],
  "rincian": [
    { "kode_rincian": "Pembayaran tagihan", "nominal": "1500000" },
    { "kode_rincian": "Biaya Administrasi H2H", "nominal": "2750" }
  ],
  "totalNominal": "1502750"
}
```

---

## 5. Respon Error & HTTP Status Codes

### Response Error (400 Bad Request / Checksum Invalid)

```json
{
  "status": "error",
  "message": "Checksum invalid",
  "rc": "30",
  "msg": "Checksum invalid"
}
```

### Response Error (400 Bad Request / Collecting Agent Bank Tidak Dikenal)

```json
{
  "status": "error",
  "message": "Collecting Agent (Bank) tidak dikenal",
  "rc": "31",
  "msg": "Collecting Agent (Bank) tidak dikenal"
}
```

### Response Error (404 Not Found / Tagihan Belum Ada Invoice)

```json
{
  "status": "error",
  "message": "Nomor Pembayaran yg dimasukan belum ada invoice",
  "rc": "01",
  "msg": "Nomor Pembayaran yg dimasukan belum ada invoice"
}
```

### Response Error (422 Unprocessable Entity / Format Request Tidak Valid)

```json
{
  "status": "error",
  "message": "Salah format message",
  "errors": {
    "tanggalTransaksi": ["Format request tidak valid."]
  },
  "rc": "30",
  "msg": "Salah format message"
}
```

### Response Error (500 Internal Server Error / Database Problem)

```json
{
  "status": "error",
  "message": "Database problem - gagal memproses transaksi pembayaran",
  "rc": "91",
  "msg": "Database problem - gagal memproses transaksi pembayaran"
}
```

---

## 6. Tabel Kode Respon Bank (`rc`)

| `rc` | HTTP Code | Keterangan |
|---|---|---|
| `00` | 200 OK | Transaksi berhasil (Inquiry, Payment, atau Reversal) |
| `01` | 404 Not Found | Nomor Pembayaran / CUSTID belum memiliki tagihan aktif |
| `05` | 400 Bad Request | Kesalahan tidak diketahui atau action tidak dikenal |
| `12` | 400 Bad Request | Referensi atau tanggal transaksi asal tidak sesuai |
| `13` | 400 Bad Request | Nominal pembayaran tidak sesuai dengan total tagihan |
| `14` | 404 Not Found | Nomor pembayaran tidak ditemukan atau ID tagihan tidak cocok dengan CUSTID |
| `30` | 400 Bad Request / 422 Unprocessable Entity | Format pesan tidak valid atau Checksum invalid |
| `31` | 400 Bad Request | Kode Bank tidak dikenal (bukan BTNS) |
| `88` | 400 Bad Request | Tagihan sudah terbayar (mengikuti kontrak MAJA) |
| `91` | 500 Internal Error | Database / Internal server error |
| `94` | 400 Bad Request | Transaksi sudah pernah di-reversal sebelumnya |
| `63` | 404 Not Found | Biller belum menerima pembayaran asal yang diminta untuk di-reversal |

## Format `CUSTID` / `nomorPembayaran` (`h2h_kode_bayar`)

- Setiap mahasiswa (`siakad_mahasiswa`) dan calon mahasiswa SPMB (`spmb_pendaftaran_calon_mhs`) memiliki kolom opsional unik `h2h_kode_bayar` (kode numerik dasar **9 digit**: `YYYYXXXXX`, tanpa prefix kanal) yang terpisah dari `nim` (mis. `B23064`) maupun `no_pendaftaran` (`REG-...`).
- Format `CUSTID` yang diterbitkan oleh `BsnH2hService::custIdUntukTagihan()` via `H2hKodeBayarService`:
  - **Mahasiswa aktif**: `13{h2h_kode_bayar}` (contoh: `13202310376`).
  - **Calon mahasiswa SPMB**: `01{h2h_kode_bayar}` (contoh: `01202600001`).
  - Jika tagihan sudah memiliki `h2h_custid` numerik valid, nilai tersebut dipertahankan; jika masih non-numerik (mis. `B23064` atau `REG-...`), resolver memakai kode lama numerik (`spmb_pendaftaran_calon_mhs`, `sikeu_mig_mahasiswa_mapping.nim_lama`) atau men-generate `YYYYXXXXX` baru secara unik lintas kedua tabel.
- Saat `inquiry`, `H2hBankService` (`H2hKodeBayarService::extractLookupCandidates()`) menerima dan mencocokkan variasi input berikut:
  - `13{kode}` / `01{kode}` (format standar Maja X, contoh: `13202310376`)
  - `{BIN}{prefix}{kode}` (full VA BTN Syariah, contoh: `73131013202310376`)
  - `{kode}` numerik polos (contoh: `202310376`)
  - fallback `nim` / `no_pendaftaran` / `sikeu_mig_mahasiswa_mapping.nim_lama` (dan tetap mengembalikan `rc: "14"` bila identitas tidak ditemukan, `rc: "01"` bila tidak ada tagihan aktif, `rc: "88"` bila sudah lunas).
- Contoh lookup:
  - Request `POST /api/v1/h2h/btns` dengan `"nomorPembayaran": "13202310376"` atau `"73131013202310376"` berhasil menemukan mahasiswa `B23064` yang memiliki `h2h_kode_bayar = "202310376"` dan mengembalikan `rc: "00"` beserta `informasi` NIM `B23064`.
- Perintah backfill dan penautan ulang tagihan/pembayaran migrasi yang masih yatim (idempoten, aman dijalankan ulang):
  ```bash
  php artisan sikeu:backfill-h2h-kode-bayar --csv=/path/ke/mapping.csv --generate-missing --link-tagihan --dry-run
  php artisan sikeu:backfill-h2h-kode-bayar --csv=/path/ke/mapping.csv --generate-missing --link-tagihan
  ```
  `LegacyTagihanLinkerService` mencocokkan `h2h_custid` maupun teks di `sikeu_pembayaran.catatan` (mis. `"NIM: 202310537 | BNI 20-12-2026 JAM 20.25"`) dengan pengaman batas angka regex `(?<!\d){kode}(?!\d)`.

## Mode integrasi dan cutover

- `SIKEU_H2H_MODE=bridge` (default) mempertahankan penerbitan billing dan sinkronisasi Go/legacy saat ini.
- `SIKEU_H2H_MODE=native` membuat penerbitan billing mahasiswa lokal di RAG dan menonaktifkan polling database Go. Inquiry bank tetap menggunakan route di atas.
- Sebelum mengarahkan MAJA ke RAG, aktifkan secret yang sama dengan checksum MAJA, aktifkan gateway BSN H2H, pastikan fee dan Unit Kas/COA telah dikonfigurasi, lalu uji Inquiry, Payment, retry, dan Reversal pada sandbox.
- Jangan menonaktifkan bridge atau mengubah endpoint produksi MAJA sebelum uji sandbox dan cutover disetujui. Peralihan ke mode native membutuhkan pengaturan `SIKEU_H2H_MODE=native` di RAG selain perubahan URL MAJA.
