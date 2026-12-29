# PembayaranKasirController

> **Modul**: SIKEU — Keuangan  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 10 September 2026  
> **Diperbarui**: 28 Desember 2026

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/v1/sikeu/pembayaran/kasir` | Proses pembayaran kasir/loket offline (mendukung `bukti_transfer` & `unit_kas_id`) | ✅ `superadmin` / non-mahasiswa `sikeu.pembayaran.create` |
| POST | `/api/v1/sikeu/pembayaran/direct-cashier` | Buat tagihan + pembayaran langsung di loket kasir (mendukung `unit_kas_id`) | ✅ `superadmin` / non-mahasiswa `sikeu.pembayaran.create` |
| DELETE | `/api/v1/sikeu/pembayaran/loket/{id}` | Hapus/batalkan transaksi loket (wajib periode buku besar terbuka, atau konfirmasi auditor jika tutup buku) | ✅ non-mahasiswa `sikeu.pembayaran.create` / `sikeu.pembayaran.auditor_override` / `superadmin` |
| POST | `/api/v1/sikeu/pembayaran/loket/batch-delete` | Hapus/batalkan banyak transaksi pembayaran loket secara atomik (maks. 50 ID) | ✅ non-mahasiswa `sikeu.pembayaran.create` / `sikeu.pembayaran.auditor_override` / `superadmin` |
| POST | `/api/v1/sikeu/pembayaran/loket/{id}/ajukan-hapus-auditor` | Ajukan penghapusan transaksi loket pada periode tutup buku untuk dikonfirmasi Auditor Keuangan | ✅ non-mahasiswa `sikeu.pembayaran.create` / `superadmin` |
| POST | `/api/v1/sikeu/pembayaran/loket/{id}/keputusan-auditor` | Keputusan Auditor Keuangan (`approve`/`reject`) atas penghapusan periode tutup buku | ✅ `sikeu.pembayaran.auditor_override` / `superadmin` |
| POST | `/api/v1/sikeu/pembayaran/loket/{id}/bukti-transfer` | Unggah atau ganti bukti setoran/transfer bank pada transaksi loket | ✅ non-mahasiswa `sikeu.pembayaran.create` / `superadmin` |
| POST | `/api/v1/sikeu/pembayaran/{id}/koreksi` | Koreksi/batalkan transaksi pembayaran | ✅ non-mahasiswa `sikeu.pembayaran.create` / `sikeu.pembayaran.auditor_override` / `superadmin` |
| POST | `/api/v1/sikeu/tagihan/generate-mass` | Generate tagihan semester secara masal | ✅ operator_sikeu, kabag_keuangan |

---

## POST /api/v1/sikeu/pembayaran/kasir

> Memproses pembayaran di loket kasir kampus. Otomatis validasi tutup buku dan generate jurnal akuntansi.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "tagihan_id": 1,
    "jumlah_bayar": 3500000,
    "channel_bayar": "LOKET_TUNAI",
    "catatan": "Pembayaran tunai UKT semester ganjil"
}
```

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `tagihan_id` | integer | ✅ | ID tagihan mahasiswa yang akan dibayar |
| `jumlah_bayar` | numeric | ✅ | Nominal pembayaran (min: 1) |
| `channel_bayar` | enum | ✅ | `LOKET_TUNAI` atau `LOKET_TRANSFER` |
| `unit_kas_id` | integer | ❌ | Unit kas penerima (bila kosong, otomatis di-resolve via `JurnalSikeuService::resolveUnitKasUntukChannel()`: `tunai` untuk `LOKET_TUNAI`, `bank_manual` untuk `LOKET_TRANSFER`) |
| `catatan` | string | ❌ | Catatan tambahan (maks 500 karakter) |
| `bukti_transfer` | file | ❌ | Bukti setoran/transfer bank (`pdf,jpg,jpeg,png`, maks 5 MB, gunakan `multipart/form-data`) |

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Pembayaran kasir berhasil diproses.",
    "data": {
        "pembayaran": {
            "id": 5,
            "tagihan_id": 1,
            "jumlah_bayar": 3500000,
            "waktu_bayar": "2026-09-10T14:30:00.000000Z",
            "channel_bayar": "LOKET_TUNAI",
            "status": "success",
            "kode_transaksi": "TRX-LOKET-20260910-AB12C",
            "bukti_bayar_path": "sikeu/bukti_loket/2026/12/uuid.jpg",
            "bukti_uploaded_by": 3,
            "bukti_uploaded_at": "2026-12-26T07:25:00.000000Z",
            "diverifikasi_oleh": 3
        },
        "kuitansi": {
            "kode_transaksi": "TRX-LOKET-20260910-AB12C",
            "tanggal": "2026-09-10 14:30:00",
            "mahasiswa_id": 7,
            "nomor_tagihan": "INV-SIAKAD-20260801-00007",
            "jumlah_bayar": 3500000,
            "channel": "LOKET_TUNAI",
            "bukti_bayar_url": "https://api.example.ac.id/api/files/view?expires=1798293068&path=sikeu%2Fbukti_loket%2F2026%2F12%2Fuuid.jpg&signature=...",
            "sisa_setelah_bayar": 0,
            "status_tagihan": "lunas",
            "kasir": "kasir_sikeu"
        }
    }
}
```

### Response Error

**422 — Jumlah bayar melebihi sisa**
```json
{
    "status": "error",
    "message": "Jumlah bayar (Rp 5.000.000) melebihi sisa tagihan (Rp 3.500.000)."
}
```

**403 — Periode tutup buku**
```json
{
    "status": "error",
    "message": "Periode akuntansi \"Periode Agustus 2026\" sudah ditutup untuk tanggal ini. Tidak dapat memproses transaksi."
}
```

### Catatan Tambahan

> - Basis akrual: penerbitan tagihan mencatat `Dr 103.01 Piutang / Cr 401.01 (UKT) atau 401.02 (SPMB)`; pembayaran mencatat `Dr Kas/Bank / Cr 103.01 Piutang`; koreksi membaliknya (`Dr Piutang / Cr Kas`).
> - Setiap pembayaran kasir otomatis menghasilkan **Jurnal Umum**; bila COA wajib belum terkonfigurasi, transaksi **gagal eksplisit** (tidak lagi diam-diam tanpa jurnal).
> - Sistem memeriksa `sikeu_periode_akuntansi` untuk memastikan transaksi tidak jatuh pada periode yang sudah ditutup.
> - Status tagihan otomatis berubah ke `lunas` jika total bayar ≥ total bersih, atau `sebagian` jika belum cukup.
> - **Alokasi FIFO per komponen**: setiap pembayaran didistribusikan ke rincian (`sikeu_detail_tagihan.terbayar`) mulai dari komponen tertua; koreksi/pengalihan keluar mengembalikannya secara LIFO. Kekurangan per komponen = `nominal_bersih − terbayar`, terlihat di `details[].sisa` (unpaid-bills), `rincian_komponen[].sisa` (list tagihan), dan `kuitansi.rincian_komponen`.
> - Berlaku untuk calon mahasiswa (daftar ulang/SPMB) maupun mahasiswa aktif (UKT): kasir dapat memproses keduanya, bahkan campuran dalam satu batch, karena alokasi berbasis `tagihan_id`.

---

## POST /api/v1/sikeu/pembayaran/direct-cashier

> Membuat tagihan baru dan langsung memproses pelunasan/pembayaran sebagian di loket kasir kampus (`LOKET_TUNAI` atau `LOKET_TRANSFER`). Memeriksa periode tutup buku global maupun tutup kas unit.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "mahasiswa_id": 12,
    "calon_mahasiswa_id": null,
    "tipe_referensi": "mahasiswa",
    "items": [
        {
            "master_biaya_id": 3,
            "nominal": 500000,
            "keterangan": "Biaya Administrasi Loket"
        }
    ],
    "jumlah_bayar": 500000,
    "potongan": 0,
    "alasan_potongan": null,
    "channel_bayar": "LOKET_TRANSFER",
    "unit_kas_id": 2,
    "catatan": "Pembayaran langsung via transfer loket"
}
```

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `mahasiswa_id` | integer | ⚠️ | Wajib bila `calon_mahasiswa_id` tidak diisi |
| `calon_mahasiswa_id` | integer | ⚠️ | Wajib bila `mahasiswa_id` tidak diisi |
| `items` | array | ✅ | Daftar komponen tagihan (min: 1 item dengan `nominal >= 0`) |
| `jumlah_bayar` | numeric | ✅ | Nominal pembayaran (min: 1) |
| `potongan` | numeric | ❌ | Nominal diskon tambahan (min: 0) |
| `alasan_potongan` | string | ❌ | Keterangan potongan |
| `channel_bayar` | enum | ✅ | `LOKET_TUNAI` atau `LOKET_TRANSFER` |
| `unit_kas_id` | integer | ❌ | ID unit kas penerima (`exists:sikeu_unit_kas,id`); bila kosong otomatis di-resolve via `JurnalSikeuService::resolveUnitKasUntukChannel()` (`tunai` untuk `LOKET_TUNAI`, `bank_manual` untuk `LOKET_TRANSFER`) |
| `catatan` | string | ❌ | Catatan transaksi |

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Pembayaran kasir loket berhasil diproses.",
    "data": {
        "tagihan_id": 121,
        "nomor_tagihan": "INV-LOKET-20261228-AB12",
        "pembayaran_id": 89,
        "kode_transaksi": "TRX-LOKET-20261228-XY123",
        "status": "lunas",
        "total_tagihan": 500000,
        "total_potongan": 0,
        "total_bayar": 500000,
        "sisa": 0,
        "kuitansi": {
            "nomor_kuitansi": "TRX-LOKET-20261228-XY123",
            "nama_mahasiswa": "Budi Santoso",
            "nim": "2026001001",
            "program_studi": "Teknik Informatika",
            "jumlah_dibayar": 500000,
            "sisa_setelah_bayar": 0,
            "channel_bayar": "LOKET_TRANSFER",
            "waktu_transaksi": "28 Dec 2026 17:00:00",
            "petugas_kasir": "kasir_sikeu"
        }
    }
}
```

### Response Error

**403 Forbidden — Periode Akuntansi Tutup Buku**
```json
{
    "status": "error",
    "message": "Periode akuntansi \"Desember 2026\" sudah ditutup. Tidak dapat memproses transaksi."
}
```

**403 Forbidden — Unit Kas Tutup Buku (perilaku eksisting `directCashierPayment`)**
```json
{
    "status": "error",
    "message": "Unit kas ini sudah tutup buku pada tanggal tersebut. Transaksi tidak diizinkan."
}
```

**422 Unprocessable Entity — Validasi Gagal**
```json
{
    "status": "error",
    "message": "Validasi pembayaran langsung kasir gagal",
    "errors": {
        "unit_kas_id": ["The selected unit kas id is invalid."]
    }
}
```

**500 Internal Server Error — Gagal Memproses Transaksi**
```json
{
    "status": "error",
    "message": "Gagal memproses pembayaran langsung kasir: <detail pesan error>"
}
```

---

## DELETE /api/v1/sikeu/pembayaran/loket/{id}

> Menghapus/membatalkan (reverse) transaksi pembayaran loket (`LOKET_TUNAI` / `LOKET_TRANSFER`, sesuai konstanta `Pembayaran::LOKET_CHANNELS`). Hanya dapat dilakukan langsung selama periode buku besar masih terbuka (`sikeu_periode_akuntansi.status != 'ditutup'`). Jika periode sudah tutup buku, admin harus mengajukan konfirmasi Auditor Keuangan (`ajukan-hapus-auditor`) dan eksekusi hanya boleh dilakukan oleh `superadmin` atau pemegang izin eksplisit `sikeu.pembayaran.auditor_override` (tidak otomatis meloloskan role `admin_%` / `%_admin` / `operator_sdm`).
>
> **Otorisasi Loket**: `canManageLoket()` hanya mengizinkan `superadmin` atau user yang memiliki `sikeu.pembayaran.create` pada role non-self-service (bukan `mahasiswa` / `calon_mhs`). Role `mahasiswa` tetap dapat melakukan self-service checkout, namun ditolak `403` pada seluruh aksi pengelolaan/void/upload bukti loket.
>
> **Penanganan Channel Legacy `OFFLINE` & Transaksi `unit_kas_id = null`**:
> - Channel legacy `OFFLINE` (hasil migrasi historis `SikeuMigratorService`) **sengaja tidak dimasukkan** ke `Pembayaran::LOKET_CHANNELS` agar transaksi migrasi tidak terhapus melalui alur void loket (jurnal koreksi `OFFLINE` juga perlu rekonsiliasi terpisah). Untuk kasus legacy/khusus tersebut gunakan alur rekonsiliasi atau `POST /api/v1/sikeu/pembayaran/{id}/koreksi`.
> - Transaksi `LOKET_TUNAI` / `LOKET_TRANSFER` baru dari `processPayment`, `directCashierPayment`, dan `PembayaranMahasiswaTarifController::storeTagihan` (`KASIR-*`) mengisi `unit_kas_id` secara konsisten melalui `JurnalSikeuService::resolveUnitKasUntukChannel()`. Apabila transaksi lama terlanjur memiliki `unit_kas_id = null`, `voidPayment()` tetap berjalan aman (tidak memotong saldo unit kas yang tidak pernah ditambahkan, serta membentuk jurnal pembalik terhadap COA default `101.01` / `102.01`).

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "alasan": "Salah input nominal pembayaran loket",
    "auditor_catatan": "Opsional; diisi jika Auditor Keuangan mengeksekusi langsung pada periode tutup buku"
}
```

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Transaksi pembayaran loket TRX-LOKET-20261226-ABC12-1 berhasil dihapus/dibatalkan dan saldo telah dikembalikan.",
    "data": null
}
```

### Response Error

**400 Bad Request — Periode Tutup Buku**
```json
{
    "status": "error",
    "message": "Periode buku besar \"Desember 2026\" sudah tutup buku. Penghapusan transaksi memerlukan konfirmasi Auditor Keuangan."
}
```

**400 Bad Request — Bukan Transaksi Loket / Sudah Dibatalkan**
```json
{
    "status": "error",
    "message": "Hanya transaksi pembayaran di loket (tunai / transfer loket) yang dapat dihapus melalui fitur ini."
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
    "message": "Anda tidak memiliki izin untuk menghapus transaksi pembayaran loket."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Pembayaran tidak ditemukan."
}
```

**422 Unprocessable Entity — Validasi Gagal**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "alasan": ["Alasan penghapusan/pembatalan transaksi wajib diisi."]
    }
}
```

---

## POST /api/v1/sikeu/pembayaran/loket/{id}/ajukan-hapus-auditor

> Admin kasir (`sikeu.pembayaran.create`) mengajukan penghapusan transaksi loket yang sudah berada dalam periode tutup buku agar ditinjau oleh Auditor Keuangan (`auditor_status = pending_auditor`).

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "alasan": "Salah input mahasiswa saat setoran akhir bulan"
}
```

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Permintaan hapus transaksi telah dikirim untuk konfirmasi Auditor Keuangan.",
    "data": {
        "id": 10,
        "kode_transaksi": "TRX-LOKET-20261226-ABC12-1",
        "status": "success",
        "alasan_batal": "Salah input mahasiswa saat setoran akhir bulan",
        "dibatalkan_oleh": 3,
        "auditor_status": "pending_auditor"
    }
}
```

### Response Error

**400 Bad Request — Bukan Periode Tutup Buku / Sudah Diajukan / Sudah Dibatalkan**
```json
{
    "status": "error",
    "message": "Pengajuan konfirmasi auditor hanya berlaku untuk transaksi pada periode buku besar yang sudah tutup buku."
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
    "message": "Anda tidak memiliki izin untuk mengajukan pembatalan transaksi loket."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Pembayaran tidak ditemukan."
}
```

**422 Unprocessable Entity — Validasi Gagal**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "alasan": ["Alasan penghapusan minimal 5 karakter."]
    }
}
```

---

## POST /api/v1/sikeu/pembayaran/loket/{id}/keputusan-auditor

> Auditor Keuangan (`sikeu.pembayaran.auditor_override`) menyetujui (`approve`, otomatis mengeksekusi reversal + jurnal pembalik) atau menolak (`reject`) permintaan penghapusan periode tutup buku yang berstatus `pending_auditor`.

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "decision": "approve",
    "auditor_catatan": "Disetujui setelah mencocokkan mutasi rekening koran bank."
}
```

### Response Sukses — Approve (200 OK)

```json
{
    "status": "success",
    "message": "Konfirmasi Auditor Keuangan disetujui. Transaksi TRX-LOKET-20261226-ABC12-1 berhasil dihapus/dibatalkan.",
    "data": {
        "id": 10,
        "status": "reversed",
        "auditor_status": "approved",
        "auditor_confirmed_by": 9,
        "auditor_confirmed_at": "2026-12-26T07:35:00.000000Z",
        "auditor_catatan": "Disetujui setelah mencocokkan mutasi rekening koran bank."
    }
}
```

### Response Sukses — Reject (200 OK)

```json
{
    "status": "success",
    "message": "Permintaan hapus transaksi ditolak oleh Auditor Keuangan.",
    "data": {
        "id": 10,
        "status": "success",
        "auditor_status": "rejected",
        "auditor_confirmed_by": 9,
        "auditor_confirmed_at": "2026-12-26T07:35:00.000000Z",
        "auditor_catatan": "Dana tercatat sah di mutasi rekening koran."
    }
}
```

### Response Error

**400 Bad Request — Tidak Ada Permintaan Pending / Sudah Dibatalkan**
```json
{
    "status": "error",
    "message": "Tidak ada permintaan penghapusan yang menunggu keputusan Auditor Keuangan."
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
    "message": "Hanya Auditor Keuangan (dengan izin konfirmasi tutup buku) yang dapat memutuskan permintaan ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Pembayaran tidak ditemukan."
}
```

**422 Unprocessable Entity — Validasi Gagal**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "decision": ["Keputusan auditor harus berupa approve atau reject."],
        "auditor_catatan": ["Catatan konfirmasi Auditor Keuangan wajib diisi."]
    }
}
```

---

## POST /api/v1/sikeu/pembayaran/loket/{id}/bukti-transfer

> Mengunggah atau mengganti berkas bukti setoran/transfer bank (`pdf,jpg,jpeg,png`, maks. 5 MB) untuk dokumentasi pembayaran di loket. Berkas disimpan secara privat melalui `FileStorageService` (`private: true`) pada direktori `sikeu/bukti_loket/YYYY/MM/<uuid>.<ext>` (tanpa duplikasi folder `Y/m/Y/m`) dan diakses menggunakan *signed URL*. Berkas lama dihapus otomatis hanya setelah update database berhasil dan tidak lagi direferensikan baris `Pembayaran` lain.

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `multipart/form-data` | ✅ |

### Request Body (`multipart/form-data`)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `bukti_transfer` | file | ✅ | Berkas bukti transfer/setoran bank (`pdf,jpg,jpeg,png`, maks. 5 MB) |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Bukti transfer bank berhasil diunggah.",
    "data": {
        "id": 10,
        "bukti_bayar_path": "sikeu/bukti_loket/2026/12/uuid.jpg",
        "bukti_bayar_url": "https://api.example.ac.id/api/files/view?expires=1798293068&path=sikeu%2Fbukti_loket%2F2026%2F12%2Fuuid.jpg&signature=...",
        "bukti_uploaded_at": "2026-12-26 14:25:00"
    }
}
```

### Response Error

**400 Bad Request — Bukan Transaksi Loket / Sudah Dibatalkan**
```json
{
    "status": "error",
    "message": "Unggah bukti setoran bank hanya berlaku untuk transaksi pembayaran di loket."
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
    "message": "Anda tidak memiliki izin untuk mengunggah bukti transfer loket."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Pembayaran tidak ditemukan."
}
```

**422 Unprocessable Entity — Validasi Berkas Gagal**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "bukti_transfer": ["Format bukti transfer harus berupa PDF, JPG, JPEG, atau PNG."]
    }
}
```

---

## POST /api/v1/sikeu/pembayaran/{id}/koreksi

> Membatalkan/mengoreksi transaksi pembayaran yang sudah tercatat. Menggunakan jurnal pembalik (reversal), bukan hard-delete. Memerlukan `sikeu.pembayaran.create` pada periode terbuka, atau `sikeu.pembayaran.auditor_override` disertai `auditor_catatan` pada periode tutup buku.

### Request Body

```json
{
    "alasan_koreksi": "Salah input jumlah bayar, seharusnya Rp 2.500.000 bukan Rp 3.500.000",
    "auditor_catatan": "Opsional; diisi oleh Auditor Keuangan pada periode tutup buku"
}
```

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `alasan_koreksi` | string | ✅ | Alasan koreksi (min: 10 karakter) |
| `auditor_catatan` | string | ❌ | Catatan konfirmasi Auditor Keuangan (min: 5 karakter jika diisi) |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Koreksi pembayaran berhasil. Transaksi TRX-LOKET-20260910-AB12C telah dibatalkan.",
    "data": {
        "pembayaran": {
            "id": 5,
            "status": "reversed"
        },
        "tagihan_status_baru": "belum_bayar",
        "total_bayar_baru": 0
    }
}
```

### Response Error

**400 Bad Request — Periode Tutup Buku Tanpa Otorisasi Auditor**
```json
{
    "status": "error",
    "message": "Periode akuntansi \"Desember 2026\" sudah ditutup. Koreksi memerlukan konfirmasi Auditor Keuangan."
}
```

**400 Bad Request — Sudah Pernah Dikoreksi**
```json
{
    "status": "error",
    "message": "Transaksi ini sudah pernah dihapus/dibatalkan sebelumnya."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk mengoreksi pembayaran."
}
```

**422 Unprocessable Entity — Validasi Gagal**
```json
{
    "status": "error",
    "message": "Validasi koreksi gagal",
    "errors": {
        "alasan_koreksi": ["The alasan koreksi field must be at least 10 characters."]
    }
}
```

---

## POST /api/v1/sikeu/tagihan/generate-mass

> Generate tagihan semester secara masal untuk seluruh mahasiswa yang cocok dengan filter angkatan/jalur/semester.

### Request Body

```json
{
    "tahun_angkatan": 2025,
    "jalur_kelas": "Reguler",
    "kelas": "25A",
    "semester": 3,
    "program_studi_id": null,
    "jatuh_tempo": "2026-09-30",
    "semester_label": "Semester Ganjil 2026/2027"
}
```

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `tahun_angkatan` | integer | ✅ | Tahun angkatan (2020-2040) |
| `jalur_kelas` | string | ✅ | Jalur kelas (Reguler/Karyawan/Internasional) |
| `kelas` | string | ❌ | Filter kelas mahasiswa, format 2 digit angkatan + huruf (cth `25A`, regex `^[0-9]{2}[A-Z]{1,3}$`, maks 10 karakter, dinormalisasi uppercase). Bila diisi, target dibatasi ke mahasiswa dengan `siakad_mahasiswa.kelas` tersebut (via relasi maupun fallback SIAKAD) |
| `semester` | integer | ❌ | Semester target (1-14) |
| `program_studi_id` | integer | ❌ | ID program studi (null = semua prodi) |
| `jatuh_tempo` | date | ✅ | Tanggal jatuh tempo (harus setelah hari ini) |
| `semester_label` | string | ❌ | Label semester untuk deskripsi tagihan |

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Berhasil menerbitkan 45 tagihan masal untuk Semester Ganjil 2026/2027.",
    "data": {
        "total_mahasiswa_eligible": 50,
        "total_tagihan_generated": 45,
        "total_skipped": 5,
        "total_nominal_per_mahasiswa": 4250000,
        "semester_label": "Semester Ganjil 2026/2027",
        "jatuh_tempo": "2026-09-30"
    }
}
```

### Response Error

**404 — Tidak ada setting tarif**
```json
{
    "status": "error",
    "message": "Tidak ditemukan setting tarif yang cocok untuk kombinasi Angkatan 2025 / Reguler. Silakan atur setting tarif terlebih dahulu di menu Master."
}
```

**404 — Tidak ada mahasiswa (disebutkan kelas bila filter diisi)**
```json
{
    "status": "error",
    "message": "Tidak ditemukan mahasiswa aktif untuk Angkatan 2025 dan Jalur Reguler dan Kelas 25A. Pastikan data mahasiswa / penetapan tipe tagihan sudah tersedia."
}
```

**422 — Format kelas salah**
```json
{
    "status": "error",
    "message": "Validasi generate tagihan masal gagal: The selected kelas format is invalid.",
    "errors": {
        "kelas": ["The selected kelas format is invalid."]
    }
}
```

### Catatan Tambahan

> - Endpoint ini menggunakan data dari tabel `sikeu_setting_tarif` dan `sikeu_mahasiswa_tipe_tagihan`.
> - Mahasiswa yang sudah memiliki tagihan dengan nomor yang sama (duplikat) akan dilewati.
> - Semua operasi dibungkus dalam `DB::beginTransaction()` untuk konsistensi data.

## Tahun angkatan calon mahasiswa (2026-12-16)

Untuk calon mahasiswa (`getStudentUnpaidBills`), `angkatan` diambil dari `angkatan` pada pendaftaran SPMB (tahun akhir tahun akademik saat mendaftar). Jika kosong, dipakai tahun akhir tahun akademik aktif. Tahun `created_at` tidak lagi dipakai.

---

## Pembaruan `GET /api/v1/sikeu/pembayaran/tagihan-mahasiswa/{id}` (`getStudentUnpaidBills`)

- Objek `mahasiswa` pada response kini menyertakan `program_khusus_id` (`integer|null`), `program_khusus` (`{ id, kode, nama } | null`), dan `is_nominal_hidden` (`boolean`).
- Nominal tagihan tetap ditampilkan penuh untuk keperluan pembayaran kasir di backoffice.

---

## POST `/api/v1/sikeu/pembayaran/loket/batch-delete`

> Membatalkan/menghapus banyak transaksi pembayaran loket (`LOKET_TUNAI` / `LOKET_TRANSFER`) secara atomik (maks. 50 ID). Memerlukan `sikeu.pembayaran.create` (non self-service) atau `sikeu.pembayaran.auditor_override`.

### Request Body

```json
{
    "ids": [101, 102],
    "alasan": "Koreksi input ganda kasir loket",
    "auditor_catatan": "Disetujui berdasarkan rekonsiliasi bank."
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "2 transaksi pembayaran loket berhasil dihapus/dibatalkan dan saldo telah dikembalikan.",
    "data": null
}
```

### Response Error

**400 Bad Request**
```json
{
    "status": "error",
    "message": "Terdapat 1 transaksi non-loket (online/VA) yang tidak dapat dihapus melalui fitur ini."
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
    "message": "Anda tidak memiliki izin untuk menghapus transaksi pembayaran loket."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Alasan penghapusan/pembatalan transaksi wajib diisi.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus transaksi pembayaran loket terpilih."
}
```

### Catatan

- Ditolak `400` bila terdapat transaksi non-loket, non-`success`, atau berada pada periode tutup buku tanpa override Auditor Keuangan (dan wajib `auditor_catatan` min. 5 karakter).
- Seluruh void dijalankan via `PembayaranLoketService::voidPayment()` dalam satu `DB::transaction` beserta audit lengkap.
