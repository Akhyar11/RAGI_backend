# PembayaranMahasiswaTarifController

> **Modul**: SIKEU — Pembayaran Mahasiswa  
> **Base URL**: `/api/v1/sikeu/pembayaran-mahasiswa`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-09-21  
> **Diperbarui**: 2026-12-28

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/tarif` | Daftar tarif per angkatan & prodi | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/tarif` | Buat tarif baru | ✅ |
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}` | Detail tarif | ✅ |
| PUT | `/api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}` | Ubah tarif | ✅ |
| DELETE | `/api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}` | Hapus tarif (diproteksi bila dipakai angkatan sama) | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/tarif/batch-delete` | Hapus banyak tarif sekaligus (maks. 100 ID, atomik; ditolak 400 bila dipakai tagihan) | ✅ |
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/tarif-mahasiswa` | Tarif berlaku untuk mahasiswa tertentu | ✅ |
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/tagihan` | Daftar tagihan (termasuk `semester`) | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/tagihan` | Terbitkan tagihan (tolak duplikat semester) | ✅ |
| DELETE | `/api/v1/sikeu/pembayaran-mahasiswa/tagihan/{id}` | Hapus tagihan belum bayar | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/tagihan/batch-delete` | Hapus banyak tagihan | ✅ |
| GET | `/api/v1/sikeu/pembayaran-mahasiswa/mass-tagihan/preview` | Pratinjau tagihan massal | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/mass-tagihan` | Terbitkan tagihan massal (lewati yang sudah ditagih) | ✅ |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/tagihan/{id}/alih-periode` | Alih periode tagihan penuh (pindah 100% terbayar ke tagihan tujuan + batalkan tagihan asal & jurnal penerbitan) | ✅ `sikeu.approval.approve` |
| POST | `/api/v1/sikeu/pembayaran-mahasiswa/alihkan-pembayaran` | Alihkan pembayaran antar tagihan | ✅ |

---

## GET /api/v1/sikeu/pembayaran-mahasiswa/tarif

> Mengambil daftar pengaturan tarif komponen biaya dengan pagination dan filter. Mendukung isolasi ketat `program_khusus_id` (mahasiswa hanya dapat melihat `program_khusus_id` miliknya, `403` bila meminta ID jalur lain; user tanpa izin pengelola maupun profil mahasiswa ditolak `403`).

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `master_biaya_id` | integer | ❌ | — | Filter berdasarkan ID komponen biaya |
| `tahun_angkatan` | integer | ❌ | — | Filter per tahun angkatan |
| `program_studi_id` | integer / `global` / `null` | ❌ | — | Filter per program studi |
| `program_khusus_id` | integer / `global` / `null` | ❌ | auto (bila mahasiswa) | Filter per jalur program khusus |
| `include_global` | boolean | ❌ | `false` | Bila `true`, sertakan juga tarif umum (`program_khusus_id IS NULL`) |
| `jalur_kelas_id` | integer | ❌ | — | Filter berdasarkan FK `sikeu_jalur_kelas.id` (`422` bila tidak valid) |
| `jalur_kelas` | string | ❌ | — | Kompatibilitas legacy: di-resolve ke `jalur_kelas_id` (`422` bila tidak ditemukan) |
| `semester` | integer / `global` / `null` | ❌ | — | Filter per semester |
| `is_active` | boolean | ❌ | — | Filter status aktif |
| `search` | string | ❌ | — | Cari keterangan, nama/kode biaya, atau prodi |
| `sort_by` | string | ❌ | `id` | `id`, `created_at`, `tahun_angkatan`, `semester`, `nominal`, `komponen` |
| `sort_order` | string | ❌ | `desc` | `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. `100`) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar tarif komponen biaya berhasil dimuat",
    "data": [
        {
            "id": 10,
            "master_biaya_id": 1,
            "tahun_angkatan": 2026,
            "program_studi_id": 3,
            "program_khusus_id": 4,
            "jalur_kelas_id": 1,
            "semester": 1,
            "jalur_kelas": "Reguler",
            "nominal": 600000,
            "is_active": true,
            "keterangan": "SPP K2 Farmasi",
            "master_biaya": {
                "id": 1,
                "kode": "SPP_K2",
                "nama": "SPP Bulanan"
            },
            "program_studi": {
                "id": 3,
                "nama": "Farmasi"
            },
            "program_khusus": {
                "id": 4,
                "kode": "K2",
                "nama": "Program Khusus K2",
                "is_active": true
            }
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "last_page": 1,
        "from": 1,
        "to": 1
    },
    "filters": {
        "master_biaya_id": null,
        "tahun_angkatan": "2026",
        "program_studi_id": null,
        "program_khusus_id": "4",
        "include_global": false,
        "jalur_kelas": null,
        "semester": null,
        "is_active": null,
        "search": null
    }
}
```

### Response Error

* **`401 Unauthorized`**: `{ "status": "error", "message": "Unauthenticated." }`
* **`403 Forbidden`**: `{ "status": "error", "message": "Anda tidak diizinkan mengakses tarif program khusus lain." }`
* **`422 Unprocessable Entity`**: `{ "status": "error", "message": "Jalur kelas tidak valid.", "errors": { "jalur_kelas_id": ["Jalur kelas tidak ditemukan."] } }`

---

## POST /api/v1/sikeu/pembayaran-mahasiswa/tarif

> Membuat pengaturan tarif baru. Aturan duplikasi dan hierarki global-vs-prodi dipisahkan per `program_khusus_id`. Aksi dicatat ke `audit_logs`.

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "master_biaya_id": 1,
    "tahun_angkatan": 2026,
    "program_studi_id": 3,
    "program_khusus_id": 4,
    "jalur_kelas_id": 1,
    "semester": 1,
    "nominal": 600000,
    "is_active": true,
    "keterangan": "SPP K2 Farmasi"
}
```

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Tarif komponen biaya berhasil ditambahkan.",
    "data": {
        "id": 10,
        "master_biaya_id": 1,
        "tahun_angkatan": 2026,
        "program_studi_id": 3,
        "program_khusus_id": 4,
        "jalur_kelas_id": 1,
        "semester": 1,
        "nominal": 600000,
        "is_active": true,
        "keterangan": "SPP K2 Farmasi",
        "master_biaya": { "id": 1, "kode": "SPP_K2", "nama": "SPP Bulanan" },
        "program_studi": { "id": 3, "nama": "Farmasi" },
        "program_khusus": { "id": 4, "kode": "K2", "nama": "Program Khusus K2", "is_active": true }
    }
}
```

### Response Error

* **`400 Bad Request`**: Permintaan tidak dapat diproses.
* **`401 Unauthorized`**: Token tidak valid atau belum login.
* **`403 Forbidden`**: Tidak memiliki izin.
* **`422 Unprocessable Entity`**: `{ "status": "error", "message": "Validasi tarif gagal diproses.", "errors": { "program_khusus_id": ["The selected program khusus id is invalid."] } }`

---

## PUT /api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}

> Memperbarui pengaturan tarif. Pengecekan duplikasi dan hierarki global-vs-prodi mempertimbangkan `program_khusus_id`. Perubahan dicatat ke `audit_logs` dengan `getOriginal()` dan `getChanges()`.

### Request Body

```json
{
    "program_khusus_id": 4,
    "jalur_kelas_id": 1,
    "nominal": 650000,
    "is_active": true,
    "keterangan": "Penyesuaian SPP K2"
}
```

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Tarif komponen biaya berhasil diperbarui.",
    "data": {
        "id": 10,
        "program_khusus_id": 4,
        "jalur_kelas_id": 1,
        "nominal": 650000,
        "is_active": true
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token tidak valid atau belum login.
* **`403 Forbidden`**: Tidak memiliki izin.
* **`404 Not Found`**: Data tarif tidak ditemukan.
* **`422 Unprocessable Entity`**: Validasi gagal atau bentrok kombinasi tarif pada jalur program khusus yang sama.

---

## DELETE /api/v1/sikeu/pembayaran-mahasiswa/tarif/{id}

> Hapus tarif. Proteksi disesuaikan dengan cara penagihan bekerja: penagihan selalu mengambil tarif berdasarkan **tahun angkatan** mahasiswa (lihat `tarif-mahasiswa`), sehingga tarif angkatan 2023 **bisa** dihapus walaupun komponen biayanya pernah dipakai menagih mahasiswa angkatan lain.

### Aturan proteksi

Tarif ditolak dihapus (`422`) hanya bila ada tagihan yang memuat komponen biaya sama **dan**:
- milik mahasiswa SIAKAD dengan `angkatan` = `tahun_angkatan` tarif (plus `program_studi_id` sama bila tarif spesifik prodi), **atau**
- milik calon mahasiswa yang gelombangnya berada pada tahun akademik dengan `tahun_mulai` = `tahun_angkatan` tarif.

### Response Error

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Tarif tidak dapat dihapus karena komponen biaya ini sudah pernah diterbitkan pada tagihan mahasiswa. Anda dapat menonaktifkan status tarif tersebut sebagai alternatif."
}
```

---

## POST /api/v1/sikeu/pembayaran-mahasiswa/tagihan

> Terbitkan tagihan individu. Kolom `semester` kini disimpan di tabel (`sikeu_tagihan_mahasiswa.semester`) dan dipakai sebagai guard duplikasi.

### Request Body

```json
{
    "mahasiswa_id": "integer, required tanpa calon_mahasiswa_id",
    "calon_mahasiswa_id": "integer, required tanpa mahasiswa_id",
    "tipe_referensi": "string, nullable, max:30",
    "semester": "integer, nullable, min:1, max:14",
    "jatuh_tempo": "date, required",
    "catatan": "string, nullable, max:500",
    "items": "array, required, min:1",
    "items.*.master_biaya_id": "integer, required, exists:sikeu_master_biaya,id",
    "items.*.nominal": "numeric, required, min:0",
    "mode_pembayaran": "enum: terbitkan_tagihan|bayar_loket_tunai|bayar_loket_transfer",
    "unit_kas_id": "integer, nullable, exists:sikeu_unit_kas,id (opsional untuk mode bayar_loket_*; otomatis di-resolve via JurnalSikeuService::resolveUnitKasUntukChannel bila kosong)",
    "jumlah_bayar": "numeric, nullable, min:1"
}
```

### Resolusi Unit Kas, Tutup Kas, dan Audit Log (Mode `bayar_loket_*`)

- Saat `mode_pembayaran` bernilai `bayar_loket_tunai` atau `bayar_loket_transfer`, sistem mengunci baris `UnitKas` (`lockForUpdate()`) dari `unit_kas_id` (bila dikirim) atau hasil `JurnalSikeuService::resolveUnitKasUntukChannel($channel, null)` (`tunai` untuk `LOKET_TUNAI`, `bank_manual` untuk `LOKET_TRANSFER`).
- Bila unit kas tersebut terkunci (`TutupKasService::isTerkunci()`), transaksi di-rollback dan mengembalikan `400 Bad Request`.
- Pembayaran `KASIR-*` menyimpan `unit_kas_id`, memperbarui `saldo_saat_ini` menggunakan assignment atribut + `save()`, mencatat perubahan ke `audit_logs` (`getOriginal()` / `getChanges()`) di dalam `try/catch` setelah `DB::commit()`, serta membuat jurnal pelunasan dengan akun COA unit kas terkait.

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Tagihan dan transaksi pembayaran kasir loket berhasil diproses.",
    "data": {
        "tagihan": {
            "id": 120,
            "nomor_tagihan": "INV-MHS-20261228-AB12",
            "total_tagihan": 600000,
            "status": "lunas"
        },
        "nomor_tagihan": "INV-MHS-20261228-AB12",
        "va_number": null,
        "total_tagihan": 600000,
        "status": "lunas",
        "nama_mahasiswa": "Bintang Pratama Putra",
        "pembayaran": {
            "id": 88,
            "tagihan_id": 120,
            "unit_kas_id": 2,
            "kode_transaksi": "KASIR-20261228170000-123",
            "jumlah_bayar": 600000,
            "channel_bayar": "LOKET_TRANSFER",
            "status": "success"
        }
    }
}
```

### Response Error

**400 Bad Request — Unit Kas Tutup Buku**
```json
{
    "status": "error",
    "message": "Unit kas ini sudah tutup buku pada tanggal tersebut. Transaksi tidak diizinkan."
}
```

**422 Unprocessable Entity — Validasi Gagal (`unit_kas_id` tidak valid / duplikat semester)**
```json
{
    "status": "error",
    "message": "Validasi tagihan mahasiswa gagal.",
    "errors": {
        "unit_kas_id": ["The selected unit kas id is invalid."]
    }
}
```

### Guard duplikat semester

### Cakupan semester tarif

Field `semester` pada tarif (`null` = semua semester, angka = hanya semester itu) ikut dalam seluruh aturan: duplikasi kombinasi, hierarki global-vs-prodi (hanya yang cakupannya bertabrakan), filter list `?semester=`, dan `tarif-mahasiswa?semester=N` yang menyaring komponen khusus semester (misal biaya lab semester 3 tidak ikut saat menagih semester 1). Bila query `semester` **tidak dikirim** pada `GET /api/v1/sikeu/pembayaran-mahasiswa/tarif-mahasiswa`, seluruh varian semester aktif untuk angkatan/prodi/program khusus mahasiswa akan dikembalikan (tetap memprioritaskan tarif spesifik prodi atas tarif global untuk tiap kombinasi komponen + semester), sehingga form pembuatan tagihan admin dapat menampilkan seluruh komponen tanpa menghilangkan pilihan saat admin berpindah semester. Contoh: biaya magang semester 3 dan 5 diinput sebagai dua baris tarif.

Setiap item `komponen_tarif` pada `GET /api/v1/sikeu/pembayaran-mahasiswa/tarif-mahasiswa` juga menyertakan status pembayaran berdasarkan `sikeu_detail_tagihan` dari tagihan non-`batal` milik mahasiswa/calon mahasiswa terkait:
- `is_sudah_terbayar` (`boolean`): `true` apabila komponen tersebut sudah lunas (`status = lunas` atau `terbayar >= nominal_bersih`). Digunakan halaman Input Tagihan Individu untuk mengunci/menonaktifkan checkbox agar tidak tercentang ulang.
- `status_bayar`: `lunas` | `sebagian` | `belum_bayar`.
- `nominal_terbayar` (`float`): akumulasi porsi yang sudah terbayar untuk komponen/semester yang cocok.
- `nomor_tagihan_terbayar` (`string|null`): nomor tagihan terkait.

Untuk komponen yang memiliki beberapa varian semester pada `master_biaya_id` yang sama (misal biaya magang semester 3 dan 5), status lunas dicocokkan per semester agar pembayaran semester 3 tidak ikut mengunci semester 5.

Pratinjau massal (`mass-tagihan/preview?semester=N`) memakai penyaringan yang sama, menandai mahasiswa yang `sudah_ditagih` (tidak ditagih ulang), dan mengembalikan `komponen_terpakai` (komponen yang cocok tarif + rentang nominalnya) beserta daftar penuh `mahasiswa`.

Bila `semester` diisi, request ditolak (`422`) bila mahasiswa/calon tersebut sudah memiliki tagihan semester sama pada tahun akademik aktif dengan status selain `batal`.

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Tagihan semester 1 untuk Bintang Pratama Putra sudah pernah diterbitkan (INV-MHS-20260920-XXXX, status: sebagian). Hapus atau batalkan tagihan tersebut terlebih dahulu bila ingin menagih ulang.",
    "errors": {
        "semester": ["Mahasiswa ini sudah memiliki tagihan semester 1 pada tahun akademik berjalan."]
    }
}
```

---

## POST /api/v1/sikeu/pembayaran-mahasiswa/mass-tagihan

> Terbitkan tagihan massal per angkatan. Mahasiswa yang sudah memiliki tagihan semester tersebut (status selain `batal`) **dilewati** dan dilaporkan via `skipped_count`.

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Berhasil menerbitkan 12 tagihan massal untuk angkatan 2026. 3 mahasiswa dilewati karena sudah memiliki tagihan semester 1.",
    "data": {
        "created_count": 12,
        "skipped_count": 3,
        "total_nominal": 45000000,
        "tahun_angkatan": 2026,
        "program_studi_id": 1
    }
}
```

### Catatan Tambahan

> - `semester` hasil backfill migrasi `2026_09_21_000001` diambil dari pola "... Semester N" pada `catatan_approval` untuk tagihan lama.
> - Index `tagihan_mhs_semester_ta_index (mahasiswa_id, semester, tahun_akademik_id)` mempercepat guard duplikasi.
> - Jurnal akrual otomatis: terbit tagihan `Dr 103.01 Piutang / Cr 401.01 (UKT) atau 401.02 (SPMB)`; hapus tagihan membaliknya; potongan `Dr 504.01 Beban / Cr Piutang` (+ sebaliknya saat batal).

## POST /api/v1/sikeu/pembayaran-mahasiswa/tagihan/{id}/alih-periode

> Memindahkan **seluruh** dana terbayar dari tagihan periode lama (`{id}`) ke tagihan periode baru milik mahasiswa yang sama dalam 1 transaksi atomik, sekaligus membatalkan tagihan asal (`status = batal`, `total_bayar = 0`) dan membalik jurnal penerbitan tagihan asal bila ada (`Dr Pendapatan / Cr Piutang`) agar tidak menimbulkan piutang dobel.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "target_tagihan_id": 25,
    "alasan": "Alih pembayaran skripsi dari periode 2025/2026 ke 2026/2027"
}
```

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Berhasil mengalihkan seluruh pembayaran (Rp 1.300.000) dari tagihan #INV-2025-SKR ke tagihan #INV-2026-SKR. Tagihan asal telah dibatalkan.",
    "data": {
        "source_tagihan": {
            "id": 10,
            "nomor_tagihan": "INV-2025-SKR",
            "total_bayar": "0.00",
            "status": "batal"
        },
        "target_tagihan": {
            "id": 25,
            "nomor_tagihan": "INV-2026-SKR",
            "total_tagihan": "1350000.00",
            "total_bayar": "1300000.00",
            "status": "sebagian"
        },
        "pembayaran": {
            "id": 91,
            "tagihan_id": 25,
            "kode_transaksi": "ALIH-PRD-20261230111500-AB12",
            "jumlah_bayar": "1300000.00",
            "channel_bayar": "PENGALIHAN_DANA",
            "status": "success"
        },
        "nominal_dialihkan": 1300000,
        "sisa_target": 50000,
        "jurnal_pembatalan_id": 44
    }
}
```

### Response Error

**400 Bad Request — Precondition / Periode Tutup Buku**
```json
{
    "status": "error",
    "message": "Nominal terbayar tagihan asal (Rp 1.300.000) melebihi sisa tagihan tujuan (Rp 1.000.000). Gunakan menu Alihkan Pembayaran untuk pemindahan sebagian."
}
```

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```

**403 Forbidden — Tidak Memiliki Izin**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found — Tagihan Tidak Ditemukan**
```json
{
    "status": "error",
    "message": "Tagihan asal tidak ditemukan."
}
```

**422 Unprocessable Entity — Validasi Input FormRequest Gagal**
```json
{
    "status": "error",
    "message": "Tagihan tujuan wajib dipilih.",
    "errors": {
        "target_tagihan_id": ["Tagihan tujuan wajib dipilih."]
    }
}
```

**500 Internal Server Error — Gagal Memproses**
```json
{
    "status": "error",
    "message": "Gagal memproses alih periode tagihan."
}
```

---

## Tahun angkatan calon mahasiswa (2026-12-16)

- `tarifMahasiswa`: tanpa `tahun_angkatan`, dipakai `angkatan` pendaftaran SPMB, lalu tahun akhir tahun akademik aktif.
- `destroy`: pemakaian tarif oleh calon mahasiswa dicocokkan pada kolom `angkatan`, bukan tahun daftar.

---

## POST `/api/v1/sikeu/pembayaran-mahasiswa/tarif/batch-delete`

> Menghapus banyak tarif komponen biaya sekaligus (maks. 100 ID, atomik). Memerlukan izin `sikeu.master.manage` (atau Admin/Super Admin).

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
    "message": "2 tarif komponen biaya berhasil dihapus.",
    "data": null
}
```

### Response Error

**400 Bad Request**
```json
{
    "status": "error",
    "message": "Terdapat 1 tarif yang sudah pernah diterbitkan pada tagihan mahasiswa sehingga tidak dapat dihapus. Nonaktifkan tarif tersebut sebagai alternatif."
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
    "message": "Anda tidak memiliki izin menghapus tarif komponen biaya."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi penghapusan tarif gagal.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus tarif terpilih."
}
```

### Catatan

- Snapshot `getOriginal()` seluruh tarif yang dihapus dicatat di `core_audit_logs` (`module=SIKEU`, `action=delete`).
