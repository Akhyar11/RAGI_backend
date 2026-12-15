# SippmAdminProdiController

> **Modul**: SIPPM (Sistem Informasi Penelitian dan Pengabdian Masyarakat)  
> **Base URL**: `/api/sippm/master/admin-prodi`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-12-04  
> **Diperbarui**: 2026-12-15

> Catatan Sinkronisasi SSO: Operasi `POST`, `PUT`, dan `DELETE` otomatis menyinkronkan role SSO `admin_sippm_prodi` berdasarkan status aktif penugasan user di tabel `sippm_admin_prodi` tanpa menghapus role lain milik user (mis. `dosen`).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sippm/master/admin-prodi` | Daftar pemetaan Admin SIPPM Prodi terpaginasi | ✅ Bearer |
| GET | `/api/sippm/master/admin-prodi/eligible-users` | Daftar akun personel aktif kandidat Admin SIPPM Prodi | ✅ Bearer |
| POST | `/api/sippm/master/admin-prodi` | Menetapkan user sebagai Admin SIPPM Prodi | ✅ Bearer |
| PUT | `/api/sippm/master/admin-prodi/{id}` | Memperbarui penugasan Admin SIPPM Prodi | ✅ Bearer |
| DELETE | `/api/sippm/master/admin-prodi/{id}` | Menghapus penugasan Admin SIPPM Prodi | ✅ Bearer |

---

## 1. GET /api/sippm/master/admin-prodi

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Pencarian nama user, username, nama/kode prodi, atau jabatan |
| `program_studi_id` | integer | ❌ | — | Filter ID Program Studi |
| `user_id` | integer | ❌ | — | Filter ID User |
| `is_active` | boolean | ❌ | — | Filter status aktif |
| `sort_by` | string | ❌ | `created_at` | `created_at`, `id`, `jabatan`, `is_active`, `user`, `program_studi` |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Batas per halaman (maks 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar penugasan Admin SIPPM Prodi berhasil dimuat.",
  "data": [
    {
      "id": 1,
      "user_id": 12,
      "program_studi_id": 4,
      "jabatan": "Admin SIPPM D3 Perhotelan",
      "is_active": true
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

### Response Error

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
  "message": "Anda tidak memiliki hak akses untuk melihat penugasan Admin SIPPM Prodi."
}
```

---

## 2. GET /api/sippm/master/admin-prodi/eligible-users

> Mengambil daftar pengguna aktif yang memiliki data pegawai untuk ditetapkan sebagai Admin SIPPM Prodi.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari nama, username, NIP, atau NIDN |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Daftar kandidat Admin SIPPM Prodi berhasil dimuat.",
  "data": [
    {
      "id": 12,
      "name": "Budi Santoso, M.Par.",
      "username": "admin.hotel",
      "label": "Budi Santoso, M.Par. (admin.hotel)"
    }
  ]
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk melihat daftar pengguna kandidat."
}
```

---

## 3. POST /api/sippm/master/admin-prodi

### Request Body (`application/json`)

```json
{
  "user_id": 12,
  "program_studi_id": 4,
  "jabatan": "Admin SIPPM D3 Perhotelan",
  "is_active": true
}
```

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Admin SIPPM Prodi berhasil ditetapkan.",
  "data": {
    "id": 1,
    "user_id": 12,
    "program_studi_id": 4,
    "jabatan": "Admin SIPPM D3 Perhotelan",
    "is_active": true
  }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
  "status": "error",
  "message": "The given data was invalid.",
  "errors": {
    "user_id": ["The selected user id is invalid."],
    "program_studi_id": ["The selected program studi id is invalid."]
  }
}
```

---

## 4. PUT /api/sippm/master/admin-prodi/{id}

### Request Body (`application/json`)

```json
{
  "user_id": 12,
  "program_studi_id": 4,
  "jabatan": "Admin SIPPM Prodi D3 Perhotelan",
  "is_active": true
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Penugasan Admin SIPPM Prodi berhasil diperbarui.",
  "data": {
    "id": 1,
    "user_id": 12,
    "program_studi_id": 4,
    "jabatan": "Admin SIPPM Prodi D3 Perhotelan",
    "is_active": true
  }
}
```

### Response Error

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data penugasan tidak ditemukan."
}
```

---

## 5. DELETE /api/sippm/master/admin-prodi/{id}

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Penugasan Admin SIPPM Prodi berhasil dihapus.",
  "data": null
}
```

### Response Error

**403 Forbidden**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk menghapus penugasan."
}
```

**404 Not Found**
```json
{
  "status": "error",
  "message": "Data penugasan tidak ditemukan."
}
```
