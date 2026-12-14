# UsulanJafungController

> **Modul**: SIMPEG / **Base URL**: /api/simpeg/usulan-jafung / **Autentikasi**: Bearer Token (Sanctum) / **Dibuat/Diperbarui**: 2026-12-14

Modul ini mengelola pencatatan data dan berkas SK penetapan Jabatan Fungsional Akademik Dosen (JAD & KUM), angka kredit, berkas fisik SK hasil penetapan, catatan/nomor SK, serta penghapusan data. Pengguna dengan akses pengelola/admin (`isAdmin`, `admin_simpeg`, `operator_sdm`, atau permission `simpeg.usulan_jafung.verify` / `simpeg.usulan_jafung.manage` / `simpeg.usulan_jafung.update` / `simpeg.pegawai.manage`) dapat mengelola dan menginputkan JAD untuk dosen lain sesuai `pegawai_id` target; dosen non-admin tetap dibatasi pada data miliknya sendiri.

---

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/simpeg/usulan-jafung` | Daftar data penetapan JAD dosen | ✅ Bearer |
| GET | `/api/simpeg/usulan-jafung/{id}` | Detail data penetapan JAD | ✅ Bearer |
| POST | `/api/simpeg/usulan-jafung` | Unggah & simpan data penetapan JAD dan SK baru | ✅ Bearer |
| PUT | `/api/simpeg/usulan-jafung/{id}` | Perbarui data penetapan JAD | ✅ Bearer |
| DELETE | `/api/simpeg/usulan-jafung/{id}` | Hapus data penetapan JAD (soft delete) | ✅ Bearer |

---

## 1. GET /api/simpeg/usulan-jafung

> Mengambil daftar data penetapan JAD dengan filtering dan pagination.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nomor SK, nama pegawai, NIP, NIDN, catatan reviewer |
| `status_usulan` | string | ❌ | — | Filter status: `disetujui`, `submitted`, `ditolak` |
| `jafung_tujuan_id` | integer | ❌ | — | Filter ID jabatan fungsional tujuan |
| `pegawai_id` | integer | ❌ | — | Filter ID pegawai tertentu |
| `sort_by` | string | ❌ | `created_at` | Kolom urutan (`created_at`, `tanggal_mulai_berlaku`, `tanggal_selesai_berlaku`, `nomor_sk`, `angka_kredit_usulan`, `status_usulan`, `id`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data jabatan akademik dosen (JAD) berhasil diambil",
    "data": [
        {
            "id": 1,
            "pegawai_id": 10,
            "jafung_asal_id": 2,
            "jafung_tujuan_id": 3,
            "nomor_sk": "SK LLDIKTI No. 123/LL6/AK/2026",
            "tanggal_mulai_berlaku": "2026-01-15",
            "tanggal_selesai_berlaku": "2028-01-14",
            "angka_kredit_usulan": 300,
            "status_usulan": "disetujui",
            "catatan_reviewer": "Penetapan Lektor",
            "file_sk_hasil": "simpeg/usulan_jafung/sk_dosen.pdf",
            "file_sk_hasil_url": "https://api.domain.ac.id/api/files/view?path=simpeg%2Fusulan_jafung%2Fsk_dosen.pdf&signature=...",
            "created_at": "2026-10-29T08:00:00.000000Z",
            "updated_at": "2026-10-29T08:00:00.000000Z",
            "pegawai": {
                "id": 10,
                "nama_lengkap": "Dr. Siti Aminah, M.Kom",
                "nip": "198501012010122001",
                "nidn": "0001018501"
            },
            "jafung_asal": {
                "id": 2,
                "nama": "Asisten Ahli"
            },
            "jafung_tujuan": {
                "id": 3,
                "nama": "Lektor"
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
        "search": "",
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses untuk melihat data usulan jafung."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data usulan jafung tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Parameter query tidak valid.",
    "errors": {
        "per_page": [
            "Nilai per_page harus berupa angka."
        ]
    }
}
```

---

## 2. GET /api/simpeg/usulan-jafung/{id}

> Mengambil detail data pengajuan usulan jafung.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Detail usulan jafung berhasil diambil",
    "data": {
        "id": 1,
        "pegawai_id": 10,
        "jafung_asal_id": 2,
        "jafung_tujuan_id": 3,
        "angka_kredit_usulan": 300,
        "status_usulan": "submitted",
        "catatan_reviewer": null,
        "file_sk_hasil": null,
        "created_at": "2026-09-19T08:00:00.000000Z",
        "updated_at": "2026-09-19T08:00:00.000000Z"
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melihat detail usulan jafung ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Usulan jafung tidak ditemukan."
}
```

---

## 3. POST /api/simpeg/usulan-jafung

> Mengajukan usulan kenaikan jabatan fungsional baru.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `multipart/form-data` | ✅ |

### Request Body

```json
{
    "pegawai_id": 10,
    "jafung_tujuan_id": 3,
    "nomor_sk": "SK LLDIKTI No. 123/LL6/AK/2026",
    "tanggal_mulai_berlaku": "2026-01-15",
    "tanggal_selesai_berlaku": "2028-01-14",
    "jafung_asal_id": 2,
    "angka_kredit_usulan": 300,
    "status_usulan": "disetujui",
    "catatan_reviewer": "Penetapan jenjang Lektor",
    "file_sk_hasil": "(binary PDF file)"
}
```

| Field | Type | Required | Validasi |
|---|---|---|---|
| `pegawai_id` | integer | ✅ | Exists di `simpeg_pegawai,id` |
| `jafung_tujuan_id` | integer | ✅ | Exists di `simpeg_jabatan_fungsional_akademik,id`, unik per dosen |
| `nomor_sk` | string | ✅ | Max: 150 |
| `tanggal_mulai_berlaku` | date | ✅ | Format: `YYYY-MM-DD` |
| `tanggal_selesai_berlaku` | date | ❌ | Format: `YYYY-MM-DD`, `after_or_equal:tanggal_mulai_berlaku` |
| `jafung_asal_id` | integer | ❌ | Exists di `simpeg_jabatan_fungsional_akademik,id` |
| `angka_kredit_usulan` | numeric | ❌ | Min: 0 |
| `status_usulan` | string | ❌ | In: `disetujui,submitted,ditolak` |
| `catatan_reviewer` | string | ❌ | Teks catatan |
| `file_sk_hasil` | file | ❌ | PDF, max 10MB |

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Data penetapan JAD dan SK berhasil disimpan",
    "data": {
        "id": 2,
        "pegawai_id": 10,
        "jafung_asal_id": 2,
        "jafung_tujuan_id": 3,
        "nomor_sk": "SK LLDIKTI No. 123/LL6/AK/2026",
        "tanggal_mulai_berlaku": "2026-01-15",
        "tanggal_selesai_berlaku": "2028-01-14",
        "angka_kredit_usulan": 300,
        "status_usulan": "disetujui",
        "created_at": "2026-10-29T08:10:00.000000Z",
        "updated_at": "2026-10-29T08:10:00.000000Z"
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk mengajukan usulan jafung."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "pegawai_id": ["Pegawai wajib dipilih."],
        "jafung_tujuan_id": ["Jabatan fungsional tujuan wajib dipilih."]
    }
}
```

---

## 4. PUT /api/simpeg/usulan-jafung/{id}

> Memperbarui usulan kenaikan jafung atau mereview berkas oleh tim verifikator.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` atau `multipart/form-data` | ✅ |

### Request Body

| Field | Type | Required | Validasi | Deskripsi |
|---|---|---|---|---|
| `pegawai_id` | integer | ❌ | `sometimes|required|exists:simpeg_pegawai,id` | ID Pegawai |
| `jafung_asal_id` | integer | ❌ | `nullable|exists:simpeg_jabatan_fungsional_akademik,id` | ID Jafung Asal |
| `jafung_tujuan_id` | integer | ❌ | `sometimes|required|exists:simpeg_jabatan_fungsional_akademik,id` | ID Jafung Tujuan |
| `nomor_sk` | string | ❌ | `sometimes|required|string|max:150` | Nomor SK Penetapan |
| `tanggal_mulai_berlaku` | date | ❌ | `sometimes|required|date` | Tanggal Mulai Berlaku TMT |
| `tanggal_selesai_berlaku` | date | ❌ | `sometimes|nullable|date|after_or_equal:tanggal_mulai_berlaku` | Tanggal Selesai Berlaku SK (Opsional) |
| `angka_kredit_usulan` | integer | ❌ | `sometimes|required|integer|min:0` | Angka Kredit Usulan |
| `status_usulan` | string | ❌ | `nullable|in:disetujui,ditolak` | Status Usulan Hasil Verifikasi |
| `catatan_reviewer` | string | ❌ | `nullable|string` | Catatan Tim Penilai |
| `file_sk_hasil` | file | ❌ | `nullable|file|mimes:pdf,jpg,jpeg,png|max:5120` | Berkas SK Hasil (maks 5MB) |

```json
{
    "nomor_sk": "SK LLDIKTI No. 123/LL6/AK/2026/REV",
    "tanggal_mulai_berlaku": "2026-01-15",
    "tanggal_selesai_berlaku": "2028-01-14",
    "angka_kredit_usulan": 300,
    "status_usulan": "disetujui",
    "catatan_reviewer": "Memenuhi syarat angka kredit kumulatif",
    "file_sk_hasil": null
}
```

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Usulan jafung berhasil diperbarui",
    "data": {
        "id": 2,
        "tanggal_mulai_berlaku": "2026-01-15",
        "tanggal_selesai_berlaku": "2028-01-14",
        "status_usulan": "disetujui",
        "catatan_reviewer": "Memenuhi syarat angka kredit kumulatif",
        "updated_at": "2026-09-19T08:15:00.000000Z"
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Usulan jafung tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "status_usulan": [
            "Status usulan harus salah satu dari: disetujui, ditolak."
        ],
        "file_sk_hasil": [
            "Ukuran file SK maksimal 5MB."
        ]
    }
}
```

---

## 5. DELETE /api/simpeg/usulan-jafung/{id}

> Menghapus usulan jafung secara soft-delete. Usulan yang sudah berstatus `disetujui` tidak dapat dihapus.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data penetapan JAD berhasil dihapus",
    "data": {
        "id": 1,
        "deleted_at": "2026-10-29T08:15:00.000000Z"
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Usulan jafung tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Usulan jafung yang sudah disetujui tidak dapat dihapus.",
    "errors": {
        "status_usulan": [
            "Usulan jafung yang telah disetujui terkunci dan tidak dapat dihapus."
        ]
    }
}
```

---

## Catatan Khusus & Integritas Data
- **Soft Delete**: Endpoint ini menggunakan `SoftDeletes` (`deleted_at`), sehingga data fisik tidak hilang dari database.
- **Audit Logs**: Riwayat aksi Create, Update, dan Delete tercatat otomatis di tabel `audit_logs` modul `SIMPEG`.
- **Password & Token**: Password, hashed password, dan token autentikasi tidak pernah dikembalikan dalam response API ini.
