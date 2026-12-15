# SippmReviewerController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/master/reviewers`  
> **Autentikasi**: Bearer Token (Sanctum / Passport)  
> **Dibuat**: 2026-12-15  
> **Diperbarui**: 2026-12-15

Mengelola daftar akun pemegang role SSO `reviewer_sippm` langsung dari Master Data SIPPM dan menyinkronkan role SSO tanpa menghapus role lain (mis. `dosen`).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/master/reviewers` | Daftar akun pemegang role SSO `reviewer_sippm` terpaginasi | ✅ Bearer |
| GET | `/api/sippm/master/reviewers/eligible-users` | Daftar akun personel aktif kandidat Reviewer SIPPM | ✅ Bearer |
| POST | `/api/sippm/master/reviewers` | Menambahkan role SSO `reviewer_sippm` ke user | ✅ Bearer |
| DELETE | `/api/sippm/master/reviewers/{userId}` | Mencabut role SSO `reviewer_sippm` dari user | ✅ Bearer |

---

## 1. GET /api/sippm/master/reviewers

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama, username, email, NIP, atau NIDN |
| `sort_by` | string | ❌ | `name` | `name`, `username`, `created_at`, `id` |
| `sort_order` | string | ❌ | `asc` | `asc` / `desc` |
| `sort_dir` | string | ❌ | `asc` | Alias `sort_order` (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Batas per halaman (maks 100) |
| `limit` | integer | ❌ | `15` | Alias `per_page` (maks 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar Reviewer SIPPM berhasil dimuat.",
  "data": [
    {
      "id": 15,
      "name": "Dr. Ahmad Fauzi",
      "username": "ahmad.fauzi",
      "email": "ahmad.fauzi@kampus.ac.id",
      "roles": [
        { "id": 3, "name": "Dosen Pengajar", "slug": "dosen" },
        { "id": 7, "name": "Reviewer SIPPM", "slug": "reviewer_sippm" }
      ]
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1,
    "last_page": 1,
    "from": 1,
    "to": 1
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
  "message": "Anda tidak memiliki hak akses."
}
```

---

## 2. GET /api/sippm/master/reviewers/eligible-users

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama, username, NIP, atau NIDN |
| `per_page` | integer | ❌ | `30` | Batas per halaman (maks 100) |
| `limit` | integer | ❌ | `30` | Alias `per_page` (maks 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar akun kandidat Reviewer SIPPM berhasil dimuat.",
  "data": [
    {
      "id": 15,
      "name": "Dr. Ahmad Fauzi",
      "username": "ahmad.fauzi",
      "email": "ahmad.fauzi@kampus.ac.id",
      "identifier": "0601018501",
      "homebase": "Teknologi Rekayasa Perangkat Lunak"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 30,
    "total": 1,
    "last_page": 1,
    "from": 1,
    "to": 1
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
  "message": "Anda tidak memiliki hak akses."
}
```

---

## 3. POST /api/sippm/master/reviewers

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body (`application/json`)

```json
{
  "user_id": 15
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Reviewer SIPPM berhasil ditetapkan dan disinkronkan ke SSO.",
  "data": {
    "id": 15,
    "username": "ahmad.fauzi",
    "roles": [
      { "id": 3, "name": "Dosen Pengajar", "slug": "dosen" },
      { "id": 7, "name": "Reviewer SIPPM", "slug": "reviewer_sippm" }
    ]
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
  "message": "Anda tidak memiliki hak akses untuk menetapkan Reviewer SIPPM."
}
```

**422 Validation Error**
```json
{
  "status": "error",
  "message": "Akun personel wajib dipilih.",
  "errors": {
    "user_id": [
      "Akun personel wajib dipilih."
    ]
  }
}
```

---

## 4. DELETE /api/sippm/master/reviewers/{userId}

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Role Reviewer SIPPM berhasil dicabut dari akun SSO.",
  "data": null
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
  "message": "Anda tidak memiliki hak akses untuk mencabut Reviewer SIPPM."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data tidak ditemukan."
}
```
