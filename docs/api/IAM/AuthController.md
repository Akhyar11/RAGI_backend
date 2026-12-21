# AuthController

> **Modul**: IAM & Auth Center  
> **Base URL**: `/api/auth`  
> **Autentikasi**: Bearer Token (Passport) — kecuali dinyatakan lain  
> **Dibuat**: 2026-07-28  
> **Diperbarui**: 2026-12-11

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/auth/register` | Mendaftarkan pengguna baru (Testing/Calon Mhs) | ❌ Publik |
| POST | `/api/auth/verify-email` | Verifikasi token dari email | ❌ Publik |
| POST | `/api/auth/login` | Autentikasi dengan email/username/NIM/NIDN/NIP/nomor HP calon mahasiswa & password | ❌ Publik |
| POST | `/api/auth/mfa/login-verify`| Verifikasi TOTP untuk login tahap 2 | ❌ Publik |
| POST | `/api/auth/refresh` | Perbarui access token dengan refresh token | ❌ Publik |
| GET | `/api/auth/me` | Mendapatkan data pengguna yang sedang login | ✅ Authenticated |
| GET | `/api/auth/profile` | Mendapatkan detail profil dan peran pengguna | ✅ Authenticated |
| POST | `/api/auth/logout` | Menghapus token aktif (logout) | ✅ Authenticated |
| POST | `/api/auth/logout-all` | Logout dari semua perangkat & app | ✅ Authenticated |
| PUT | `/api/auth/profile` | Ubah nama, username, email, telepon sendiri | ✅ Authenticated |
| POST | `/api/auth/change-password` | Ganti password + paksa login ulang | ✅ Authenticated |

---

## POST /api/auth/register

> Mendaftarkan akun pengguna baru ke sistem. Setelah berhasil, secara otomatis mengembalikan Bearer Token untuk langsung digunakan.

### Headers

| Key | Value | Required |
|---|---|---|
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Identitas login (`identifier`)

Berisi salah satu: email, username, NIM, NIDN/NIP, atau **nomor HP calon mahasiswa baru** (diperbarui 2026-12-16). Nomor HP yang dicari adalah yang diinput pada pendaftaran SPMB; format `0812...`, `+62812...`, `62812...`, dan nomor dengan spasi atau tanda hubung dianggap sama. Karena nomor HP tidak unik, login dengan nomor HP hanya berhasil bila nomor itu dimiliki tepat satu akun; bila dipakai beberapa akun, gunakan email atau username. Kegagalan memakai pesan yang sama dengan kredensial salah (422).

### Request Body

```json
{
    "username": "budi.santoso",
    "email": "budi@kampus.ac.id",
    "password": "rahasia123",
    "password_confirmation": "rahasia123",
    "phone": "081234567890",
    "user_type": "mahasiswa"
}
```

| Field | Type | Required | Validasi |
|---|---|---|---|
| `username` | string | ✅ | Unik di tabel users |
| `email` | string | ✅ | Format email valid, unik di tabel users |
| `password` | string | ✅ | Minimum 8 karakter |
| `password_confirmation` | string | ✅ | Harus sama dengan `password` |
| `phone` | string | ❌ | — |
| `user_type` | string | ✅ | Enum: `mahasiswa`, `dosen`, `tendik`, `admin`, `calon_mhs` |

### Response Sukses (201 Created)

```json
{
    "message": "User registered successfully. Silakan periksa email Anda untuk memverifikasi akun.",
    "data": {
        "username": "budi_calon",
        "email": "budi_calon@gmail.com",
        "user_type": "calon_mhs",
        "is_active": true,
        "is_verified": false,
        "id": 1,
        "email_verified_at": null,
        "created_at": "2026-07-28T04:23:36.000000Z",
        "updated_at": "2026-07-28T04:23:36.000000Z"
    },
    "access_token": "1|eyJ0eXA...",
    "refresh_token": "def50200...",
    "expires_in": 900,
    "access_expires_at": "2026-07-28T04:38:36.000000Z",
    "refresh_expires_at": "2026-07-29T04:23:36.000000Z",
    "token_type": "Bearer"
}
```

> **Unik (2026-12-21):** `email` dan `phone` harus unik di `core_users`. `phone` dinormalisasi ke format digit berawalan 0 (mis. `+62 812-3456-7890` menjadi `081234567890`); nomor yang sudah dipakai menghasilkan 422 `errors.phone`.

> **Catatan:** Setelah register berhasil, sistem akan mengantrekan pengiriman email ke background job (queue). Email berisi link verifikasi dengan token unik.

---

## POST /api/auth/verify-email

> Memverifikasi akun pengguna melalui token unik yang dikirimkan ke email mereka.

### Headers

| Key | Value | Required |
|---|---|---|
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "token": "token_unik_dari_email_..."
}
```

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Email berhasil diverifikasi."
}
```

### Response Error (400 Bad Request) - Token Salah/Expired

```json
{
    "status": "error",
    "message": "Token verifikasi tidak valid atau telah kedaluwarsa."
}
```

---

## POST /api/auth/login

> Endpoint utama untuk masuk ke sistem. Jika pengguna **tidak** mengaktifkan 2FA, mereka akan langsung mendapatkan `access_token`. Jika pengguna **telah mengaktifkan** 2FA, sistem akan meminta verifikasi langkah kedua (TOTP) dengan merespons status `requires_2fa: true`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "email": "budi@kampus.ac.id",
    "password": "rahasia123"
}
```

| Field | Type | Required | Keterangan |
|---|---|---|---|
| `email` | string | ✅ | Email terdaftar |
| `password` | string | ✅ | Password akun |

### Response Sukses (200 OK) - Tanpa 2FA

```json
{
    "status": "success",
    "message": "Login successful",
    "requires_2fa": false,
    "data": {
        "id": 1,
        "name": "Super Admin",
        "username": "admin",
        "email": "admin@kampus.ac.id",
        "referral_code": "REF-ABC123",
        "user_type": "admin",
        "is_active": 1,
        "is_verified": 1,
        "last_login_at": "2026-07-28T04:25:10.000000Z"
    },
    "access_token": "2|eyJ0eXA...",
    "refresh_token": "def50200...",
    "expires_in": 900,
    "access_expires_at": "2026-07-28T04:40:10.000000Z",
    "refresh_expires_at": "2026-07-29T04:25:10.000000Z",
    "token_type": "Bearer"
}
```

> **Kebijakan sesi (F-004):** `access_token` sesi web berumur pendek (default 15 menit, `expires_in` detik) dan ditegakkan per-baris `oauth_access_tokens`. `refresh_token` bersifat single-use dengan rotasi otomatis; masa berlakunya 30 hari bila `remember_me=true`, selain itu 1 hari.

### Response Sukses (200 OK) - Membutuhkan 2FA

```json
{
    "status": "success",
    "requires_2fa": true,
    "temp_token": "token_sementara_yg_random_...",
    "message": "Silakan masukkan kode TOTP dari aplikasi Authenticator Anda."
}
```

> **Catatan 2FA:** Jika Anda menerima respons `requires_2fa: true`, Anda **belum login secara penuh**. Frontend harus meminta kode 6 digit dari user dan memanggil endpoint `/api/auth/mfa/login-verify` dengan melampirkan `temp_token` ini.

### Response Error (422 Unprocessable Entity) - Validasi Gagal

```json
{
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "email": ["Kredensial yang diberikan salah."]
    }
}
```

---

## POST /api/auth/mfa/login-verify

> Melengkapi proses login dua langkah (2-Step Verification). Endpoint ini akan menukarkan `temp_token` dan `totp_code` menjadi `access_token` asli.

### Headers

| Key | Value | Required |
|---|---|---|
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "temp_token": "token_sementara_dari_response_login",
    "totp_code": "123456"
}
```

### Response Sukses (200 OK)

Mengembalikan payload yang persis sama dengan respons *Login sukses tanpa 2FA* (berisi `access_token`).

### Response Error

**400 Bad Request - Sesi Kedaluwarsa**
```json
{
    "status": "error",
    "message": "Sesi login telah kedaluwarsa. Silakan login ulang dengan password."
}
```

**422 Unprocessable Entity - TOTP Salah**
```json
{
    "status": "error",
    "message": "Kode TOTP tidak valid."
}
```

> ⚠️ Jika akun `is_active = false`, login akan ditolak dengan pesan *"Akun Anda tidak aktif."*

---

## POST /api/auth/refresh

> Digunakan untuk mendapatkan `access_token` baru dengan menggunakan `refresh_token` yang masih valid tanpa perlu login ulang (terutama untuk aplikasi Frontend pihak pertama / SPA / Mobile).
>
> **Kebijakan rotasi (F-004):** setiap pemakaian refresh token yang valid langsung menghanguskan pasangan lama (single-use) dan menerbitkan pasangan baru. Refresh token sesi web berlaku 30 hari bila `remember_me=true`, selain itu 1 hari. Access token yang dikembalikan adalah bearer Passport berumur pendek (default 15 menit, `expires_in` detik) yang ditegakkan per-baris `oauth_access_tokens` oleh middleware `EnsurePassportTokenIsFresh`.

### Request Body

```json
{
    "refresh_token": "string, required"
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Token berhasil diperbarui",
    "data": {
        "access_token": "eyJ0eXAiOiJKV...",
        "refresh_token": "def50200...",
        "expires_in": 900,
        "client_app": "spmb",
        "access_expires_at": "2026-07-29T16:00:00.000000Z",
        "refresh_expires_at": "2026-08-12T14:00:00.000000Z"
    }
}
```

---

## GET /api/auth/me

> Mengembalikan data profil pengguna yang sedang login berdasarkan token aktif.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Profil pengguna berhasil diambil",
    "data": {
        "id": 1,
        "name": "Budi Santoso",
        "username": "budi.santoso",
        "email": "budi@kampus.ac.id",
        "referral_code": "REF-XYZ789",
        "phone": "081234567890",
        "user_type": "mahasiswa",
        "is_active": true,
        "is_verified": false,
        "last_login_at": "2026-07-28T14:05:00.000000Z",
        "created_at": "2026-07-28T14:00:00.000000Z",
        "updated_at": "2026-07-28T14:05:00.000000Z",
        "roles": [],
        "pegawai": null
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

---

## GET /api/auth/profile

> Mengembalikan data detail pengguna yang sedang login beserta informasi nama lengkap, kode referral, dan daftar perannya.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Data profil berhasil dimuat.",
    "data": {
        "user": {
            "id": 1,
            "name": "Budi Santoso",
            "username": "budi.santoso",
            "email": "budi@kampus.ac.id",
            "referral_code": "REF-XYZ789",
            "is_active": true,
            "is_verified": true
        },
        "roles": ["admin"],
        "permissions": []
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

---

## POST /api/auth/logout

> Menghapus token aktif milik pengguna (invalidate current token). Setelah logout, token yang digunakan tidak bisa dipakai lagi.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses

**200 OK**
```json
{
    "message": "Successfully logged out"
}
```

> 💡 Endpoint ini hanya menghapus token yang **sedang digunakan**. Token lain (dari perangkat/sesi lain) tidak terpengaruh.

---

## POST /api/auth/logout-all

> Menghapus **seluruh** Passport token dan SSO token milik user yang sedang login.
> Digunakan saat user ingin keluar dari semua perangkat sekaligus — misalnya saat akun dicurigai diakses orang lain.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Berhasil logout dari semua perangkat dan aplikasi."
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

> ⚠️ Setelah endpoint ini dipanggil, **semua token Passport dan SSO** milik user dihapus. User harus login ulang di semua perangkat dan aplikasi.

---

## PUT /api/auth/profile

> Memperbarui identitas akun pengguna yang sedang login. Jika `email` berubah, status verifikasi di-reset (`email_verified_at = null`, `is_verified = false`). Perubahan dicatat di audit log (`IAM / update_profile`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "name": "string, required, max 150",
    "username": "string, required, 3-60, regex [A-Za-z0-9._-], unique",
    "email": "string, required, format email, unique",
    "phone": "string, nullable, max 30"
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Profil berhasil diperbarui",
    "data": { "id": 1, "name": "Muhammad Akhyar", "username": "B22023", "email": "akhyar@example.com", "phone": "085865833448", "roles": [] }
}
```

### Response Error

**422 Unprocessable Entity**
```json
{
    "message": "The username has already been taken.",
    "errors": { "username": ["The username has already been taken."] }
}
```

---

## POST /api/auth/change-password

> Mengganti password pengguna yang sedang login. Setelah berhasil, **seluruh token aktif** (Passport + SSO di semua aplikasi) otomatis dihapus sebagai langkah keamanan.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "current_password": "passwordlama123",
    "password": "passwordbaru456",
    "password_confirmation": "passwordbaru456"
}
```

| Field | Type | Required | Validasi |
|---|---|---|---|
| `current_password` | string | ✅ | Password yang sedang digunakan saat ini |
| `password` | string | ✅ | Password baru, min 8 karakter |
| `password_confirmation` | string | ✅ | Harus sama dengan `password` |

> ⚠️ `password` baru **tidak boleh sama** dengan `current_password`.

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Password berhasil diperbarui. Silakan login kembali di semua perangkat."
}
```

### Response Error

**422 Unprocessable Entity** — Password saat ini salah
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "current_password": ["Password saat ini tidak sesuai."]
    }
}
```

**422 Unprocessable Entity** — Password baru sama dengan password lama
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "password": ["The password field and current password must be different."]
    }
}
```

> 🔒 **Security:** Setelah ganti password berhasil, semua sesi aktif di seluruh perangkat dan aplikasi SSO langsung tidak valid. User **wajib login ulang** menggunakan password baru.
