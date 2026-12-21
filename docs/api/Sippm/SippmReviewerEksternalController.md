# SippmReviewerEksternalController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/master/reviewer-eksternal`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-12-21  
> **Diperbarui**: 2026-12-21

### Request Headers

```http
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

---

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/master/reviewer-eksternal` | Daftar akun Reviewer Eksternal (kelompok ilmu `sains` / `soshum`) | ✅ Bearer (`sippm.master.read` / `sippm.proposal.finalize`) |
| GET | `/api/sippm/master/reviewer-eksternal/options` | Opsi dropdown Reviewer Eksternal aktif untuk plotting Tahap 3 | ✅ Bearer (`sippm.master.read` / `sippm.proposal.finalize` / `sippm.reviewer.read`) |
| POST | `/api/sippm/master/reviewer-eksternal` | Membuat akun user eksternal terisolasi (role `reviewer_eksternal_sippm`) + profil institusi asal | ✅ Bearer (`sippm.master.create` / `sippm.proposal.finalize`) |
| PUT | `/api/sippm/master/reviewer-eksternal/{id}` | Memperbarui profil, kelompok ilmu (`sains`/`soshum`), status aktif, atau password | ✅ Bearer (`sippm.master.update` / `sippm.proposal.finalize`) |
| DELETE | `/api/sippm/master/reviewer-eksternal/{id}` | Menghapus Reviewer Eksternal & menonaktifkan role/akses loginnya | ✅ Bearer (`sippm.master.delete` / `sippm.proposal.finalize`) |

---

## 1. GET /api/sippm/master/reviewer-eksternal

> Mengambil daftar paginated akun Reviewer Eksternal beserta jumlah proposal yang di-plot (`assigned_proposals_count`).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `kelompok_ilmu` | string | ❌ | — | Filter kelompok ilmu (`sains` atau `soshum`) |
| `is_active` | boolean | ❌ | — | Filter status aktif (`true`/`false`/`1`/`0`) |
| `search` | string | ❌ | — | Pencarian pada `nama_lengkap`, `email`, `institusi_asal`, `nidn_nuptk`, `bidang_keahlian` |
| `sort_by` | string | ❌ | `nama_lengkap` | Kolom pengurutan (`nama_lengkap`, `institusi_asal`, `kelompok_ilmu`, `is_active`, `created_at`, `id`) |
| `sort_order` | string | ❌ | `asc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (1–100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar Reviewer Eksternal SIPPM berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "user_id": 42,
      "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
      "email": "budi.santoso@kampusmitra.ac.id",
      "nidn_nuptk": "0011223344",
      "institusi_asal": "Universitas Mitra Nusantara",
      "kelompok_ilmu": "sains",
      "bidang_keahlian": "Sistem Informasi Kesehatan",
      "is_active": true,
      "assigned_by": 1,
      "assigned_proposals_count": 3,
      "created_at": "2026-12-21T07:00:00.000000Z",
      "updated_at": "2026-12-21T07:00:00.000000Z",
      "user": {
        "id": 42,
        "name": "Prof. Dr. Budi Santoso, M.T.",
        "username": "budi_santoso",
        "email": "budi.santoso@kampusmitra.ac.id",
        "is_active": true
      },
      "assigner": {
        "id": 1,
        "name": "Admin LPPM"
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
    "search": null,
    "kelompok_ilmu": null,
    "is_active": null,
    "sort_by": "nama_lengkap",
    "sort_order": "asc"
  }
}
```

---

## 2. GET /api/sippm/master/reviewer-eksternal/options

> Mengambil daftar ringkas (maksimal 50) Reviewer Eksternal aktif untuk kebutuhan dropdown pembagian/plotting proposal Tahap 3.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `kelompok_ilmu` | string | ❌ | — | Filter kelompok ilmu (`sains` atau `soshum`) |
| `search` | string | ❌ | — | Pencarian pada `nama_lengkap`, `institusi_asal`, `bidang_keahlian` |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "data": [
    {
      "id": 1,
      "user_id": 42,
      "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
      "institusi_asal": "Universitas Mitra Nusantara",
      "kelompok_ilmu": "sains",
      "bidang_keahlian": "Sistem Informasi Kesehatan"
    }
  ]
}
```

---

## 3. POST /api/sippm/master/reviewer-eksternal

> Mendaftarkan akun login eksternal baru (bukan `simpeg_pegawai`) dengan role tunggal terisolasi `reviewer_eksternal_sippm` yang hanya membuka halaman Evaluasi Reviewer (`/sippm/reviewer`).

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `nama_lengkap` | string | ✅ | Nama lengkap & gelar reviewer (maks. 150 karakter) |
| `email` | string (email) | ✅ | Email login unik pada `core_users` |
| `username` | string | ❌ | Username login opsional (otomatis dibuat dari email bila kosong) |
| `password` | string | ✅ | Password awal (min. 6, maks. 100 karakter) |
| `institusi_asal` | string | ✅ | Nama perguruan tinggi / lembaga asal (maks. 200 karakter) |
| `kelompok_ilmu` | string | ✅ | `sains` atau `soshum` |
| `nidn_nuptk` | string | ❌ | NIDN / NUPTK eksternal |
| `bidang_keahlian` | string | ❌ | Bidang fokus kepakaran |
| `is_active` | boolean | ❌ | Status aktif akun (default `true`) |

```json
{
  "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
  "email": "budi.santoso@kampusmitra.ac.id",
  "password": "PasswordKuat123",
  "institusi_asal": "Universitas Mitra Nusantara",
  "kelompok_ilmu": "sains",
  "nidn_nuptk": "0011223344",
  "bidang_keahlian": "Sistem Informasi Kesehatan",
  "is_active": true
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Akun Reviewer Eksternal SIPPM berhasil dibuat dan siap digunakan untuk evaluasi Tahap 3.",
  "data": {
    "id": 1,
    "user_id": 42,
    "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
    "email": "budi.santoso@kampusmitra.ac.id",
    "nidn_nuptk": "0011223344",
    "institusi_asal": "Universitas Mitra Nusantara",
    "kelompok_ilmu": "sains",
    "bidang_keahlian": "Sistem Informasi Kesehatan",
    "is_active": true,
    "assigned_by": 1
  }
}
```

---

## 4. PUT /api/sippm/master/reviewer-eksternal/{id}

> Memperbarui profil, kelompok ilmu, status aktif, atau reset password Reviewer Eksternal sekaligus menyinkronkan record `core_users`.

### Request Body

```json
{
  "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
  "email": "budi.santoso@kampusmitra.ac.id",
  "institusi_asal": "Universitas Mitra Nusantara",
  "kelompok_ilmu": "soshum",
  "bidang_keahlian": "Manajemen Strategis",
  "is_active": true
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Data Reviewer Eksternal SIPPM berhasil diperbarui.",
  "data": {
    "id": 1,
    "user_id": 42,
    "nama_lengkap": "Prof. Dr. Budi Santoso, M.T.",
    "email": "budi.santoso@kampusmitra.ac.id",
    "institusi_asal": "Universitas Mitra Nusantara",
    "kelompok_ilmu": "soshum",
    "bidang_keahlian": "Manajemen Strategis",
    "is_active": true
  }
}
```

---

## 5. DELETE /api/sippm/master/reviewer-eksternal/{id}

> Menghapus profil Reviewer Eksternal, mencabut role `reviewer_eksternal_sippm`, dan menonaktifkan user eksternal jika tidak memiliki role lain.

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Reviewer Eksternal berhasil dihapus dan akses loginnya dinonaktifkan.",
  "data": null
}
```

---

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
  "message": "Anda tidak memiliki hak akses."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "No query results for model [App\\Models\\Sippm\\SippmReviewerEksternal]."
}
```

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "Validasi gagal.",
  "errors": {
    "email": ["Email sudah terdaftar pada sistem."],
    "kelompok_ilmu": ["Kelompok ilmu harus Sains atau Soshum."]
  }
}
```
