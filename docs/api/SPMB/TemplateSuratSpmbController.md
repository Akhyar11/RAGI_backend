# TemplateSuratSpmbController

> **Modul**: SPMB / **Base URL**: `/api/spmb/template-surat` / **Autentikasi**: Bearer Token (Sanctum) / **Dibuat/Diperbarui**: 2026-10-01

Mengelola **Template Surat Keputusan (SK) dan Surat Resmi SPMB** secara dinamis. Mendukung kustomisasi kop institusi, nomor surat otomatis, konsideran pembuka, diktum keputusan, petunjuk daftar ulang, informasi pejabat penandatangan, catatan kaki, serta penggantian placeholder token (`{nama}`, `{no_pendaftaran}`, `{nik}`, `{tempat_lahir}`, `{tanggal_lahir}`, `{asal_sekolah}`, `{prodi_diterima}`, `{jenjang}`, `{jalur}`, `{gelombang}`, `{tahun_akademik}`, `{tanggal_penetapan}`, `{tahun}`, `{romawi_bulan}`, `{kota}`).

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST/PUT |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/spmb/template-surat` | Daftar template surat berpaginasi | ✅ |
| POST | `/api/spmb/template-surat` | Buat template surat baru | ✅ |
| GET | `/api/spmb/template-surat/{id}` | Detail template surat | ✅ |
| PUT | `/api/spmb/template-surat/{id}` | Perbarui template surat | ✅ |
| DELETE | `/api/spmb/template-surat/{id}` | Hapus template surat (soft delete) | ✅ |
| GET | `/api/spmb/template-surat/{id}/preview` | Pratinjau cetak PDF template surat (dummy data) | ✅ |
| GET | `/api/spmb/template-surat-arsip-opsi` | Opsi master modul, klasifikasi, dan unit penerbit untuk konfigurasi penomoran SK | ✅ `spmb.manage` |
| GET | `/api/spmb/template-surat-pegawai-opsi` | Pegawai SIMPEG aktif (dapat dicari) untuk dropdown penandatangan surat | ✅ `spmb.manage` |

> Semua endpoint dilindungi middleware `auth:sanctum` dan izin `can:spmb.manage`. Pengguna tanpa otorisasi akan menerima response `401 Unauthorized` atau `403 Forbidden`.

## Response Error Umum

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
    "message": "This action is unauthorized."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "No query results for model [App\\Models\\Spmb\\TemplateSuratSpmb] 99."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "kode": ["Kode template surat sudah digunakan."],
        "nama": ["Nama template surat wajib diisi."]
    }
}
```

---

## [GET] /api/spmb/template-surat

Mengambil daftar template surat SPMB yang tersedia dengan filter dan paginasi server-side.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Pencarian teks pada kolom `kode`, `nama`, atau `judul_surat` |
| `jenis_surat` | string | ❌ | — | Filter jenis surat (`sk_lulus`, dll.) |
| `jalur_masuk_id` | integer | ❌ | — | Filter spesifik ID Jalur Masuk (`spmb_jalur_masuk`) |
| `gelombang_id` | integer | ❌ | — | Filter spesifik ID Gelombang (`spmb_gelombang_penerimaan`) |
| `is_active` | boolean | ❌ | — | Filter status aktif template (`true` / `false`) |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan: `kode`, `nama`, `jenis_surat`, `jalur_masuk_id`, `gelombang_id`, `is_active`, `created_at`, `updated_at` |
| `sort_order` | string | ❌ | `desc` | Arah pengurutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maksimum 100) |
| `page` | integer | ❌ | `1` | Nomor halaman data |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Data template surat berhasil diambil.",
    "data": [
        {
            "id": 1,
            "kode": "SK_LULUS_DEFAULT",
            "nama": "Template Standar SK Kelulusan SPMB",
            "jenis_surat": "sk_lulus",
            "jalur_masuk_id": null,
            "gelombang_id": null,
            "is_active": true,
            "kop_nama_institusi": "UNIVERSITAS INDONUSA",
            "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
            "kop_alamat_kontak": "Sekretariat SPMB Kampus Terpadu • Email: spmb@kampus.ac.id • Website: spmb.kampus.ac.id\nTahun Akademik {tahun_akademik}",
            "format_nomor_surat": null,
            "judul_surat": "SURAT KETERANGAN TANDA LULUS SELEKSI",
            "teks_pembuka": "Berdasarkan hasil evaluasi verifikasi kelengkapan berkas administrasi dan pemenuhan syarat seleksi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia Penerimaan Mahasiswa Baru menyatakan bahwa:",
            "teks_keputusan": "DINYATAKAN LULUS / DITERIMA",
            "petunjuk_daftar_ulang": "1. Calon mahasiswa yang dinyatakan lulus wajib melakukan Daftar Ulang melalui portal resmi SPMB pada menu Daftar Ulang.\n2. Selesaikan pembayaran biaya registrasi/UKT menggunakan nomor Virtual Account resmi yang tertera pada invoice tagihan Anda sebelum batas waktu yang ditentukan.\n3. Setelah pembayaran daftar ulang terkonfirmasi lunas, sistem akan menerbitkan Nomor Induk Mahasiswa (NIM) resmi dan akun akademik mahasiswa baru.\n4. Surat keterangan ini sah dan dihasilkan secara otomatis oleh Sistem Informasi Penerimaan Mahasiswa Baru terintegrasi.",
            "kota_penetapan": "Surakarta",
            "nama_penandatangan": "Panitia Seleksi SPMB",
            "jabatan_penandatangan": "Ketua Panitia SPMB / Direktur Admisi",
            "nip_penandatangan": null,
            "catatan_kaki": "Dokumen ini merupakan bukti kelulusan seleksi SPMB yang sah. Keabsahan dokumen dapat diverifikasi langsung melalui database induk kampus terintegrasi.",
            "created_at": "2026-10-01T08:00:00.000000Z",
            "updated_at": "2026-10-01T08:00:00.000000Z",
            "deleted_at": null,
            "jalur_masuk": null,
            "gelombang": null
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "last_page": 1,
        "from": 1,
        "to": 1,
        "filters": {
            "search": null,
            "sort_by": "created_at",
            "sort_order": "desc"
        }
    }
}
```

---

## [POST] /api/spmb/template-surat

Membuat template surat baru di database.

### Request Body

```json
{
    "kode": "SK_LULUS_PRESTASI_2026",
    "nama": "Template SK Kelulusan Jalur Prestasi",
    "jenis_surat": "sk_lulus",
    "module_id": 4,
    "klasifikasi_surat_id": 8,
    "unit_surat_id": 14,
    "jalur_masuk_id": 2,
    "gelombang_id": null,
    "is_active": true,
    "kop_nama_institusi": "UNIVERSITAS INDONUSA",
    "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
    "kop_alamat_kontak": "Sekretariat SPMB Kampus Terpadu • Email: spmb@kampus.ac.id",
    "format_nomor_surat": null,
    "judul_surat": "SURAT KEPUTUSAN KELULUSAN JALUR PRESTASI",
    "teks_pembuka": "Berdasarkan verifikasi portofolio prestasi dan seleksi administrasi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia menetapkan bahwa:",
    "teks_keputusan": "DINYATAKAN LULUS / DITERIMA (BEASISWA PRESTASI)",
    "petunjuk_daftar_ulang": "1. Lengkapi berkas konfirmasi penerimaan beasiswa prestasi di portal SPMB.\n2. Ikuti pembekalan mahasiswa jalur prestasi sesuai jadwal.",
    "kota_penetapan": "Surakarta",
    "nama_penandatangan": "Prof. Dr. Ir. Budi Santoso, M.Kom.",
    "jabatan_penandatangan": "Wakil Rektor I / Ketua Panitia SPMB",
    "nip_penandatangan": "197508152000031002",
    "penandatangan_pegawai_id": 41,
    "catatan_kaki": "SK Kelulusan ini sah dan diterbitkan secara elektronik oleh sistem SPMB kampus terintegrasi."
}
```

> **Tahun akademik pada surat:** placeholder `{tahun_akademik}` berformat `YYYY/YYYY` tanpa Ganjil/Genap dan otomatis berisi tahun akademik aktif di SIAKAD ditambah satu tahun (aktif `2026/2027` → `2027/2028`), karena mahasiswa baru diterima untuk tahun akademik berikutnya. Nilainya berganti otomatis saat tahun akademik aktif berganti; tidak ada pengaturan manual.

> **Lampiran 2 (rincian biaya daftar ulang):** PDF SK yang berhasil (`hasil` = `diterima`) otomatis memuat halaman **Lampiran 2** berisi komponen biaya daftar ulang dari Master Biaya SPMB untuk jalur masuk dan program studi yang diterima, lengkap dengan total. Potongan ikut dicetak dan angkanya sama persis dengan rincian menu Daftar Ulang (`GET /api/spmb/daftar-ulang/{id}/rincian`, satu sumber `SpmbDaftarUlangBiayaService`): diskon gelombang (`potongan_biaya_daftar_ulang`, hanya komponen `berlaku_diskon`), potongan khusus calon, lalu kode diskon. Bila ada potongan, tabel memuat kolom **Biaya**, **Potongan**, dan **Dibayar** serta rincian sumber potongan di bawah nama komponen; bila tidak ada, hanya kolom Biaya. Lampiran tidak dicetak untuk SK `ditolak` atau bila Master Biaya daftar ulang belum dikonfigurasi. Pratinjau templat (`GET /api/spmb/template-surat/{id}/preview`) memakai satu baris contoh netral (nominal 0) yang ditandai sebagai contoh.

> **Tanda tangan digambar:** `tanda_tangan_gambar` (opsional) berisi data-URI PNG (`data:image/png;base64,...`, maks ±300 KB, divalidasi benar-benar PNG; selain itu 422) atau `null` untuk menghapus. Bila tidak dikirim pada `PUT`, nilai lama tetap. `show`/`store`/`update` menyertakan field ini; daftar (`index`) tidak. Gambar dicetak di atas nama penandatangan pada PDF SK/pratinjau. Audit log hanya mencatat `[diubah]`.

> **Penandatangan dari SIMPEG:** `penandatangan_pegawai_id` (opsional, pegawai SIMPEG berstatus `aktif`; selain itu 422) menentukan blok tanda tangan surat. Saat SK diterbitkan, nama bergelar diambil dari pegawai tersebut, **jabatan** dari SIMPEG (jabatan struktural aktif terbaru, lalu jabatan fungsional), dan **NIP/NIDN** (NIP, atau NIDN bila tidak ada NIP). Respons `show`/`store`/`update` menyertakan `penandatangan` (`id`, `nama`, `jabatan`, `nomor_induk`) tanpa data pribadi lain. Kolom teks `nama_penandatangan`, `jabatan_penandatangan`, `nip_penandatangan` hanya cadangan untuk templat lama yang belum memilih pegawai. SK yang sudah terbit tidak berubah.

> **Tanpa nomor SK (`tampilkan_nomor_sk`):** boolean opsional, default `true`. Bila `false`, `POST /api/spmb/pendaftaran/{id}/terbitkan-sk` langsung membuat dan menyimpan PDF (`status` = `diterbitkan`, `nomor_sk` = null) tanpa permohonan ke Arsip, `GET /api/spmb/pendaftaran/{id}/sk-lulus` tidak lagi menunggu persetujuan Arsip, baris `Nomor:` pada PDF tidak dicetak, dan `module_id`/`klasifikasi_surat_id`/`unit_surat_id` tidak wajib. Dipakai selama modul Arsip belum digunakan. Respons `show`/`store`/`update` menyertakan field ini.

> **Penerbitan Arsip wajib:** Template aktif harus merujuk ke modul `spmb`, `klasifikasi_surat_id`, dan `unit_surat_id` dari master. Unit penerbit harus berkode `INDO`. SPMB membuat permohonan; nomor final dan urutannya diterbitkan setelah permohonan disetujui Arsip. Formatnya mengikuti `{nomor_urut}/{kode_klasifikasi}/{kode_unit}/{bulan_romawi}/{tahun}`. `format_nomor_surat` hanya dipertahankan untuk kompatibilitas data lama dan tidak digunakan untuk menerbitkan nomor.

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Template surat berhasil dibuat.",
    "data": {
        "id": 2,
        "kode": "SK_LULUS_PRESTASI_2026",
        "nama": "Template SK Kelulusan Jalur Prestasi",
        "jenis_surat": "sk_lulus",
        "jalur_masuk_id": 2,
        "gelombang_id": null,
        "is_active": true,
        "kop_nama_institusi": "UNIVERSITAS INDONUSA",
        "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
        "kop_alamat_kontak": "Sekretariat SPMB Kampus Terpadu • Email: spmb@kampus.ac.id",
        "format_nomor_surat": null,
        "judul_surat": "SURAT KEPUTUSAN KELULUSAN JALUR PRESTASI",
        "teks_pembuka": "Berdasarkan verifikasi portofolio prestasi dan seleksi administrasi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia menetapkan bahwa:",
        "teks_keputusan": "DINYATAKAN LULUS / DITERIMA (BEASISWA PRESTASI)",
        "petunjuk_daftar_ulang": "1. Lengkapi berkas konfirmasi penerimaan beasiswa prestasi di portal SPMB.\n2. Ikuti pembekalan mahasiswa jalur prestasi sesuai jadwal.",
        "kota_penetapan": "Surakarta",
        "nama_penandatangan": "Prof. Dr. Ir. Budi Santoso, M.Kom.",
        "jabatan_penandatangan": "Wakil Rektor I / Ketua Panitia SPMB",
        "nip_penandatangan": "197508152000031002",
        "penandatangan_pegawai_id": 41,
        "penandatangan": { "id": 41, "nama": "Prof. Dr. Ir. Budi Santoso, M.Kom.", "jabatan": "Wakil Rektor I", "nomor_induk": "197508152000031002" },
        "catatan_kaki": "SK Kelulusan ini sah dan diterbitkan secara elektronik oleh sistem SPMB kampus terintegrasi.",
        "created_at": "2026-10-01T09:00:00.000000Z",
        "updated_at": "2026-10-01T09:00:00.000000Z"
    }
}
```

---

## [GET] /api/spmb/template-surat/{id}

Mendapatkan rincian data template surat beserta relasi jalur masuk dan gelombang penerimaan.

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Detail template surat berhasil diambil.",
    "data": {
        "id": 1,
        "kode": "SK_LULUS_DEFAULT",
        "nama": "Template Standar SK Kelulusan SPMB",
        "jenis_surat": "sk_lulus",
        "jalur_masuk_id": null,
        "gelombang_id": null,
        "is_active": true,
        "kop_nama_institusi": "UNIVERSITAS INDONUSA",
        "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
        "kop_alamat_kontak": "Sekretariat SPMB Kampus Terpadu • Email: spmb@kampus.ac.id • Website: spmb.kampus.ac.id\nTahun Akademik {tahun_akademik}",
        "format_nomor_surat": null,
        "judul_surat": "SURAT KETERANGAN TANDA LULUS SELEKSI",
        "teks_pembuka": "Berdasarkan hasil evaluasi verifikasi kelengkapan berkas administrasi dan pemenuhan syarat seleksi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia Penerimaan Mahasiswa Baru menyatakan bahwa:",
        "teks_keputusan": "DINYATAKAN LULUS / DITERIMA",
        "petunjuk_daftar_ulang": "1. Calon mahasiswa yang dinyatakan lulus wajib melakukan Daftar Ulang melalui portal resmi SPMB pada menu Daftar Ulang.\n2. Selesaikan pembayaran biaya registrasi/UKT menggunakan nomor Virtual Account resmi yang tertera pada invoice tagihan Anda sebelum batas waktu yang ditentukan.\n3. Setelah pembayaran daftar ulang terkonfirmasi lunas, sistem akan menerbitkan Nomor Induk Mahasiswa (NIM) resmi dan akun akademik mahasiswa baru.\n4. Surat keterangan ini sah dan dihasilkan secara otomatis oleh Sistem Informasi Penerimaan Mahasiswa Baru terintegrasi.",
        "kota_penetapan": "Surakarta",
        "nama_penandatangan": "Panitia Seleksi SPMB",
        "jabatan_penandatangan": "Ketua Panitia SPMB / Direktur Admisi",
        "nip_penandatangan": null,
        "catatan_kaki": "Dokumen ini merupakan bukti kelulusan seleksi SPMB yang sah. Keabsahan dokumen dapat diverifikasi langsung melalui database induk kampus terintegrasi.",
        "created_at": "2026-10-01T08:00:00.000000Z",
        "updated_at": "2026-10-01T08:00:00.000000Z",
        "deleted_at": null,
        "jalur_masuk": null,
        "gelombang": null
    }
}
```

---

## [PUT] /api/spmb/template-surat/{id}

Memperbarui data konfigurasi template surat yang sudah ada.

### Request Body

```json
{
    "kode": "SK_LULUS_DEFAULT",
    "nama": "Template Standar SK Kelulusan SPMB (Revisi 2026)",
    "jenis_surat": "sk_lulus",
    "module_id": 4,
    "klasifikasi_surat_id": 8,
    "unit_surat_id": 14,
    "jalur_masuk_id": null,
    "gelombang_id": null,
    "is_active": true,
    "kop_nama_institusi": "UNIVERSITAS INDONUSA SURAKARTA",
    "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
    "kop_alamat_kontak": "Sekretariat SPMB • Gedung Rektorat Lt. 1 • Email: admisi@indonusa.ac.id",
    "format_nomor_surat": null,
    "judul_surat": "SURAT KETERANGAN TANDA LULUS SELEKSI MAHASISWA BARU",
    "teks_pembuka": "Berdasarkan hasil evaluasi verifikasi kelengkapan berkas administrasi dan pemenuhan syarat seleksi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia SPMB menyatakan bahwa:",
    "teks_keputusan": "DINYATAKAN LULUS / DITERIMA",
    "petunjuk_daftar_ulang": "1. Akses menu Daftar Ulang pada portal SPMB.\n2. Bayar UKT sebelum batas tanggal yang ditentukan.",
    "kota_penetapan": "Surakarta",
    "nama_penandatangan": "Dr. Ir. H. Ahmad Fauzi, M.T.",
    "jabatan_penandatangan": "Ketua Panitia SPMB",
    "nip_penandatangan": "198001012005011003",
    "penandatangan_pegawai_id": 41,
    "catatan_kaki": "Dokumen ini sah dan diterbitkan secara digital oleh Sistem Informasi SPMB."
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Template surat berhasil diperbarui.",
    "data": {
        "id": 1,
        "kode": "SK_LULUS_DEFAULT",
        "nama": "Template Standar SK Kelulusan SPMB (Revisi 2026)",
        "jenis_surat": "sk_lulus",
        "jalur_masuk_id": null,
        "gelombang_id": null,
        "is_active": true,
        "kop_nama_institusi": "UNIVERSITAS INDONUSA SURAKARTA",
        "kop_nama_sub": "PANITIA PENERIMAAN MAHASISWA BARU (SPMB)",
        "kop_alamat_kontak": "Sekretariat SPMB • Gedung Rektorat Lt. 1 • Email: admisi@indonusa.ac.id",
        "format_nomor_surat": null,
        "judul_surat": "SURAT KETERANGAN TANDA LULUS SELEKSI MAHASISWA BARU",
        "teks_pembuka": "Berdasarkan hasil evaluasi verifikasi kelengkapan berkas administrasi dan pemenuhan syarat seleksi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia SPMB menyatakan bahwa:",
        "teks_keputusan": "DINYATAKAN LULUS / DITERIMA",
        "petunjuk_daftar_ulang": "1. Akses menu Daftar Ulang pada portal SPMB.\n2. Bayar UKT sebelum batas tanggal yang ditentukan.",
        "kota_penetapan": "Surakarta",
        "nama_penandatangan": "Dr. Ir. H. Ahmad Fauzi, M.T.",
        "jabatan_penandatangan": "Ketua Panitia SPMB",
        "nip_penandatangan": "198001012005011003",
        "catatan_kaki": "Dokumen ini sah dan diterbitkan secara digital oleh Sistem Informasi SPMB.",
        "created_at": "2026-10-01T08:00:00.000000Z",
        "updated_at": "2026-10-01T09:15:00.000000Z"
    }
}
```

---

## [DELETE] /api/spmb/template-surat/{id}

Menghapus template surat secara soft delete.

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Template surat berhasil dihapus.",
    "data": null
}
```

---

## [GET] /api/spmb/template-surat/{id}/preview

Melakukan rendering dan pratinjau langsung template surat ke dalam stream dokumen PDF utuh (A4 portrait) menggunakan data simulasi (mock candidate).

### Response Sukses

**200 OK**
- **Content-Type**: `application/pdf`
- **Content-Disposition**: `inline; filename="Preview-Template-SK_LULUS_DEFAULT.pdf"`
- **Body**: Binary PDF stream dokumen SK Tanda Lulus.

---

## [GET] /api/spmb/template-surat-arsip-opsi

> Mengambil opsi referensi untuk konfigurasi penomoran SK: modul pemohon yang sesuai konteks SPMB, klasifikasi aktif, dan daftar unit aktif dari master Arsip. Saat mengonfigurasi template penerbitan SK SPMB, admin memilih record unit `INDO`. Endpoint ini disediakan agar admin SPMB (permission `spmb.manage`) dapat mengisi referensi tanpa memerlukan permission pengelolaan master Arsip.

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Opsi master Arsip berhasil diambil.",
    "data": {
        "modules": [
            { "id": 7, "name": "SPMB (Penerimaan Mahasiswa)", "code": "spmb" }
        ],
        "klasifikasi": [
            { "id": 8, "kode": "DVIII", "nama": "Surat Keterangan", "kategori": "klasifikasi" }
        ],
        "unit": [
            { "id": 14, "kode": "INDO", "nama": "Universitas Indonusa", "kategori": "unit" }
        ],
        "kop_surat": null
    }
}
```

### Response Error

**403 Forbidden**
```json
{ "status": "error", "message": "Akses ditolak." }
```

---

## [GET] /api/spmb/template-surat-pegawai-opsi

> Pegawai SIMPEG berstatus `aktif` untuk dropdown penandatangan surat. Hanya ringkasan penandatangan yang dikembalikan (tanpa NIK, rekening, atau data pribadi lain).

### Request Headers

| Header | Nilai |
|---|---|
| `Authorization` | `Bearer {token}` |
| `Accept` | `application/json` |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama, NIP, atau NIDN (maks. 100 karakter) |
| `per_page` | integer | ❌ | 20 | 1–100 (lebih dari 100 dipotong ke 100); respons memuat `meta.total`, `meta.per_page`, `meta.terpotong` |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Opsi pegawai penandatangan berhasil diambil.",
    "data": [
        { "id": 41, "nama": "Dr. Budi Santoso, M.Kom.", "jabatan": "Direktur", "nomor_induk": "198501012010121001" },
        { "id": 57, "nama": "Citra Dewi", "jabatan": "Lektor", "nomor_induk": "0611108801" }
    ],
    "meta": { "total": 2, "per_page": 20, "terpotong": false }
}
```

### Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```

**403 Forbidden**
```json
{ "status": "error", "message": "Akses ditolak." }
```

> Endpoint ini tidak mengembalikan 400/404 (daftar kosong tetap 200 dengan `data: []`).

**422 Unprocessable Entity**
```json
{ "status": "error", "message": "The per page field must be at least 1.", "errors": { "per_page": ["The per page field must be at least 1."] } }
```

---

## Catatan Soft Delete
Model `TemplateSuratSpmb` menggunakan trait `SoftDeletes`. Menghapus template surat tidak akan menghapus baris dari database secara fisik melainkan mengisi kolom `deleted_at`. Template yang di-soft-delete tidak akan digunakan lagi oleh generator SK pendaftaran.
