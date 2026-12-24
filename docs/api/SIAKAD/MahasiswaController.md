# MahasiswaController

> **Modul**: SIAKAD / **Base URL**: `/api/v1/siakad/mahasiswa` / **Autentikasi**: Bearer Token (Sanctum) / **Dibuat/Diperbarui**: 2026-09-25
> **Diperbarui**: 2026-10-01 — NIM prefix per prodi (`prefix_nim`)
> **Diperbarui**: 2026-10-07 — pemisah `kelas` mahasiswa + plotting PA per kelas (`assign-pa-kelas`)
> **Diperbarui**: 2026-12-10 — biodata keluarga lengkap (`profil`), referensi biodata, akses `mahasiswa_id` dibatasi permission

Data mahasiswa, pembuatan NIM, sinkronisasi SPMB/Feeder, konversi transfer, dan penugasan Pembimbing Akademik. Validasi `program_studi_id` mengacu ke `siakad_program_studi`.

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST/PUT/PATCH |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/mahasiswa/profil` | Profil mahasiswa login | ✅ |
| PUT | `/api/v1/siakad/mahasiswa/profil` | Perbarui profil mahasiswa | ✅ |
| GET | `/api/v1/siakad/mahasiswa/profil/referensi` | Opsi master form biodata (pendidikan, pekerjaan, penghasilan, kebutuhan khusus, dll) | ✅ |
| POST | `/api/v1/siakad/mahasiswa/profil/sync-feeder` | Kirim profil ke Neo Feeder | ✅ |
| GET | `/api/v1/siakad/mahasiswa` | Daftar mahasiswa berpaginasi | ✅ |
| POST | `/api/v1/siakad/mahasiswa` | Tambah mahasiswa | ✅ |
| POST | `/api/v1/siakad/mahasiswa/generate-nim` | Generate NIM mahasiswa | ✅ |
| POST | `/api/v1/siakad/mahasiswa/generate-missing-nims` | Pratinjau / generate NIM massal | ✅ |
| POST | `/api/v1/siakad/mahasiswa/import-nim` | Import hasil pemetaan NIM dari file CSV | ✅ |
| POST | `/api/v1/siakad/mahasiswa/sync-from-spmb` | Sinkronisasi dari pendaftar SPMB (hanya yang sudah mahasiswa baru, atau lulus dengan daftar ulang lunas) | ✅ |
| GET | `/api/v1/siakad/mahasiswa/konversi` | Daftar konversi transfer | ✅ |
| GET | `/api/v1/siakad/mahasiswa/konversi/{id}` | Detail konversi transfer + rincian MK | ✅ |
| POST | `/api/v1/siakad/mahasiswa/konversi` | Tambah konversi transfer | ✅ |
| PUT | `/api/v1/siakad/mahasiswa/konversi/{id}` | Perbarui usulan konversi (rincian diganti penuh) | ✅ |
| PATCH | `/api/v1/siakad/mahasiswa/konversi/{id}/status` | Ubah status konversi | ✅ |
| DELETE | `/api/v1/siakad/mahasiswa/konversi/{id}` | Hapus konversi | ✅ |
| POST | `/api/v1/siakad/mahasiswa/bulk-assign-pa` | Penugasan PA massal | ✅ |
| POST | `/api/v1/siakad/mahasiswa/assign-pa-kelas` | Penugasan PA per kelas | ✅ |
| POST | `/api/v1/siakad/mahasiswa/auto-distribute-pa` | Distribusi PA merata | ✅ |
| GET | `/api/v1/siakad/mahasiswa/{id}` | Detail mahasiswa | ✅ |
| PUT | `/api/v1/siakad/mahasiswa/{id}` | Perbarui mahasiswa | ✅ |
| DELETE | `/api/v1/siakad/mahasiswa/{id}` | Hapus mahasiswa (soft delete) | ✅ |

---

## [GET|PUT] /api/v1/siakad/mahasiswa/profil

Biodata mahasiswa pemilik akun (dicari lewat `user_id`, lalu `nim` = username). Respons `GET` memuat relasi `programStudi.fakultas`, `dosenWali` (Pembimbing Akademik), `konversiTransfer`, dan `user`, serta kolom `kelas`.

**Akses mahasiswa lain**: parameter/body `mahasiswa_id` hanya diterima bila berbeda dari mahasiswa milik akun **dan** pemanggil memiliki permission `siakad.mahasiswa.manage`; selain itu `403`. Mahasiswa tidak dapat membaca atau mengubah biodata mahasiswa lain.

### Body `PUT` (semua opsional, `nullable`)

| Kelompok | Field |
|---|---|
| Pribadi | `tempat_lahir`, `tanggal_lahir`, `jenis_kelamin` (`L`/`P`), `agama`, `nik`, `nomor_kk`, `nisn`, `telepon`, `handphone`, `email`, `penerima_kps` (boolean), `nomor_kps` |
| Alamat | `alamat`, `rt`, `rw`, `dusun`, `kelurahan`, `kecamatan`, `kota`, `provinsi`, `kode_pos`, `jenis_tinggal`, `alat_transportasi` |
| Ayah / Ibu / Wali | `nama_ayah`, `nik_ayah`, `nama_ibu_kandung`, `nik_ibu`, `nama_wali`; untuk `ayah`, `ibu`, `wali`: `tanggal_lahir_{x}` (date), `pendidikan_{x}`, `pekerjaan_{x}`, `penghasilan_{x}` (teks nama referensi, maks 100) |
| Kebutuhan khusus | `kebutuhan_khusus_mahasiswa`, `kebutuhan_khusus_ayah`, `kebutuhan_khusus_ibu`: integer bitmask Neo Feeder (`0` = tidak ada). Bit tidak dikenal master → `422` |

Perubahan dicatat di audit log (`SIAKAD`, `update`, `siakad_mahasiswa`) berisi nilai lama/baru; kegagalan audit tidak menggagalkan request.

### Response Sukses (200 OK)

```json
{ "status": "success", "message": "Biodata mahasiswa berhasil diperbarui.", "data": { "id": 5714, "nim": "B22001", "nomor_kk": "3309170804110075", "penerima_kps": true, "pekerjaan_ayah": "Petani", "kebutuhan_khusus_mahasiswa": 2304 } }
```

### Response Error

```json
{ "status": "error", "message": "Data mahasiswa tidak ditemukan." }
```
`403` bila `mahasiswa_id` mahasiswa lain tanpa permission; `422` untuk validasi (mis. `{"message":"Kode kebutuhan khusus tidak dikenal.","errors":{"kebutuhan_khusus_ibu":["Kode kebutuhan khusus tidak dikenal."]}}`).

### Sumber data

Sync PDDIKTI mahasiswa (`GetBiodataMahasiswa`) mengisi field ini; field sumber kosong tidak menimpa data lokal. Untuk mahasiswa hasil konversi SPMB, data orang tua/wali pendaftaran disalin ke kolom yang masih kosong. Kontrak kolom: `docs/specs/api-contract.md` (Biodata keluarga mahasiswa).

## [GET] /api/v1/siakad/mahasiswa/profil/referensi

Opsi master untuk form biodata dari `siakad_ref_biodata` (hanya `is_active`), dikelompokkan per tipe: `pendidikan`, `pekerjaan`, `penghasilan`, `jenis_tinggal`, `alat_transportasi`, `agama`, `kebutuhan_khusus`. Untuk `kebutuhan_khusus`, `nilai` adalah bit bitmask Feeder.

```json
{ "status": "success", "message": "Referensi biodata berhasil diambil.", "data": { "pekerjaan": [{ "kode": "3", "nama": "Petani", "nilai": null }], "kebutuhan_khusus": [{ "kode": "A", "nama": "Tuna netra", "nilai": 1 }] } }
```
Data awal diisi `SiakadRefBiodataSeeder` (idempoten; jalankan `php artisan db:seed --class=SiakadRefBiodataSeeder`).

## [GET] /api/v1/siakad/mahasiswa

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari `nim`, `nama_lengkap`, `nik`, atau `kelas` |
| `program_studi_id` | integer | ❌ | — | Filter program studi |
| `angkatan` | integer | ❌ | — | Filter tahun angkatan (cth. `2025`) |
| `status` | string | ❌ | — | Filter status akademik PDDIKTI: `A`, `C`, `G`, `M`, `N`, `L`, atau `U` |
| `kelas` | string | ❌ | — | Filter/search kelas mahasiswa (format uppercase, cth. `IF-A`) |
| `dosen_wali_id` | mixed | ❌ | — | ID dosen PA, atau `unassigned` untuk mahasiswa tanpa PA |
| `nim_status` | string | ❌ | — | `unassigned` (belum ada NIM), `assigned` (sudah ada NIM) |
| `sort_by` | string | ❌ | `created_at` | `created_at`, `updated_at`, `nama_lengkap`, `nim`, `id`, `kelas`, `angkatan` |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Maks. 100 |
| `page` | integer | ❌ | `1` | Halaman |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "data": [
        { "id": 1, "nim": "20260001", "nama_lengkap": "Budi Santoso", "program_studi_id": 7, "angkatan": 2026, "status": "A" }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1 }
}
```

### Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```
**403 Forbidden**
```json
{ "status": "error", "message": "This action is unauthorized." }
```

---

## [POST] /api/v1/siakad/mahasiswa

### Request Body

```json
{
    "nama_lengkap": "Budi Santoso",
    "nik": "3201010101010001",
    "program_studi_id": 7,
    "angkatan": 2026,
    "jenis_kelamin": "L",
    "tanggal_lahir": "2008-01-15",
    "kelas": "25A"
}
```

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Mahasiswa berhasil ditambahkan.",
    "data": { "id": 1, "nim": "20260001", "nama_lengkap": "Budi Santoso", "program_studi_id": 7 }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": { "program_studi_id": ["The selected program studi id is invalid."] }
}
```

---

## [POST] /api/v1/siakad/mahasiswa/generate-nim

> Generate NIM resmi untuk satu calon/mahasiswa baru berdasarkan format prefix prodi & angkatan, sekaligus menetapkan kelas dan Dosen PA.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `program_studi_id` | integer | ✅ | ID Program Studi |
| `angkatan` | integer | ✅ | Tahun angkatan (contoh `2026`) |
| `nama_lengkap` | string | ✅ | Nama lengkap mahasiswa |
| `nik` | string | ❌ | NIK mahasiswa (16 digit) |
| `jenis_kelamin` | string | ❌ | `L` atau `P` |
| `tanggal_lahir` | string | ❌ | Format `YYYY-MM-DD` |
| `kelas` | string | ❌ | Kelas rombel (maks. 50 karakter, contoh `25A`, terhubung ke Master Kelas OBE) |
| `dosen_wali_id` | integer | ❌ | ID Dosen PA / Wali |
| `custom_nim` | string | ❌ | NIM kustom opsional jika tidak ingin auto-generate |

```json
{
    "program_studi_id": 7,
    "angkatan": 2026,
    "nama_lengkap": "Rian Ardiansyah",
    "kelas": "25A",
    "dosen_wali_id": 3
}
```

### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "NIM berhasil di-generate.",
    "data": {
        "id": 15,
        "nim": "A26001",
        "nama_lengkap": "Rian Ardiansyah",
        "program_studi_id": 7,
        "angkatan": 2026,
        "kelas": "25A",
        "dosen_wali_id": 3
    }
}
```

### Response Error (422 Unprocessable Entity)
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "program_studi_id": ["The selected program studi id is invalid."]
    }
}
```

Butuh permission `siakad.mahasiswa.manage`.

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "message": "Tidak berwenang mengelola NIM." }
```

### Response 422 (prodi tanpa inisial NIM)
```json
{
  "message": "Generate NIM gagal: prodi Perhotelan belum memiliki inisial (prefix NIM). Isi di SIAKAD > Master > Fakultas > Prodi.",
  "errors": { "prefix_nim": ["Generate NIM gagal: prodi Perhotelan belum memiliki inisial (prefix NIM). Isi di SIAKAD > Master > Fakultas > Prodi."] }
}
```

---

## [GET] /api/v1/siakad/mahasiswa/{id}

**200 OK**
```json
{ "status": "success", "data": { "id": 1, "nim": "20260001", "nama_lengkap": "Budi Santoso" } }
```

**404 Not Found**
```json
{ "status": "error", "message": "No query results for model [App\\Models\\Siakad\\Mahasiswa] 99." }
```

Cakupan akses sama dengan daftar (dosen: hanya mahasiswa bimbingan, selain itu `404`). Butuh `siakad.mahasiswa.manage` / `siakad.mahasiswa.read`, atau pemilik data.

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "message": "Tidak berwenang melihat data mahasiswa." }
```

---

## [GET] /api/v1/siakad/mahasiswa/konversi

> Daftar usulan konversi transfer mahasiswa dengan pagination dan filter pencarian/status.
> Mahasiswa hanya melihat usulan miliknya, Dosen PA hanya melihat mahasiswa bimbingannya, pengelola program studi hanya melihat mahasiswa prodinya, dan admin global dapat melihat seluruh usulan.

#### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |

#### Query Parameters

| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `page` | `integer` | ❌ | Nomor halaman pagination (default: 1). |
| `per_page` | `integer` | ❌ | Jumlah item per halaman (min 1, max 100, default: 15). |
| `search` | `string` | ❌ | Pencarian no transaksi, kampus asal, prodi asal, atau nama/NIM mahasiswa. |
| `mahasiswa_id` | `integer` | ❌ | Filter ID spesifik mahasiswa transfer. |
| `status` | `string` | ❌ | Filter status usulan: `all`, `draft`, `diajukan`, `menunggu_pa`, `menunggu_kaprodi`, `disetujui`, `ditolak`. |
| `sort_by` | `string` | ❌ | Kolom pengurutan: `created_at`, `no_transaksi`, `status`, `kampus_asal` (default: `created_at`). |
| `sort_order` | `string` | ❌ | Arah pengurutan: `asc`, `desc` (default: `desc`). |

#### Responses

**200 OK**
```json
{
    "status": "success",
    "message": "Data konversi transfer berhasil dimuat",
    "data": [
        {
            "id": 1,
            "mahasiswa_id": 10,
            "no_transaksi": "KNV-2026-001",
            "kampus_asal": "Universitas Gadjah Mada",
            "prodi_asal": "D3 Teknik Informatika",
            "nomor_sk": "12/SK-KONV/UTI/2026",
            "diproses_oleh": 1,
            "status": "disetujui",
            "catatan": "Penyetaraan resmi sesuai SK BAAK",
            "created_at": "2026-10-16T10:00:00.000000Z",
            "arsip_nomor_surat": {
                "id": 4,
                "nomor_surat": "12/SK-KONV/UTI/2026",
                "perihal": "SK Penyetaraan Nilai Mahasiswa Transfer",
                "tanggal_surat": "2026-10-01",
                "status": "terpakai",
                "has_dokumen": true,
                "dokumen_url": "https://api.example.com/storage/arsip/dokumen/sk_konversi.pdf"
            },
            "mahasiswa": {
                "id": 10,
                "nim": "2026007001",
                "nama_lengkap": "Budi Santoso",
                "program_studi": {
                    "id": 1,
                    "nama": "S1 Teknik Informatika"
                }
            },
            "details": [
                {
                    "id": 1,
                    "konversi_id": 1,
                    "mata_kuliah_diakui_id": 5,
                    "kode_mk_asal": "CS101",
                    "nama_mk_asal": "Dasar Pemrograman",
                    "sks_asal": 3,
                    "nilai_huruf_asal": "A",
                    "status": "diakui",
                    "catatan_penolakan": null,
                    "mata_kuliah_diakui": {
                        "id": 5,
                        "kode_mk": "IF101",
                        "nama": "Algoritma & Pemrograman",
                        "total_sks": 3
                    }
                }
            ]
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
    "message": "User does not have the right permissions."
}
```

---

## [GET] /api/v1/siakad/mahasiswa/konversi/{id}

> Detail satu usulan konversi transfer beserta rincian penyetaraan MK (`details.mata_kuliah_diakui`) dan relasi verifikasi SK Arsip (`arsipNomorSurat`).
> Dosen murni hanya dapat melihat usulan mahasiswa bimbingannya (`dosen_wali_id`); selain itu 403.

#### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |

**200 OK**
```json
{
    "status": "success",
    "message": "Detail konversi transfer berhasil dimuat",
    "data": {
        "id": 1,
        "no_transaksi": "KNV-2026-001",
        "mahasiswa_id": 5,
        "kampus_asal": "Universitas Nusantara",
        "prodi_asal": "Teknik Komputer",
        "nomor_sk": "12/SK-KONV/UTI/2026",
        "status": "diajukan",
        "catatan": null,
        "arsip_nomor_surat": {
            "id": 4,
            "nomor_surat": "12/SK-KONV/UTI/2026",
            "perihal": "SK Penyetaraan Nilai Mahasiswa Transfer",
            "tanggal_surat": "2026-10-01",
            "status": "terpakai",
            "has_dokumen": true,
            "dokumen_url": "https://api.example.com/storage/arsip/dokumen/sk_konversi.pdf"
        },
        "mahasiswa": { "id": 5, "nim": "20260001", "nama_lengkap": "Budi Santoso" },
        "details": [
            {
                "id": 11,
                "kode_mk_asal": "CS101",
                "nama_mk_asal": "Dasar Pemrograman",
                "sks_asal": 3,
                "nilai_huruf_asal": "A",
                "status": "diakui",
                "mata_kuliah_diakui": { "id": 45, "kode_mk": "IF101", "nama": "Pengantar Informatika" }
            }
        ]
    }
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
    "message": "Anda tidak memiliki akses ke usulan konversi mahasiswa ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Konversi transfer tidak ditemukan."
}
```

---

## [POST] /api/v1/siakad/mahasiswa/konversi

> Mahasiswa membuat pengajuan untuk dirinya sendiri. `mahasiswa_id` tidak perlu dikirim oleh mahasiswa; staf hanya dapat mengajukan untuk mahasiswa prodinya bila memiliki hak pengelola program studi. Pilihan mata kuliah lokal dari mahasiswa merupakan kandidat awal yang dapat diubah prodi sebelum diteruskan ke PA. Status awal adalah `diajukan`. Bila `nomor_sk` diisi, sistem memvalidasi nomor dan dokumen fisiknya di modul Arsip.

#### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "kampus_asal": "Universitas Nusantara",
    "prodi_asal": "Teknik Komputer",
    "catatan": "Penyetaraan mahasiswa transfer angkatan 2026",
    "status": "diajukan",
    "details": [
        {
            "mata_kuliah_diakui_id": 45,
            "kode_mk_asal": "CS101",
            "nama_mk_asal": "Dasar Pemrograman",
            "sks_asal": 3,
            "nilai_huruf_asal": "A"
        }
    ]
}
```

**201 Created**
```json
{
    "status": "success",
    "message": "Konversi transfer nilai mahasiswa berhasil disimpan",
    "data": {
        "id": 1,
        "mahasiswa_id": 5,
        "status": "diajukan",
        "details": [
            {
                "mata_kuliah_diakui_id": 45,
                "status": "menunggu"
            }
        ]
    }
}
```

`mahasiswa_id` bersifat kondisional: wajib untuk pengajuan staf dan harus sesuai prodi yang dikelola; dilarang untuk dipakai mahasiswa untuk memilih identitas mahasiswa lain.

**422 Unprocessable Entity (SK Tidak Sah di Arsip)**
```json
{
    "status": "error",
    "message": "Nomor SK '12/SK-KONV/UTI/2026' tidak terdaftar di modul Arsip.",
    "errors": {
        "nomor_sk": [
            "Nomor SK '12/SK-KONV/UTI/2026' tidak terdaftar di modul Arsip."
        ]
    }
}
```

---

## [PUT] /api/v1/siakad/mahasiswa/konversi/{id}

> Pemilik mahasiswa atau pengelola program studi dapat memperbarui usulan hanya pada status `draft`/`diajukan`. Rincian `details` diganti penuh. Jika mahasiswa yang mengubah, status rincian baru menjadi `menunggu`; perubahan oleh prodi menjadi pemetaan awal `diakui`. Status verifikasi tidak dapat diubah melalui endpoint ini.

#### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "kampus_asal": "Universitas Nusantara",
    "prodi_asal": "Teknik Komputer",
    "nomor_sk": "12/SK-KONV/UTI/2026",
    "catatan": "Revisi mapping MK",
    "status": "diajukan",
    "details": [
        {
            "mata_kuliah_diakui_id": 45,
            "kode_mk_asal": "CS101",
            "nama_mk_asal": "Dasar Pemrograman",
            "sks_asal": 3,
            "nilai_huruf_asal": "A"
        }
    ]
}
```

**200 OK**
```json
{
    "status": "success",
    "message": "Konversi transfer nilai mahasiswa berhasil disimpan",
    "data": {
        "id": 1,
        "nomor_sk": "12/SK-KONV/UTI/2026"
    }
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
    "message": "Usulan sudah masuk tahap verifikasi dan tidak dapat diubah mahasiswa."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Konversi transfer tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "The given data was invalid.",
    "errors": {
        "kampus_asal": [
            "Perguruan tinggi asal wajib diisi."
        ],
        "details": [
            "Daftar mata kuliah penyetaraan minimal 1 baris."
        ],
        "details.0.mata_kuliah_diakui_id": [
            "Mata kuliah kurikulum lokal wajib dipilih."
        ]
    }
}
```

---

## [PATCH] /api/v1/siakad/mahasiswa/konversi/{id}/status

> Memajukan pengajuan melalui verifikasi berurutan: prodi memetakan lalu mengirim ke PA (`menunggu_pa`), PA mahasiswa menyetujui pemetaan (`menunggu_kaprodi`), kemudian pengelola prodi memberi keputusan akhir (`disetujui`/`ditolak`). PA dapat menolak saat tahapnya; pengelola prodi dapat menolak pengajuan sebelum atau sesudah verifikasi PA. Hanya rincian `diakui` pada usulan final `disetujui` yang dianggap sebagai mata kuliah konversi.

#### Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "status": "menunggu_kaprodi",
    "catatan": "Pemetaan disetujui Dosen PA",
    "details": [
        {
            "id": 11,
            "status": "diakui",
            "catatan_penolakan": null
        }
    ]
}
```

**200 OK**
```json
{
    "status": "success",
    "message": "Status konversi menjadi: menunggu_kaprodi (1 diakui, 0 ditolak).",
    "data": {
        "id": 1,
        "status": "menunggu_kaprodi"
    }
}
```

Status yang dapat dikirim adalah `menunggu_pa`, `menunggu_kaprodi`, `disetujui`, atau `ditolak`; transisi yang tidak sesuai tahap atau peran menghasilkan `403`. Perubahan pemetaan/proposal sebelum verifikasi tetap dilakukan melalui `PUT /konversi/{id}`.

### Dampak pada KRS

Setelah keputusan final `disetujui`, mata kuliah lokal dengan rincian berstatus `diakui` tidak lagi ditawarkan ke KRS mahasiswa. Pemeriksaan yang sama dilakukan server saat kelas ditambahkan, sehingga permintaan langsung ke endpoint KRS juga ditolak. Rincian `ditolak` dan usulan yang belum disetujui tidak menutup akses pengambilan mata kuliah.

---

---

## [POST] /api/v1/siakad/mahasiswa/assign-pa-kelas

> Menetapkan satu Dosen PA untuk seluruh mahasiswa aktif pada kelas tertentu
> (cth `25A`), opsional dibatasi per program studi. Hanya untuk
> superadmin/admin/kaprodi/wakil_prodi (selain itu 403). Perubahan dicatat ke
> `audit_logs` (modul `SIAKAD`, action `update`, tabel `siakad_mahasiswa`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "kelas": "25A",
    "program_studi_id": 7,
    "dosen_wali_id": 3,
    "hanya_belum_punya_pa": true
}
```

| Field | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `kelas` | string | ✅ | — | Kode kelas format `^[0-9]{2}[A-Z]{1,3}$` (cth `25A`; 422 bila salah format) |
| `program_studi_id` | integer | ❌ | — | Batas prodi, `exists:siakad_program_studi,id` |
| `dosen_wali_id` | integer | ✅ | — | Dosen PA tujuan, `exists:siakad_dosen,id` |
| `hanya_belum_punya_pa` | boolean | ❌ | `true` | `true` = hanya mahasiswa tanpa PA; `false` = timpa semua di kelas |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Berhasil menetapkan Dr. Andi sebagai Dosen PA untuk 30 mahasiswa kelas 25A.",
    "data": {
        "updated_count": 30,
        "dosen_wali": { "id": 3, "nama_lengkap": "Dr. Andi" },
        "kelas": "25A"
    }
}
```

### Response Error

**403 Forbidden**
```json
{ "status": "error", "message": "Plotting PA hanya untuk BAAK/Kaprodi." }
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "The given data was invalid.",
    "errors": { "kelas": ["The kelas field is required."] }
}
```

---

## [POST] /api/v1/siakad/mahasiswa/auto-distribute-pa

> Mendistribusikan mahasiswa aktif yang belum memiliki Dosen PA secara merata
> (round-robin) ke daftar dosen terpilih. Mendukung pembatasan prodi,
> angkatan, dan kelas (`kelas` format `^[0-9]{2}[A-Z]{1,3}$`, cth `25A`).
> Hanya untuk superadmin/admin/kaprodi/wakil_prodi (selain itu 403).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "dosen_ids": [3, 5],
    "program_studi_id": 7,
    "angkatan": 2025,
    "kelas": "25A"
}
```

| Field | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `dosen_ids` | array | ✅ | — | Daftar id dosen PA, tiap item `exists:siakad_dosen,id`, min 1 |
| `program_studi_id` | integer | ❌ | — | Batas prodi, `exists:siakad_program_studi,id` |
| `angkatan` | integer | ❌ | — | Batas tahun angkatan |
| `kelas` | string | ❌ | — | Batas kelas format `^[0-9]{2}[A-Z]{1,3}$` (cth `25A`; 422 bila salah format) |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Berhasil mendistribusikan 30 mahasiswa secara merata kepada 2 Dosen PA terpilih.",
    "data": {
        "assigned_count": 30,
        "dosen_count": 2
    }
}
```

### Response Error

**403 Forbidden**
```json
{ "status": "error", "message": "Plotting PA hanya untuk BAAK/Kaprodi." }
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Tidak ditemukan mahasiswa aktif yang belum memiliki Dosen PA pada kriteria ini."
}
```

---

## [POST] /api/v1/siakad/mahasiswa/import-nim

Deskripsi: Mengunggah berkas CSV pemetaan NIM mahasiswa untuk memperbarui NIM secara massal. Mendukung auto-detection delimiter (koma `,` dan titik koma `;` untuk Excel Indonesia) serta pembersihan UTF-8 BOM otomatis.

### Headers
- `Authorization: Bearer <access_token>`
- `Accept: application/json`

### Request Body (`multipart/form-data`)
| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `file` | file | ✅ | Berkas CSV/TXT pemetaan NIM (maks. 5MB) |

Format kolom CSV:
`ID, Nama, Prodi, NIM Baru` (atau dipisahkan titik koma `;`)

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Berhasil memperbarui NIM untuk 25 mahasiswa.",
    "data": {
        "updated_count": 25,
        "errors": []
    }
}
```

### Response Error (422 Unprocessable Entity)
```json
{
    "status": "error",
    "message": "Gagal membaca file CSV."
}
```

Butuh permission `siakad.mahasiswa.manage`. Baris yang NIM-nya sudah dipakai mahasiswa atau akun lain dilewati dan dicantumkan di `data.errors`.

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "message": "Tidak berwenang mengelola NIM." }
```

---

### Catatan Tambahan

> - Format NIM otomatis mengikuti `siakad_program_studi.prefix_nim`:
>   - Jika prodi punya `prefix_nim` (mis. Otomotif = `A`): `{PREFIX}{2-digit tahun}{3-digit urut}`, cth `A25001`, `A25002`.
>   - Jika kosong: generate **ditolak** (422, key `prefix_nim`). Tidak ada format cadangan.
>   - Nomor urut menghitung juga mahasiswa terhapus (soft delete).
>   - Atur via `PUT /api/v1/siakad/akademik/prodi/{id}` dengan body `{"prefix_nim": "A"}` (huruf/angka, maks. 10, unik).
>   - Berlaku untuk `POST /generate-nim`, `POST /generate-missing-nims`, dan konversi otomatis SPMB (`sync-from-spmb` / event daftar-ulang lunas).
>   - Untuk format bebas sekali pakai tetap bisa via `custom_nim` (satuan) atau kolom `NIM_BARU` pada Export/Import CSV massal.
> - Perubahan data mahasiswa dicatat oleh observer audit (`MahasiswaObserver`, modul `SIAKAD`).
> - Field `kelas` (maks. 50, cth `25A`) dinormalisasi uppercase-trim saat simpan
>   (`store`/`update`/`generate-nim`) dan saat filter (`index` `?kelas=`, `assign-pa-kelas`, `auto-distribute-pa`).
>   Terintegrasi dengan Master Kelas OBE (`siakad_master_kelas`).
>   Konversi SPMB mengisi `kelas` hanya bila data pendaftaran memiliki info
>   kelas yang relevan; saat ini skema pendaftaran belum memilikinya sehingga
>   dibiarkan null (tidak dikarang).
> - Soft delete + restore berlaku pada data mahasiswa.
> - Password/token tidak pernah dikembalikan pada response.

## [POST] /api/v1/siakad/mahasiswa/generate-missing-nims

Pratinjau atau generate NIM massal. Butuh permission `siakad.mahasiswa.manage`.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body
| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `ids` | integer[] | ❌ | Mahasiswa yang dicentang. Bila diisi, filter diabaikan (cakupan akses dosen tetap berlaku) |
| `search`, `program_studi_id`, `angkatan`, `status`, `kelas`, `dosen_wali_id`, `nim_status` | | ❌ | Filter sama dengan daftar mahasiswa; dipakai bila `ids` kosong |
| `preview` | boolean | ❌ | `true`: hanya rencana, tanpa menyimpan |
| `ganti_nim_lama` | boolean | ❌ | `true`: ganti NIM yang tidak sesuai format (default `false`) |

```json
{ "ids": [12], "preview": true, "ganti_nim_lama": true }
```

`items[].status`: `baru`, `ganti`, `sudah_sesuai`, `dipertahankan`, `tanpa_prefix`, `tanpa_angkatan`. `items[].prodi_tanpa_prefix`: prodi mahasiswa belum punya `prefix_nim`.

Penggantian NIM ikut memperbarui salinan NIM di SPMB dan SIKEU serta `core_users.username` yang sebelumnya sama dengan NIM lama, dan dicatat di audit (`username_diubah`, `salinan`).

### Response 200 (pratinjau)
```json
{
  "status": "success",
  "message": "Pratinjau generate NIM berhasil dimuat.",
  "data": {
    "items": [
      {
        "id": 12, "nama_lengkap": "Budi", "program_studi": "Teknologi Rekayasa Otomotif", "angkatan": 2027,
        "nim_lama": "27030001", "nim_baru": "A27001", "status": "ganti", "prodi_tanpa_prefix": false
      }
    ],
    "total": 1,
    "akan_diproses": 1,
    "prodi_tanpa_prefix": [],
    "bisa_diproses": true,
    "generated_count": 0
  }
}
```

### Response 200 (generate)
```json
{
  "status": "success",
  "message": "NIM berhasil ditetapkan untuk 1 mahasiswa.",
  "data": {
    "items": [
      {
        "id": 12, "nama_lengkap": "Budi", "program_studi": "Teknologi Rekayasa Otomotif", "angkatan": 2027,
        "nim_lama": "27030001", "nim_baru": "A27001", "status": "ganti", "prodi_tanpa_prefix": false
      }
    ],
    "total": 1,
    "akan_diproses": 1,
    "prodi_tanpa_prefix": [],
    "bisa_diproses": true,
    "generated_count": 1
  }
}
```

### Response 400 (prodi tanpa prefix / angkatan kosong; tidak ada yang disimpan)
```json
{
  "status": "error",
  "message": "Generate NIM gagal: prodi berikut belum memiliki inisial (prefix NIM): Perhotelan.",
  "errors": { "prodi_tanpa_prefix": ["Perhotelan"] }
}
```

### Response 400 (melebihi 1000 mahasiswa)
```json
{
  "status": "error",
  "message": "1500 mahasiswa terpilih, melebihi batas 1000. Persempit filter atau centang mahasiswa yang dituju."
}
```

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "message": "Tidak berwenang mengelola NIM." }
```

### Response 422 (NIM sudah menjadi username akun lain)
```json
{
  "message": "NIM A27001 sudah dipakai sebagai username akun lain (mahasiswa Budi).",
  "errors": { "nim": ["NIM A27001 sudah dipakai sebagai username akun lain (mahasiswa Budi)."] }
}
```

---

## [POST] /api/v1/siakad/mahasiswa/sync-from-spmb

Sumber: pendaftar SPMB berstatus mahasiswa baru, atau lulus dengan daftar ulang lunas. Butuh permission `siakad.mahasiswa.manage`. Tanpa request body.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

Sync ulang tidak membuat mahasiswa ganda: data yang sudah ada (cocok NIM/NIK/akun) diperbarui dan dihitung di `updated_count`. Pendaftar yang gagal dilewati (`skipped_count`) tanpa membatalkan pendaftar lain. NIM baru mensyaratkan `prefix_nim` prodi terisi. Ringkasan dicatat di audit.

### Response 200 (sukses sebagian)
```json
{
  "status": "success",
  "message": "Berhasil menyinkronkan 1 mahasiswa baru dari modul SPMB ke SIAKAD. 1 gagal. Dewi: ...",
  "data": {
    "fetched_count": 2,
    "synced_count": 1,
    "created_count": 1,
    "updated_count": 0,
    "skipped_count": 1,
    "errors": ["Dewi: Generate NIM gagal: prodi Perhotelan belum memiliki inisial (prefix NIM)."]
  }
}
```

### Response 200 (tidak ada data)
```json
{
  "status": "success",
  "message": "Tidak ada pendaftar SPMB yang perlu disinkronkan saat ini.",
  "data": { "synced_count": 0 }
}
```

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "message": "Tidak berwenang mengelola NIM." }
```

### Response 422 (semua gagal karena data)
```json
{
  "status": "error",
  "message": "Sinkronisasi gagal untuk 1 pendaftar. Dewi: ...",
  "errors": { "pendaftar": ["Dewi: Generate NIM gagal: prodi Perhotelan belum memiliki inisial (prefix NIM)."] }
}
```

### Response 500 (semua gagal, ada kegagalan server)
```json
{
  "status": "error",
  "message": "Sinkronisasi gagal untuk 1 pendaftar. Dewi: gagal diproses, periksa log server.",
  "errors": { "pendaftar": ["Dewi: gagal diproses, periksa log server."] }
}
```

## Status Akademik PDDIKTI

Nilai `status` pada create, update, update status tunggal/bulk, dan filter daftar mahasiswa menggunakan kode PDDIKTI berikut:

| Kode | Arti |
|---|---|
| `A` | Aktif |
| `C` | Cuti |
| `G` | Double Degree |
| `M` | Kampus Merdeka |
| `N` | Non-Aktif |
| `L` | Lulus |
| `U` | Menunggu Ujian |

> **Catatan (2026-11-25):** kode, nama, dan SKS mata kuliah pada data KRS dibaca dari mata kuliah efektif (`kelas.mata_kuliah`, atau `mata_kuliah` bila baris KRS historis tidak memiliki kelas).

---

## POST /api/v1/siakad/mahasiswa/profil/sync-feeder — dinonaktifkan sementara

Headers: `Authorization: Bearer {token}`, `Accept: application/json`. Body opsional `mahasiswa_id`.

Selama `NEO_FEEDER_PUSH_ENABLED` tidak `true`, tidak ada data yang dikirim.

`400`:
```json
{"status":"error","message":"Kirim data ke Neo Feeder sedang dinonaktifkan."}
```
