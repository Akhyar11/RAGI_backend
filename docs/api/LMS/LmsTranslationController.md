# LmsTranslationController (Translasi Multi-Bahasa LMS)

> **Modul**: LMS  
> **Base URL**: `/api/v1/lms`  
> **Autentikasi**: Bearer Token (Passport) + `siakad.kelas.read` / `lms.pengaturan.manage`  
> **Dibuat**: 2026-12-03  

Menyediakan layanan translasi multi-bahasa (ID ↔ EN) untuk konten LMS (materi, deskripsi tugas, diskusi forum) dengan konfigurasi tersimpan pada `core_system_settings` dan cache persisten pada tabel `lms_translations`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/lms/translation/config` | Ambil konfigurasi translasi non-sensitif (`enabled`, `default_lang`, `mode`, `provider`, `supported`) | ✅ `siakad.kelas.read` |
| POST | `/api/v1/lms/translation/translate` | Terjemahkan teks dengan cache DB (`lms_translations`) | ✅ `siakad.kelas.read` |
| POST | `/api/v1/lms/translation/test` | Uji koneksi provider translasi aktif | ✅ `lms.pengaturan.manage` |

---

## GET /api/v1/lms/translation/config

Mengambil status aktivasi translasi dan bahasa default dari `core_system_settings` tanpa membocorkan API key.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Konfigurasi translasi LMS berhasil diambil.",
    "data": {
        "enabled": true,
        "default_lang": "id",
        "mode": "formal",
        "provider": "google",
        "supported": ["id", "en"]
    }
}
```

---

## POST /api/v1/lms/translation/translate

Menerjemahkan teks ke bahasa tujuan (`id` atau `en`) menggunakan provider aktif (`google`, `gemini`, `deepl`, atau `libretranslate`). Hasil di-cache berdasarkan hash SHA-256 pada tabel `lms_translations`. Bila provider eksternal gagal dihubungi, endpoint mengembalikan teks asli (`fallback: true`) agar UI tetap berjalan normal.

### Request Body

```json
{
    "text": "Selamat datang di perkuliahan Basis Data",
    "target_lang": "en",
    "source_lang": "auto",
    "mode": "formal",
    "context": "material"
}
```

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Teks berhasil diterjemahkan.",
    "data": {
        "translated_text": "Welcome to the Database course",
        "cached": false,
        "provider": "google",
        "fallback": false
    }
}
```

### Response Error

- **403 Forbidden**: Fitur translasi dinonaktifkan pada pengaturan modul (`lms_translation_enabled = false`).
- **422 Unprocessable Entity**: `text` kosong / melebihi 8000 karakter, atau `target_lang` tidak valid.

---

## POST /api/v1/lms/translation/test

Menguji konektivitas provider translasi aktif (khusus pemegang izin `lms.pengaturan.manage`) dan mencatat aktivitas ke `core_audit_logs`.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Koneksi provider translasi berhasil diuji.",
    "data": {
        "provider": "google",
        "test_text": "Selamat datang di Sistem Pembelajaran Daring Kampus Terintegrasi.",
        "translated_text": "Welcome to the Integrated Campus Online Learning System.",
        "cached": false
    }
}
```
