# KeputusanMassalController

> **Modul**: SPMB / **Base URL**: `/api/spmb` / **Autentikasi**: Bearer Token / **Dibuat/Diperbarui**: 2026-12-17

Keputusan massal atas pendaftar: **Lulus Administrasi**, **Gagal Administrasi**, **Lulus Seleksi**, dan **Konversi ke Mahasiswa**. Permintaan hanya membuat paket dan menyerahkannya ke antrean `spmb`; server memproses pendaftar **satu per satu** (berurutan, masing-masing di transaksinya sendiri) walau browser ditutup. Hasil dilaporkan per pendaftar. Membutuhkan worker antrean (`php artisan queue:work --queue=spmb,default`).

Pendaftar yang tidak memenuhi syarat **dilewati** (bukan error), pendaftar yang ditolak aturan bisnis (mis. daftar ulang belum lunas) berstatus **gagal**, tanpa membatalkan pendaftar lain. Aturan sama dengan keputusan satu per satu; konversi massal **tidak** memakai override `force`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/spmb/pendaftaran/keputusan-massal` | Buat paket keputusan massal (`201`) | ✅ `spmb.manage` (+ `spmb.seleksi.update` untuk `lulus_seleksi`) |
| GET | `/api/spmb/pendaftaran/keputusan-massal/{id}` | Progres dan hasil per pendaftar | ✅ `spmb.manage`, hanya pembuat paket/superadmin |
| GET | `/api/spmb/pendaftaran/keputusan-massal/terakhir` | Paket terakhir milik pengguna | ✅ `spmb.manage` |

---

## [POST] /api/spmb/pendaftaran/keputusan-massal

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body
| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `aksi` | string | ✅ | `lulus_administrasi`, `gagal_administrasi`, `lulus_seleksi`, `konversi` |
| `ids` | integer[] | ✅ | ID pendaftaran, 1-500, tanpa duplikat |
| `catatan` | string | ❌ | Catatan verifikasi (hanya aksi administrasi), maks. 1000 |

```json
{ "aksi": "lulus_administrasi", "ids": [12, 13, 14], "catatan": "Berkas lengkap" }
```

Aturan dilewati: sudah mahasiswa; `draft` (kecuali konversi); status sudah sama (administrasi); `gagal_administrasi`, sudah lulus seleksi, atau prodi belum dipilih (lulus seleksi, memakai prodi pilihan pertama); belum Lulus Administrasi (konversi).

### Response 201 Created
```json
{
  "status": "success",
  "message": "Keputusan massal diterima dan sedang diproses.",
  "data": {
    "id": 5, "aksi": "lulus_administrasi", "status": "menunggu",
    "total": 3, "diproses": 0, "berhasil": 0, "dilewati": 0, "gagal": 0,
    "hasil": [], "error": null, "selesai_at": null
  }
}
```

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "status": "error", "message": "Anda tidak berwenang menjalankan keputusan ini." }
```

### Response 400 (masih ada paket aktif milik pengguna; paket tanpa kemajuan 30 menit dianggap macet)
```json
{
  "status": "error",
  "message": "Masih ada keputusan massal yang sedang diproses. Tunggu sampai selesai.",
  "errors": { "paket_id": [5] }
}
```

### Response 422
```json
{
  "message": "The selected aksi is invalid.",
  "errors": { "aksi": ["The selected aksi is invalid."], "ids": ["The ids field is required."] }
}
```

---

## [GET] /api/spmb/pendaftaran/keputusan-massal/{id}

`status` paket: `menunggu`, `berjalan`, `selesai`, `gagal` (kegagalan sistem; lihat `error`). `hasil[].hasil`: `berhasil`, `dilewati`, `gagal`.

### Response 200
```json
{
  "status": "success",
  "message": "Progres keputusan massal berhasil dimuat.",
  "data": {
    "id": 5, "aksi": "lulus_administrasi", "status": "selesai",
    "total": 3, "diproses": 3, "berhasil": 1, "dilewati": 1, "gagal": 1,
    "hasil": [
      { "id": 12, "no_pendaftaran": "REG-1", "nama": "UJI 1", "hasil": "berhasil", "pesan": "Lulus Administrasi" },
      { "id": 13, "no_pendaftaran": "REG-2", "nama": "UJI 2", "hasil": "dilewati", "pesan": "Pendaftaran masih draf" },
      { "id": 14, "no_pendaftaran": "REG-3", "nama": "UJI 3", "hasil": "gagal", "pesan": "Gagal diproses, periksa log server." }
    ],
    "error": null, "selesai_at": "2026-12-17T08:00:00.000000Z"
  }
}
```

### Response 401
```json
{ "message": "Unauthenticated." }
```

### Response 403
```json
{ "status": "error", "message": "Bukan paket keputusan Anda." }
```

### Response 404
```json
{ "status": "error", "message": "Paket keputusan tidak ditemukan." }
```

---

## [GET] /api/spmb/pendaftaran/keputusan-massal/terakhir

Paket terakhir milik pengguna (untuk melanjutkan tampilan progres setelah halaman dimuat ulang). `data` bernilai `null` bila belum pernah ada.

### Response 200
```json
{ "status": "success", "message": "Paket keputusan massal terakhir berhasil dimuat.", "data": { "id": 5, "status": "berjalan", "total": 40, "diproses": 12, "berhasil": 10, "dilewati": 1, "gagal": 1, "hasil": [], "aksi": "konversi", "error": null, "selesai_at": null } }
```

### Response 401
```json
{ "message": "Unauthenticated." }
```

---

### Catatan
> - Tabel `spmb_keputusan_massal` (migrasi `2026_12_17_100000`). Perlu `php artisan migrate`.
> - Konversi massal menerbitkan NIM (prefix prodi wajib terisi) dan memakai pemeriksaan yang sama dengan `POST /pendaftaran/{id}/konversi-mahasiswa`.
> - Audit log: tiap aksi memakai jejak yang sama dengan jalur satu per satu, ditambah ringkasan `keputusan_massal`.
