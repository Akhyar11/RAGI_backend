# MobileNotifikasiController

> **Modul**: MOBILE (Aplikasi Mahasiswa & Staf/Dosen)  
> **Base URL**: `/api/v1/mobile/mahasiswa` & `/api/v1/mobile/staff`  
> **Autentikasi**: Bearer Token (Sanctum / Passport)  
> **Dibuat**: 2026-12-09  
> **Diperbarui**: 2026-12-09

Controller untuk mengelola notifikasi in-app dan registrasi token push notification (FCM / Expo Push) pada aplikasi mobile Mahasiswa maupun Staf/Dosen.

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST/DELETE |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/mobile/{mahasiswa\|staff}/notifikasi` | Daftar notifikasi milik user (paginated + filter) | ✅ Mahasiswa / Staff |
| GET | `/api/v1/mobile/{mahasiswa\|staff}/notifikasi/unread-count` | Jumlah notifikasi belum dibaca | ✅ Mahasiswa / Staff |
| POST | `/api/v1/mobile/{mahasiswa\|staff}/notifikasi/read-all` | Tandai seluruh notifikasi sebagai dibaca | ✅ Mahasiswa / Staff |
| POST | `/api/v1/mobile/{mahasiswa\|staff}/notifikasi/{id}/read` | Tandai satu notifikasi sebagai dibaca | ✅ Mahasiswa / Staff |
| POST | `/api/v1/mobile/{mahasiswa\|staff}/push-token` | Daftarkan / aktifkan token perangkat (FCM / Expo) | ✅ Mahasiswa / Staff |
| DELETE | `/api/v1/mobile/{mahasiswa\|staff}/push-token` | Nonaktifkan token perangkat saat logout | ✅ Mahasiswa / Staff |

---

## [GET] /api/v1/mobile/{mahasiswa|staff}/notifikasi

Mengambil daftar notifikasi milik pengguna yang sedang login.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `jenis` | string | ❌ | — | Filter jenis notifikasi (`quiz_baru`, `tugas_baru`, `deadline_tugas`, `deadline_quiz`, `tugas_masuk`, `quiz_butuh_nilai`, `forum`, `reminder_presensi_pengajaran`, `info`) |
| `is_read` | boolean | ❌ | — | Filter status baca (`true` / `false`) |
| `search` | string | ❌ | — | Cari pada judul atau pesan |
| `sort_by` | string | ❌ | `created_at` | Kolom urut (`created_at`, `read_at`, `prioritas`, `jenis`) |
| `sort_order` | string | ❌ | `desc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar notifikasi berhasil diambil.",
    "data": [
        {
            "id": 10,
            "user_id": 367,
            "jenis": "quiz_baru",
            "judul": "Tryout Baru: TES",
            "pesan": "Tryout Baru \"TES\" telah dibuka dan siap dikerjakan.",
            "rute": "/lms/0/quiz/1",
            "kelas_id": null,
            "entitas_type": "lms_quiz",
            "entitas_id": 1,
            "prioritas": "tinggi",
            "is_read": false,
            "read_at": null,
            "created_at": "2026-12-09T08:12:00.000000Z",
            "updated_at": "2026-12-09T08:12:00.000000Z"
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
    "unread_count": 1
}
```

---

## [POST] /api/v1/mobile/{mahasiswa|staff}/push-token

Mendaftarkan atau memperbarui token push notification perangkat (`core_mobile_device_tokens`).

### Request Body

```json
{
    "token": "ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]",
    "platform": "android",
    "app_type": "mahasiswa",
    "device_name": "Samsung Galaxy S24"
}
```

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Token push notification perangkat berhasil didaftarkan.",
    "data": {
        "id": 1,
        "user_id": 367,
        "token": "ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]",
        "platform": "android",
        "app_type": "mahasiswa",
        "device_name": "Samsung Galaxy S24",
        "is_active": true,
        "last_used_at": "2026-12-09T08:15:00.000000Z"
    }
}
```

### Response Error

- **401 Unauthorized**: `{ "status": "error", "message": "Token tidak valid atau sesi telah berakhir." }`
- **403 Forbidden**: `{ "status": "error", "message": "Anda tidak memiliki hak akses untuk mengakses notifikasi mobile." }`
- **404 Not Found**: `{ "status": "error", "message": "Notifikasi tidak ditemukan." }`
- **422 Unprocessable Entity**: Validasi `token` / `platform` / `app_type` gagal.
