# PegawaiController

> **Modul**: SIMPEG (Sistem Informasi Kepegawaian)  
> **Base URL**: `/api/simpeg/pegawai`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-09-14  
> **Diperbarui**: 2026-12-24  

Controller ini mengelola master data pegawai di lingkungan universitas/institusi, mencakup pendaftaran pegawai baru, penetapan multi-role jenis pegawai (`core_roles`), pembuatan akun login SSO otomatis (`core_users`), pengunduhan template import berkas, import pegawai massal via CSV/Excel, manajemen biometrik presensi, serta clearance inventaris aset dinas (SINAPRA).

---

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/simpeg/pegawai/roles` | Daftar opsi role aktif SSO untuk jenis pegawai | ✅ |
| GET | `/api/simpeg/pegawai/program-studi` | Daftar opsi program studi aktif (homebase dosen) | ✅ |
| GET | `/api/simpeg/pegawai/template` | Mengunduh template file CSV impor pegawai | ✅ |
| POST | `/api/simpeg/pegawai/import` | Mengimpor berkas data pegawai massal (.csv, .xlsx) | ✅ |
| GET | `/api/simpeg/pegawai/export` | Mengekspor data pegawai terfilter dengan kolom kustom (.xlsx) | ✅ |
| GET | `/api/simpeg/pegawai/me` | Profil data pegawai dari user yang sedang login | ✅ |
| GET | `/api/simpeg/pegawai` | Daftar data pegawai (dengan pagination & filter) | ✅ |
| POST | `/api/simpeg/pegawai` | Tambah data pegawai baru (multi-role SSO & shift) | ✅ |
| GET | `/api/simpeg/pegawai/{id}` | Detail profil lengkap pegawai (roles, unit, shift, aset) | ✅ |
| PUT | `/api/simpeg/pegawai/{id}` | Memperbarui data pegawai & validasi clearance aset | ✅ |
| DELETE | `/api/simpeg/pegawai/{id}` | Menghapus data pegawai (validasi clearance aset) | ✅ |
| POST | `/api/simpeg/pegawai/{id}/reset-face` | Mereset data biometrik wajah pegawai | ✅ |
| GET | `/api/simpeg/pegawai/{id}/clearance` | Status clearance aset dinas dan peminjaman fasilitas | ✅ |

---

## GET /api/simpeg/pegawai/roles

> Mengambil daftar seluruh role aktif dari SSO (`core_roles`) untuk digunakan sebagai opsi dinamis pilihan jenis pegawai / peran sistem.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Daftar role berhasil diambil",
  "data": [
    {
      "id": 5,
      "name": "Dosen Pengajar",
      "slug": "dosen",
      "description": "Tenaga pendidik akademik"
    },
    {
      "id": 6,
      "name": "Tenaga Kependidikan",
      "slug": "tendik",
      "description": "Staf administrasi dan operasional"
    }
  ]
}
```

### Response Error (401 Unauthorized)
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

---

## GET /api/simpeg/pegawai/program-studi

> Mengambil daftar seluruh program studi aktif (`siakad_program_studi`) untuk pilihan homebase dosen pada form edit pegawai. Memerlukan hak akses `simpeg.pegawai.read`, `simpeg.pegawai.update`, `simpeg.pegawai.manage`, atau admin.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### Query Parameters
| Parameter | Tipe | Default | Wajib | Keterangan |
|---|---|---|---|---|
| `search` | string | - | ❌ | Pencarian berdasarkan nama, kode prodi, atau jenjang |

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Daftar program studi aktif berhasil diambil.",
  "data": [
    {
      "id": 4,
      "kode_prodi": "TI",
      "nama": "Teknik Informatika",
      "jenjang": "D4"
    }
  ]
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
  "message": "Anda tidak memiliki hak akses (permission) untuk mengakses daftar program studi."
}
```

---

## GET /api/simpeg/pegawai/template

> Mengunduh berkas template impor data pegawai secara massal. Mendukung format Excel XLSX resmi (default) lengkap dengan Data Validation (dropdown) dinamis dari tabel master aktif (Unit Kerja, Jabatan Struktural, JAD Dosen, Shift Kerja Presensi, Lokasi Presensi, Jenis Kelamin, Agama, Jenis Pegawai, Status Kepegawaian) atau format CSV.

### Headers
```http
Authorization: Bearer <token>
```

### Query Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `format` | string | ❌ | Pilihan format file: `xlsx` (default, dilengkapi dropdown master dinamis) atau `csv`. |

### Response (Default: XLSX)
- Header: `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`
- Header: `Content-Disposition: attachment; filename="template_import_pegawai.xlsx"`
- Body: Berkas Excel biner (.xlsx) dengan 2 Sheet:
  1. `Template Impor Pegawai`: Memuat 25 kolom terstandarisasi dengan data validation dropdown.
  2. `Referensi Data Master`: Memuat daftar pilihan aktif dari entitas database master.

### Response (format=csv)
- Header: `Content-Type: text/csv; charset=UTF-8`
- Header: `Content-Disposition: attachment; filename="template_import_pegawai.csv"`
- Body: Berkas CSV mentah (UTF-8 BOM) dengan kolom:
  `nidn,nuptk,nip,nik,gelar_depan,nama_lengkap,gelar_belakang,jenis_kelamin,tempat_lahir,tanggal_lahir,agama,email,telepon,alamat,jenis_pegawai,status_kepegawaian,unit_kerja,jabatan,jabatan_fungsional,shift_kerja,lokasi_presensi,tanggal_masuk,nama_bank,nomor_rekening,nama_rekening`

---

## POST /api/simpeg/pegawai/import

> Mengunggah dan memproses data pegawai secara massal dari berkas XLSX atau CSV, otomatis memetakan ke entitas master dan membuat akun login SSO (`core_users`) ber-password default `indonusa`.

### Headers
```http
Authorization: Bearer <token>
Content-Type: multipart/form-data
```

### Request Body (Form Data)
| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `file` | file | ✅ | Berkas `.xlsx`, `.xls`, `.csv`, atau `.txt` (Maksimal 10 MB) |

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Proses impor selesai: 2 berhasil, 0 gagal.",
  "data": {
    "total": 2,
    "success": 2,
    "failed": 0,
    "errors": [],
    "data": [
      {
        "id": 12,
        "nama": "Dr. Ahmad Fadhil, M.Kom.",
        "nip": "198501152010121001",
        "email": "ahmad.fadhil@campus.ac.id",
        "username": "198501152010121001"
      }
    ]
  }
}
```

### Response Error (422 Unprocessable Content)
```json
{
  "status": "error",
  "message": "Berkas yang diunggah tidak valid atau kolom wajib tidak lengkap.",
  "errors": {
    "file": ["Format berkas tidak didukung. Harap unggah berkas .csv atau .xlsx."]
  }
}
```

---

## GET /api/simpeg/pegawai/export

> Mengekspor data direktori pegawai (dosen & tendik) ke berkas Excel (`.xlsx`) dengan format terstruktur rapi. Mendukung filter data aktif (pencarian, unit kerja, jenis pegawai, shift, status kepegawaian, pengurutan) serta pemilihan kolom kustom yang dicentang oleh administrator (termasuk kolom `username` akun login SSO).

### Headers
```http
Authorization: Bearer <token>
Accept: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json
```

### Query Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `search` | string | ❌ | Kata kunci pencarian (nama, NIP, NIDN, NUPTK, NIK) |
| `unit_kerja_id` | integer | ❌ | Filter ID Unit Kerja / Homebase (`exists:simpeg_unit_kerja,id`) |
| `jenis_pegawai` | string | ❌ | Filter jenis pegawai / slug peran (`dosen`, `tendik`, dll.) |
| `role_id` | integer | ❌ | Filter ID Role SSO (`exists:core_roles,id`) |
| `status` | string | ❌ | Filter status keaktifan (`aktif`, `non_aktif`, `pensiun`, `meninggal`) |
| `shift_template_id` | integer | ❌ | Filter ID template shift presensi kerja (`exists:simpeg_shift_templates,id`) |
| `order_by` | string | ❌ | Kolom pengurutan data (`nama_lengkap`, `nip`, `nidn`, `created_at`, `tanggal_masuk`) |
| `order_dir` | string | ❌ | Arah pengurutan (`asc` atau `desc`) |
| `columns` | array/string | ❌ | Daftar kolom yang dipilih untuk diekspor (array `columns[]=username&columns[]=nip` atau string dipisahkan koma `username,nip`). Jika dikosongkan, seluruh kolom standar akan diekspor |

### Kolom Ekspor yang Tersedia (`columns`)
- `username`: Username Akun Login SSO (`core_users.username`)
- `nip`: Nomor Induk Pegawai
- `nidn`: Nomor Induk Dosen Nasional
- `nuptk`: Nomor Unik Pendidik dan Tenaga Kependidikan
- `nik`: Nomor Induk Kependudukan (KTP)
- `nama_lengkap`: Nama Lengkap (tanpa gelar)
- `gelar_depan`: Gelar Depan (mis. Dr., Ir.)
- `gelar_belakang`: Gelar Belakang (mis. M.Kom., Ph.D.)
- `nama_dan_gelar`: Nama Lengkap beserta Gelar
- `jenis_kelamin`: Jenis Kelamin (Laki-laki / Perempuan)
- `tempat_lahir`: Tempat Lahir
- `tanggal_lahir`: Tanggal Lahir (DD/MM/YYYY)
- `agama`: Agama
- `email`: Alamat Email Akun / Pegawai
- `telepon`: Nomor Telepon / HP
- `alamat`: Alamat Domisili
- `jenis_pegawai`: Jenis Pegawai / Peran SSO
- `status_kepegawaian`: Status Kepegawaian (Tetap Yayasan, Kontrak, PNS, dll.)
- `status`: Status Keaktifan (Aktif, Non-Aktif, Pensiun, Meninggal)
- `unit_kerja`: Unit Kerja / Fakultas / Program Studi
- `jabatan`: Jabatan Struktural Aktif
- `jabatan_fungsional`: Jabatan Akademik Dosen (JAD)
- `shift_kerja`: Shift Kerja Presensi
- `lokasi_presensi`: Lokasi Kantor Presensi
- `tanggal_masuk`: Tanggal Masuk / TMT Pegawai
- `nama_bank`: Nama Bank Rekening
- `nomor_rekening`: Nomor Rekening Bank
- `nama_rekening`: Atas Nama Pemilik Rekening

### Response Success (200 OK)
- **Content-Type**: `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`
- **Content-Disposition**: `attachment; filename="data_pegawai_simpeg_YYYYMMDD_HHmmss.xlsx"`
- **Body**: Binary Stream data spreadsheet Excel (.xlsx)

### Response Error (401 Unauthorized)
```json
{
  "message": "Unauthenticated."
}
```

### Response Error (403 Forbidden)
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses (permission) untuk mengekspor Data Pegawai."
}
```

### Response Error (422 Unprocessable Content)
```json
{
  "message": "The columns.0 field is invalid.",
  "errors": {
    "columns.0": [
      "The selected columns.0 is invalid."
    ],
    "unit_kerja_id": [
      "The selected unit kerja id is invalid."
    ]
  }
}
```

---

## GET /api/simpeg/pegawai/me

> Mengambil data profil pegawai milik pengguna yang sedang terautentikasi (login).

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Profil pegawai berhasil diambil",
  "data": {
    "id": 1,
    "user_id": 2,
    "unit_kerja_id": 3,
    "nip": "199208152020011002",
    "nidn": "0415018501",
    "nuptk": "3560763664230001",
    "nik": "3271012345670001",
    "nama_lengkap": "Wasis Utama",
    "gelar_depan": "Dr.",
    "gelar_belakang": "M.T.",
    "nama_gelar": "Dr. Wasis Utama, M.T.",
    "jenis_kelamin": "L",
    "status_kepegawaian": "tetap_yayasan",
    "status": "aktif",
    "tanggal_masuk": "2020-01-02",
    "shift_template_id": 1,
    "telepon": "081234567890",
    "alamat": "Jl. Merdeka No. 45, Bandung"
  }
}
```

---

## GET /api/simpeg/pegawai

> Mengambil daftar pegawai dengan dukungan pencarian teks, whitelist sorting, dan server-side pagination.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### Query Params
| Parameter | Tipe | Default | Wajib | Keterangan |
|---|---|---|---|---|
| `search` | string | - | ❌ | Pencarian pada kolom nama, nip, nidn, nuptk, atau nik |
| `sort_by` | string | `created_at` | ❌ | Kolom pengurutan (whitelist: `created_at`, `updated_at`, `nama_lengkap`, `nip`) |
| `sort_order` | string | `desc` | ❌ | Arah pengurutan: `asc` atau `desc` |
| `page` | integer | `1` | ❌ | Halaman data yang dituju |
| `per_page` | integer | `15` | ❌ | Jumlah data per halaman (default 15, maks 100) |
| `unit_kerja_id` | integer | - | ❌ | Filter berdasarkan ID unit kerja |
| `role_id` | integer | - | ❌ | Filter berdasarkan ID role SSO |
| `jenis_pegawai` | string | - | ❌ | Filter jenis pegawai (`dosen`, `tendik`, atau slug/nama role) |
| `status_kepegawaian` | string | - | ❌ | Filter status kepegawaian (`tetap_yayasan`, `pns`, `non_pns`, `kontrak`, `dosen_luar`, `magang`) |
| `status` | string | - | ❌ | Filter status keaktifan (`aktif`, `non_aktif`, `pensiun`) |
| `shift_template_id` | integer | - | ❌ | Filter berdasarkan penugasan shift kerja |

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Data retrieved successfully",
  "data": [
    {
      "id": 1,
      "user_id": 2,
      "unit_kerja_id": 3,
      "shift_template_id": 1,
      "nip": "199001012022011001",
      "nidn": "0415018501",
      "nuptk": "3560763664230001",
      "nik": "3271012345670001",
      "nama_lengkap": "Wasis Utama",
      "gelar_depan": "Dr.",
      "gelar_belakang": "M.Kom.",
      "nama_gelar": "Dr. Wasis Utama, M.Kom.",
      "jenis_kelamin": "L",
      "status_kepegawaian": "tetap_yayasan",
      "tanggal_masuk": "2024-01-15",
      "status": "aktif",
      "telepon": "081234567890",
      "alamat": "Jl. Pendidikan No. 45, Bandung",
      "created_at": "2026-09-22T22:15:00.000000Z",
      "updated_at": "2026-09-22T22:15:00.000000Z"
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
    "search": "",
    "sort_by": "created_at",
    "sort_order": "desc"
  }
}
```

### Response Error (403 Forbidden)
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses (permission) untuk melihat Data Pegawai."
}
```

---

## POST /api/simpeg/pegawai

> Menambahkan pegawai baru ke SIMPEG, mengaitkan jenis pegawai (role SSO), dan otomatis membuatkan akun login SSO jika belum tersedia.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

### Request Body
```json
{
  "nama_lengkap": "Wasis Utama",
  "gelar_depan": "Dr.",
  "gelar_belakang": "M.Kom.",
  "nip": "199001012022011001",
  "nidn": "0415018501",
  "nuptk": "3560763664230001",
  "nik": "3271012345670001",
  "email": "wasis.utama@campus.ac.id",
  "tanggal_masuk": "2024-01-15",
  "shift_template_id": 1,
  "unit_kerja_id": 2,
  "jabatan_fungsional_id": 2,
  "role_ids": [5],
  "status_kepegawaian": "tetap_yayasan",
  "status": "aktif",
  "jenis_kelamin": "L",
  "tempat_lahir": "Bandung",
  "tanggal_lahir": "1990-01-01",
  "telepon": "081234567890",
  "alamat": "Jl. Pendidikan No. 45, Bandung"
}
```

### Response Success (201 Created)
```json
{
  "status": "success",
  "message": "Data Pegawai berhasil ditambahkan.",
  "data": {
    "id": 15,
    "user_id": 35,
    "unit_kerja_id": 2,
    "shift_template_id": 1,
    "nip": "199001012022011001",
    "nidn": "0415018501",
    "nuptk": "3560763664230001",
    "nik": "3271012345670001",
    "nama_lengkap": "Wasis Utama",
    "gelar_depan": "Dr.",
    "gelar_belakang": "M.Kom.",
    "nama_gelar": "Dr. Wasis Utama, M.Kom.",
    "jenis_kelamin": "L",
    "status_kepegawaian": "tetap_yayasan",
    "tanggal_masuk": "2024-01-15",
    "status": "aktif",
    "telepon": "081234567890",
    "alamat": "Jl. Pendidikan No. 45, Bandung",
    "created_at": "2026-09-22T22:15:00.000000Z",
    "updated_at": "2026-09-22T22:15:00.000000Z"
  }
}
```

### Response Error (422 Unprocessable Content)
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "nip": ["NIP wajib diisi."],
    "nidn": ["NIDN wajib diisi."],
    "nuptk": ["NUPTK wajib diisi."],
    "tanggal_masuk": ["Tanggal masuk wajib diisi."],
    "shift_template_id": ["Shift Kerja (Jadwal Presensi) wajib dipilih."]
  }
}
```

### Response Error (403 Forbidden)
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses (permission) untuk menambah Data Pegawai."
}
```

---

## GET /api/simpeg/pegawai/{id}

> Mengambil detail profil lengkap pegawai berdasarkan ID entitas.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### URL Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id` | integer | ✅ | ID entitas pegawai (`simpeg_pegawai.id`) |

### Response Success (200 OK)
```json
{
  "status": "success",
  "data": {
    "id": 1,
    "user_id": 2,
    "unit_kerja_id": 3,
    "nip": "199001012022011001",
    "nidn": "0415018501",
    "nuptk": "3560763664230001",
    "nik": "3271012345670001",
    "nama_lengkap": "Wasis Utama",
    "gelar_depan": "Dr.",
    "gelar_belakang": "M.Kom.",
    "nama_gelar": "Dr. Wasis Utama, M.Kom.",
    "jenis_kelamin": "L",
    "status_kepegawaian": "tetap_yayasan",
    "status": "aktif",
    "tanggal_masuk": "2024-01-15",
    "shift_template_id": 1,
    "unit_kerja": {
      "id": 3,
      "kode": "FTI",
      "nama": "Fakultas Teknologi Informasi"
    },
    "shift_template": {
      "id": 1,
      "name": "Shift Reguler Kampus"
    }
  }
}
```

### Response Error (404 Not Found)
```json
{
  "status": "error",
  "message": "Pegawai tidak ditemukan."
}
```

---

## PUT /api/simpeg/pegawai/{id}

> Memperbarui data pegawai di SIMPEG beserta perubahan gelar, tanggal masuk, homebase program studi dosen (`program_studi_id` tersinkron ke `siakad_dosen`), penugasan shift kerja, dan sinkronisasi role SSO. Pegawai non-admin pada pembaruan mandiri dapat mengubah nama lengkap (wajib huruf KAPITAL semua), gelar depan/belakang, tanggal masuk, program studi (untuk dosen), kontak, rekening bank, dan biodata pribadi dasar.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

### URL Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id` | integer | ✅ | ID entitas pegawai (`simpeg_pegawai.id`) |

### Request Body
```json
{
  "nama_lengkap": "Wasis Utama",
  "gelar_depan": "Dr.",
  "gelar_belakang": "M.Kom.",
  "nip": "199001012022011001",
  "nidn": "0415018501",
  "nuptk": "3560763664230001",
  "tanggal_masuk": "2024-01-15",
  "shift_template_id": 1,
  "unit_kerja_id": 2,
  "program_studi_id": 4,
  "jabatan_fungsional_id": 2,
  "role_ids": [5],
  "status_kepegawaian": "tetap_yayasan",
  "status": "aktif",
  "jenis_kelamin": "L"
}
```

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Data Pegawai berhasil diperbarui.",
  "data": {
    "id": 15,
    "nama_lengkap": "Wasis Utama",
    "gelar_depan": "Dr.",
    "gelar_belakang": "M.Kom.",
    "nama_gelar": "Dr. Wasis Utama, M.Kom.",
    "nip": "199001012022011001",
    "nidn": "0415018501",
    "nuptk": "3560763664230001",
    "tanggal_masuk": "2024-01-15",
    "shift_template_id": 1,
    "status": "aktif",
    "updated_at": "2026-09-22T22:16:00.000000Z"
  }
}
```

### Response Error (404 Not Found)
```json
{
  "status": "error",
  "message": "Pegawai tidak ditemukan."
}
```

---

## DELETE /api/simpeg/pegawai/{id}

> Menghapus data pegawai secara permanen (*hard delete*) beserta pembersihan relasi turunan agar NIP, NIK, NIDN, dan NUPTK dapat langsung digunakan atau diimpor ulang. Sebelum penghapusan dieksekusi, sistem memvalidasi clearance inventaris SINAPRA dan menonaktifkan relasi dosen SIAKAD (`siakad_dosen`) jika ada.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### URL Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id` | integer | ✅ | ID entitas pegawai (`simpeg_pegawai.id`) |

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Data Pegawai berhasil dihapus."
}
```

### Response Error (401 Unauthorized)
```json
{
  "status": "error",
  "message": "Token tidak valid atau sesi telah berakhir."
}
```

### Response Error (403 Forbidden)
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses (permission) untuk menghapus Data Pegawai."
}
```

### Response Error (404 Not Found)
```json
{
  "status": "error",
  "message": "Pegawai tidak ditemukan."
}
```

### Response Error (422 Unprocessable Content)
```json
{
  "status": "error",
  "message": "Tidak dapat menghapus pegawai karena pegawai masih memegang 1 aset dinas. Selesaikan clearance inventaris di SINAPRA terlebih dahulu.",
  "errors": {
    "pegawai": [
      "Tidak dapat menghapus pegawai karena pegawai masih memegang 1 aset dinas. Selesaikan clearance inventaris di SINAPRA terlebih dahulu."
    ]
  }
}
```

---

## POST /api/simpeg/pegawai/{id}/reset-face

> Mereset data biometrik wajah pegawai (`face_embedding`, `face_embeddings` multi-pose, dan `face_enrolled_at`). Digunakan oleh Admin/HR ketika pegawai berganti perangkat atau gagal mengenali wajah sehingga perlu melakukan enrollment biometrik wajah ulang melalui aplikasi mobile presensi. Dapat dipicu dari halaman Detail Pegawai maupun shortcut "Reset Wajah Terdaftar" di modul Presensi (log realtime & detail log).

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### URL Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id` | integer | ✅ | ID entitas pegawai (`simpeg_pegawai.id`) |

### Response Success (200 OK)
```json
{
  "status": "success",
  "message": "Data biometrik wajah pegawai berhasil direset. Pegawai dapat mendaftarkan ulang wajahnya via aplikasi mobile presensi.",
  "data": {
    "id": 1,
    "nama_lengkap": "Dr. Wasis Utama, M.T.",
    "is_face_enrolled": false,
    "face_enrolled_at": null
  }
}
```

### Response Error (404 Not Found)
```json
{
  "status": "error",
  "message": "Pegawai tidak ditemukan."
}
```

---

## GET /api/simpeg/pegawai/{id}/clearance

> Mengambil status verifikasi clearance inventaris aset dinas dan peminjaman fasilitas pegawai dari modul SINAPRA. Digunakan untuk memeriksa apakah pegawai bebas dari tanggungan aset sebelum proses pengunduran diri (resign), pemutusan hubungan kerja, atau masa pensiun.

### Headers
```http
Authorization: Bearer <token>
Accept: application/json
```

### URL Parameters
| Parameter | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id` | integer | ✅ | ID entitas pegawai (`simpeg_pegawai.id`) |

### Response Success (200 OK)
```json
{
  "status": "success",
  "data": {
    "is_cleared": true,
    "aset_dipegang_count": 0,
    "peminjaman_aktif_count": 0,
    "aset_dipegang": [],
    "peminjaman_aktif": []
  }
}
```

### Response Error (403 Forbidden)
```json
{
  "status": "error",
  "message": "Akses Ditolak: Anda tidak memiliki hak akses untuk melihat status clearance pegawai ini."
}
```

### Response Error (404 Not Found)
```json
{
  "status": "error",
  "message": "Pegawai tidak ditemukan."
}
```

---

## Catatan Keamanan & Sistem
1. **Penerapan Hard-Delete & Pembersihan Arsip Impor**: Endpoint `DELETE /api/simpeg/pegawai/{id}` menghapus record pegawai secara permanen (`forceDelete()`) setelah memvalidasi clearance inventaris SINAPRA, menonaktifkan relasi `siakad_dosen` (jika dosen), dan membersihkan akun SSO standalone yang tidak terpakai agar NIP/NIK/NIDN/NUPTK dapat langsung didaftarkan atau diimpor ulang. Proses impor massal juga otomatis membersihkan arsip *soft-deleted* lama yang memiliki bentrok identitas unik tersebut.
2. **Proteksi Password Akun SSO**: Password default (`indonusa`) yang di-generate untuk akun login SSO (`core_users`) disimpan dalam bentuk hash terenkripsi Bcrypt dan **TIDAK PERNAH dikembalikan** pada respons JSON endpoint API manapun demi privasi dan keamanan sistem.
3. **Validasi Clearance Aset SINAPRA**: Setiap percobaan mengubah status kepegawaian menjadi `keluar`, `pensiun`, atau `berhenti`, serta tindakan penghapusan data pegawai (`DELETE`), secara otomatis divalidasi oleh sistem. Jika pegawai masih memegang aset dinas aktif atau memiliki pinjaman fasilitas yang belum dikembalikan, sistem akan memblokir aksi tersebut dengan HTTP 422 Unprocessable Entity.
4. **Restriksi Role & Akun Khusus**: Akun dengan peran Super Administrator (`superadmin`) atau role yang masuk dalam konfigurasi Restriksi Role SSO (`restricted_role_ids`) secara otomatis dikecualikan dari daftar pegawai (`GET /api/simpeg/pegawai`), daftar pilihan role SIMPEG (`GET /api/simpeg/pegawai/roles`), dan dicegah pembuatan otomatis record kepegawaian pada `GET /api/simpeg/pegawai/me`.

