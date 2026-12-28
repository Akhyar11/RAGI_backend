# MobileMahasiswaController

> **Modul**: Aplikasi Mobile Mahasiswa (LMS, Presensi QR 30 Detik, SIAKAD, & SIKEU)  
> **Base URL**: `/api/v1/mobile/mahasiswa`  
> **Autentikasi**: Bearer Token (`auth:api`) + wajib memiliki profil `Mahasiswa` (`siakad_mahasiswa.user_id`)  
> **Dibuat**: 2026-11-09  
> **Diperbarui**: 2026-11-26

## Aturan Otorisasi & Periode Aktif

1. **Isolasi Peran Mahasiswa Murni**: Semua endpoint di bawah `/api/v1/mobile/mahasiswa/*` memvalidasi bahwa pengguna yang login memiliki profil `Mahasiswa` aktif di `siakad_mahasiswa`. Akun Super Admin atau Dosen tanpa profil `Mahasiswa` ditolak dengan status `403 Forbidden`.
2. **Default Periode Akademik Aktif**: Seluruh endpoint yang menerima query `?tahun_akademik_id=` secara otomatis menampilkan data **Periode Akademik Aktif (`is_active = true`)** apabila parameter tidak dikirim. Mahasiswa dapat berpindah ke periode lama menggunakan daftar dari `GET /api/v1/mobile/mahasiswa/periode`.

##Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| POST | `/api/v1/mobile/mahasiswa/auth/login` | Login khusus aplikasi mobile mahasiswa (MyIn-U Student) tanpa gate Turnstile web | ❌ Publik |
| GET | `/api/v1/mobile/mahasiswa/home` | Beranda terpadu (Profil, Periode Aktif, Sesi Presensi Aktif 30d, Jadwal Hari Ini, Ringkasan LMS, & Tagihan SIKEU) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/periode` | Daftar seluruh periode akademik + penanda periode aktif (`active_periode_id`) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/presensi/sesi-aktif` | Daftar sesi presensi kelas yang sedang dibuka dosen pada hari ini | ✅ `siakad.kelas.read` |
| POST | `/api/v1/mobile/mahasiswa/presensi/scan` | Scan QR (`RAG-PRESENSI:{pertemuan_id}:{token}`) atau input token 6 digit (rotasi 30 detik) | ✅ `lms.presensi.create` |
| POST | `/api/v1/mobile/mahasiswa/presensi/check-in` | Alias self check-in mahasiswa (kontrak identik dengan `/presensi/scan`) | ✅ `lms.presensi.create` |
| POST | `/api/v1/mobile/mahasiswa/presensi/pertemuan/{pertemuanId}/izin` | Ajukan permohonan izin/sakit beserta unggah surat bukti (private storage) | ✅ `lms.presensi.create` |
| GET | `/api/v1/mobile/mahasiswa/presensi/pertemuan/{pertemuanId}` | Detail status presensi & pengajuan izin mahasiswa pada pertemuan tertentu | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/presensi/rekap` | Rekapitulasi kehadiran per mata kuliah beserta status kelayakan UAS (`eligible_uas`) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/overview` | Ringkasan dashboard LMS mahasiswa pada periode terpilih | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/kelas` | Daftar kelas perkuliahan LMS yang diikuti mahasiswa (paginated) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/kelas/{kelasId}` | Detail kelas LMS (16 pertemuan, materi, tugas, quiz, absensi) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/kelas/{kelasId}/rekap-absensi` | Rekap kehadiran pribadi mahasiswa pada satu kelas tertentu | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/pertemuan/{pertemuanId}` | Detail satu pertemuan LMS (jurnal dosen, materi, tugas, quiz, status presensi) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/tugas` | Daftar seluruh tugas mahasiswa lintas kelas (paginated) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/tryout` | Daftar tryout kelas & ujian khusus di luar mata kuliah (paginated) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/lms/forum` | Daftar topik diskusi forum kelas (paginated) | ✅ `lms.forum.read` |
| GET | `/api/v1/mobile/mahasiswa/siakad/profil` | Biodata akademik mahasiswa, Dosen PA, & payload QR KTM Digital (`ktm_qr_payload`) | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/siakad/jadwal` | Jadwal kuliah mingguan & daftar jadwal hari ini | ✅ `siakad.kelas.read` |
| GET | `/api/v1/mobile/mahasiswa/siakad/krs` | Kartu Rencana Studi (KRS) per periode akademik | ✅ `siakad.krs.read` |
| GET | `/api/v1/mobile/mahasiswa/siakad/khs` | Kartu Hasil Studi (KHS), IPS semester, & rincian nilai per periode | ✅ `siakad.nilai.read` |
| GET | `/api/v1/mobile/mahasiswa/siakad/transkrip` | Transkrip nilai kumulatif sementara, total SKS lulus, & IPK | ✅ `siakad.nilai.read` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/ringkasan` | Ringkasan keuangan mahasiswa (total tagihan, terbayar, tunggakan, beasiswa, dispensasi aktif) | ✅ `sikeu.tagihan.read` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/tagihan` | Daftar invoice/tagihan mahasiswa beserta rincian item & potongan beasiswa | ✅ `sikeu.tagihan.read` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/pembayaran` | Riwayat transaksi pembayaran & nomor kwitansi resmi | ✅ `sikeu.tagihan.read` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/beasiswa` | Riwayat penerimaan beasiswa mahasiswa | ✅ `sikeu.tagihan.read` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/dispensasi` | Riwayat pengajuan dispensasi cicilan/penundaan pembayaran & peringatan tunggakan | ✅ `sikeu.dispensasi.read` |
| POST | `/api/v1/mobile/mahasiswa/sikeu/checkout-batch` | Buat transaksi Payment Gateway gabungan (mendukung pilihan `gateway_name` termasuk `bsn_h2h` multi-tagihan) | ✅ `sikeu.pembayaran.create` |
| DELETE | `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}` | Batalkan invoice mandiri / billing H2H yang belum dibayar agar komponen kembali tersedia | ✅ `sikeu.pembayaran.create` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/komponen-pembayaran` | Komponen pembayaran wajib (semester berjalan) & mendatang berdasarkan angkatan/prodi | ✅ `sikeu.tagihan.read` |
| POST | `/api/v1/mobile/mahasiswa/sikeu/buat-tagihan` | Buat tagihan & invoice mandiri dari komponen `setting_tarif_ids` yang dipilih mahasiswa | ✅ `sikeu.pembayaran.create` |
| GET | `/api/v1/mobile/mahasiswa/sikeu/payment-channels` | Kanal pembayaran aktif yang dikonfigurasi admin (Midtrans / Xendit / BSN H2H) | ✅ `sikeu.tagihan.read` |
| POST | `/api/v1/mobile/mahasiswa/sikeu/invoice-batch` | Checklist tagihan mahasiswa -> buat invoice gabungan & VA (termasuk BSN) | ✅ `sikeu.pembayaran.create` |
| POST | `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}/terbitkan-h2h` | Terbitkan billing H2H BSN milik mahasiswa yang sedang login | ✅ `sikeu.pembayaran.create` |
| POST | `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}/checkout` | Buat transaksi Payment Gateway aktif (Midtrans Snap / Xendit) untuk tagihan mahasiswa | ✅ `sikeu.pembayaran.create` |

---

## Headers Standar (Berlaku untuk Seluruh Endpoint)

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` (atau `multipart/form-data` untuk upload izin) | Hanya POST |

---

## 0. POST /api/v1/mobile/mahasiswa/auth/login

> Login khusus aplikasi mobile mahasiswa (MyIn-U Student) tanpa gate Turnstile web. Mendukung autentikasi menggunakan `nim`, `username`, atau `email`.

### Request Body

```json
{
    "login": "202401001",
    "password": "password123",
    "device_name": "myinu-student-mobile"
}
```

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Login mahasiswa berhasil.",
    "data": {
        "token": "eyJ0eXAiOiJKV1QiLCJhbGciOi...",
        "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOi...",
        "token_type": "Bearer",
        "user": {
            "id": 12,
            "name": "Budi Santoso",
            "username": "202401001",
            "email": "budi@kampus.ac.id",
            "roles": ["mahasiswa"]
        },
        "mahasiswa": {
            "id": 45,
            "nim": "202401001",
            "nama_lengkap": "Budi Santoso",
            "prodi": "D3 Teknik Informatika"
        }
    }
}
```

### Response Error

- **422 Unprocessable Entity (Kredensial Salah / Akun Non-Aktif / Bukan Mahasiswa)**:
  ```json
  {
      "status": "error",
      "message": "Data yang diberikan tidak valid.",
      "errors": {
          "identifier": [
              "Kredensial login tidak cocok dengan data kami."
          ]
      }
  }
  ```

## Response Error Standar (Berlaku untuk Seluruh Endpoint)

**400 Bad Request**
```json
{
    "status": "error",
    "message": "Permintaan tidak dapat diproses."
}
```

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
    "message": "Endpoint ini khusus untuk akun Mahasiswa aktif."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Data yang diminta tidak ditemukan."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "token": ["Token presensi sudah kedaluwarsa atau tidak cocok."]
    }
}
```

---

## 1. GET `/api/v1/mobile/mahasiswa/home`

> Mengambil ringkasan terpadu untuk layar Beranda (Home) aplikasi mobile mahasiswa.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik tertentu |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Data beranda aplikasi mobile mahasiswa berhasil diambil.",
    "data": {
        "mahasiswa": {
            "id": 12,
            "nim": "2501001",
            "nama_lengkap": "Mahasiswa Mobile Satu",
            "angkatan": 2025,
            "kelas": "25A",
            "jalur_kelas": "reguler",
            "semester_berjalan": 1,
            "status_mahasiswa": "aktif",
            "program_studi": {
                "id": 1,
                "kode_prodi": "TI",
                "nama_prodi": "Teknik Informatika",
                "jenjang": "S1"
            }
        },
        "periode_aktif": {
            "id": 4,
            "kode_tahun": "20251",
            "nama_tahun": "2025/2026 Ganjil",
            "semester": "ganjil",
            "is_active": true
        },
        "sesi_presensi_aktif": [],
        "jadwal_hari_ini": [],
        "lms_ringkasan": {
            "total_kelas": 6,
            "tugas_aktif_belum_kumpul": 1,
            "tryout_mendatang": []
        },
        "sikeu_ringkasan": {
            "total_tagihan": 4000000,
            "total_potongan": 500000,
            "total_terbayar": 1500000,
            "total_sisa_tagihan": 2500000,
            "jumlah_invoice_belum_lunas": 1
        }
    }
}
```

---

## 2. GET `/api/v1/mobile/mahasiswa/periode`

> Mengambil seluruh daftar periode akademik beserta ID periode akademik aktif (`active_periode_id`).

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar periode akademik berhasil diambil.",
    "data": {
        "active_periode_id": 4,
        "items": [
            {
                "id": 4,
                "kode_tahun": "20251",
                "nama_tahun": "2025/2026 Ganjil",
                "semester": "ganjil",
                "is_active": true
            }
        ]
    }
}
```

---

## 3. GET `/api/v1/mobile/mahasiswa/presensi/sesi-aktif`

> Mengambil daftar sesi presensi kelas yang sedang dibuka dosen pada periode terpilih.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar sesi presensi aktif berhasil diambil.",
    "data": [
        {
            "pertemuan_id": 88,
            "pertemuan_ke": 1,
            "tanggal": "2026-11-09",
            "jam_mulai": "08:00",
            "jam_selesai": "09:40",
            "materi": "Arsitektur Mobile & REST API",
            "kelas_id": 15,
            "kode_kelas": "IF-A",
            "nama_kelas": "Kelas IF-A",
            "mata_kuliah": "Pemrograman Mobile",
            "ruangan": "Lab 1",
            "sudah_absen": false,
            "status_absensi": null,
            "waktu_absen": null
        }
    ]
}
```

---

## 4. POST `/api/v1/mobile/mahasiswa/presensi/scan`

> Mencatat kehadiran mahasiswa melalui pemindaian QR Code dinamis (`RAG-PRESENSI:{pertemuan_id}:{token}`) yang berputar setiap 30 detik, atau input manual token 6 karakter.

### Request Body

```json
{
    "qr_payload": "RAG-PRESENSI:88:849201",
    "pertemuan_id": 88,
    "token": "849201",
    "device_info": "Android 15 - Pixel 8",
    "latitude": -6.914744,
    "longitude": 107.609810
}
```

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Presensi berhasil dicatat melalui QR/Token scanner.",
    "data": {
        "pertemuan_id": 88,
        "kelas_id": 15,
        "pertemuan_ke": 1,
        "mahasiswa_id": 12,
        "nim": "2501001",
        "nama_mahasiswa": "Mahasiswa Mobile Satu",
        "is_present": true,
        "waktu_scan": "2026-11-09T08:12:10+07:00"
    }
}
```

---

### Alias: `POST /api/v1/mobile/mahasiswa/presensi/check-in`

> Disediakan untuk aplikasi mobile yang ingin memakai nama aksi `check-in` yang eksplisit. **Kontrak, permission (`lms.presensi.create`), validasi, cutoff SIMPEG, audit, dan response identik dengan `/presensi/scan` pada bagian 4** — keduanya memanggil `LmsService::scanTokenAbsensi()` yang sama, tanpa duplikasi logika presensi. Pasangan API LMS-nya adalah `POST /api/v1/lms/presensi/check-in`.

#### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` (Passport) | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

#### Request Body

```json
{
    "qr_payload": "RAG-PRESENSI:88:849201",
    "device_info": "Android 15 - Pixel 8",
    "latitude": -6.914744,
    "longitude": 107.609810
}
```

Atau kirim `pertemuan_id` beserta `token` 6 digit. Tidak ada query parameter pagination pada endpoint aksi ini.

#### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Presensi berhasil dicatat melalui QR/Token scanner.",
    "data": {
        "pertemuan_id": 88,
        "pertemuan_ke": 1,
        "tanggal": "2026-11-09",
        "materi": "Pemrograman Mobile Terpadu",
        "kelas_id": 15,
        "kode_kelas": "IF-MOB-A",
        "nama_kelas": "Kelas Mobile A",
        "mata_kuliah": "Pemrograman Mobile Terpadu",
        "status": "hadir",
        "waktu_absen": "2026-11-09T08:12:10.000000Z"
    }
}
```

#### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** (tanpa izin `lms.presensi.create` atau akun tanpa profil Mahasiswa aktif)
```json
{
    "status": "error",
    "message": "Endpoint aplikasi mobile mahasiswa hanya dapat diakses oleh akun dengan profil Mahasiswa aktif."
}
```

**422 Unprocessable Entity** (QR/token tidak cocok, kedaluwarsa, sesi ditutup, Mahasiswa di luar KRS, atau cutoff SIMPEG)
```json
{
    "status": "error",
    "message": "Token absensi tidak cocok atau tidak valid.",
    "errors": {
        "token": ["Token absensi tidak cocok atau tidak valid."]
    }
}
```

---

## 5. POST `/api/v1/mobile/mahasiswa/presensi/pertemuan/{pertemuanId}/izin`

> Mengajukan permohonan izin atau sakit untuk suatu pertemuan perkuliahan beserta unggah bukti surat (disimpan di private storage).

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan perkuliahan |

### Request Body (`multipart/form-data`)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `tipe_izin_id` | integer | ❌ | ID referensi tipe izin (`spmb_master_referensi`) |
| `tipe_izin` | string (`izin`\|`sakit`) | ❌ | Tipe pengajuan izin/sakit |
| `alasan` | string | ✅ | Alasan lengkap ketidakhadiran |
| `file_surat` | file (`pdf,jpg,jpeg,png`, maks 2MB) | ❌ | Lampiran surat dokter/dispensasi |

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Permohonan izin absensi berhasil diajukan.",
    "data": {
        "id": 5,
        "pertemuan_id": 88,
        "mahasiswa_id": 12,
        "tipe_izin": "sakit",
        "alasan": "Rawat jalan di klinik kampus",
        "status": "pending",
        "created_at": "2026-11-09T08:00:00.000000Z"
    }
}
```

---

## 6. GET `/api/v1/mobile/mahasiswa/presensi/rekap`

> Mengambil rekapitulasi kehadiran per kelas mata kuliah pada periode akademik terpilih beserta status kelayakan mengikuti UAS (`eligible_uas`).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Rekap kehadiran perkuliahan mahasiswa berhasil diambil.",
    "data": {
        "tahun_akademik_id": 4,
        "items": [
            {
                "kelas_id": 15,
                "kode_kelas": "IF-A",
                "nama_kelas": "Kelas IF-A",
                "kode_mk": "IF301",
                "nama_mk": "Pemrograman Mobile",
                "sks": 3,
                "total_pertemuan_terlaksana": 1,
                "hadir": 1,
                "izin": 0,
                "sakit": 0,
                "alfa": 0,
                "persentase_kehadiran": 100,
                "batas_minimal_persen": 75,
                "eligible_uas": true
            }
        ]
    }
}
```

---

## 7. GET `/api/v1/mobile/mahasiswa/lms/overview`

> Mengambil statistik ringkasan aktivitas LMS mahasiswa pada periode terpilih.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Ringkasan LMS mahasiswa berhasil diambil.",
    "data": {
        "role": "mahasiswa",
        "tahun_akademik_id": 4,
        "ringkasan": {
            "kelas": 6,
            "tugas_aktif": 2,
            "tryout_aktif": 1,
            "forum_topik": 4,
            "notifikasi_belum_dibaca": 0
        },
        "tambahan": {
            "tugas_belum_dikumpul": 1,
            "tryout_selesai": 0
        },
        "tren": []
    }
}
```

---

## 8. GET `/api/v1/mobile/mahasiswa/lms/kelas`

> Mengambil daftar kelas perkuliahan LMS yang diikuti mahasiswa (mendukung pagination, pencarian, & filter periode).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |
| `search` | string | ❌ | — | Cari nama/kode kelas atau mata kuliah |
| `sort_by` | string | ❌ | `created_at` | Kolom urut (`id`, `nama_kelas`, `kode_kelas`, `created_at`, `updated_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar kelas LMS mahasiswa berhasil diambil.",
    "data": [
        {
            "id": 15,
            "kode_kelas": "IF-A",
            "nama_kelas": "Kelas IF-A",
            "hari": "Senin",
            "jam_mulai": "08:00",
            "jam_selesai": "09:40"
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

---

## 9. GET `/api/v1/mobile/mahasiswa/lms/kelas/{kelasId}`

> Mengambil detail lengkap satu kelas LMS beserta daftar pertemuan dan progres kehadiran mahasiswa.

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `kelasId` | integer | ✅ | ID kelas perkuliahan |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Detail kelas LMS berhasil diambil.",
    "data": {
        "kelas": {
            "id": 15,
            "kode_kelas": "IF-A",
            "nama_kelas": "Kelas IF-A"
        },
        "viewer_context": {
            "viewer_mode": "mahasiswa",
            "is_peserta_krs": true,
            "can_participate": true
        },
        "pertemuans": []
    }
}
```

---

## 10. GET `/api/v1/mobile/mahasiswa/lms/pertemuan/{pertemuanId}`

> Mengambil detail satu pertemuan perkuliahan LMS (materi, tugas, kuis, jurnal dosen, dan status absensi pribadi mahasiswa).

### Path Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `pertemuanId` | integer | ✅ | ID pertemuan perkuliahan |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Detail pertemuan LMS berhasil diambil.",
    "data": {
        "pertemuan": {
            "id": 88,
            "pertemuan_ke": 1,
            "materi": "Arsitektur Mobile & REST API",
            "status_pertemuan": "berlangsung"
        },
        "my_absensi": {
            "status": "hadir",
            "is_submitted": true
        },
        "materi_list": [],
        "tugas_list": [],
        "quiz_list": []
    }
}
```

---

## 11. GET `/api/v1/mobile/mahasiswa/lms/tugas`

> Mengambil daftar seluruh tugas perkuliahan milik mahasiswa lintas kelas (paginated).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari judul atau deskripsi tugas |
| `sort_by` | string | ❌ | `created_at` | Kolom urut (`id`, `judul`, `deadline_at`, `created_at`, `updated_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar tugas LMS mahasiswa berhasil diambil.",
    "data": [
        {
            "id": 21,
            "judul": "Implementasi Scanner QR Mobile",
            "deadline_at": "2026-11-16T23:59:00.000000Z",
            "maks_nilai": 100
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

---

## 12. GET `/api/v1/mobile/mahasiswa/lms/tryout`

> Mengambil daftar tryout mata kuliah maupun tryout ujian khusus (di luar mata kuliah) yang diikuti mahasiswa (paginated).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |
| `kelas_id` | integer | ❌ | — | Filter kelas tertentu |
| `standalone` | boolean | ❌ | — | `true` hanya ujian khusus di luar MK, `false` hanya tryout kelas |
| `search` | string | ❌ | — | Cari judul tryout |
| `sort_by` | string | ❌ | `id` | Kolom urut (`id`, `judul`, `durasi_menit`, `dibuka_at`, `ditutup_at`, `created_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar tryout & ujian khusus mahasiswa berhasil diambil.",
    "data": [
        {
            "id": 9,
            "kelas_id": null,
            "tipe": "tryout",
            "judul": "Tryout Ujian Kompetensi Angkatan 2025",
            "durasi_menit": 90,
            "soal_count": 50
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

---

## 13. GET `/api/v1/mobile/mahasiswa/lms/forum`

> Mengambil daftar topik diskusi forum dari seluruh kelas yang diikuti mahasiswa (paginated).

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |
| `kelas_id` | integer | ❌ | — | Filter kelas tertentu |
| `is_pinned` | boolean | ❌ | — | Filter topik yang disematkan |
| `search` | string | ❌ | — | Cari judul topik diskusi |
| `sort_by` | string | ❌ | `id` | Kolom urut (`id`, `judul`, `created_at`, `updated_at`) |
| `sort_order` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah item per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar topik forum diskusi berhasil diambil.",
    "data": [
        {
            "id": 3,
            "kelas_id": 15,
            "judul": "Diskusi Arsitektur REST API Mobile",
            "is_pinned": true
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

---

## 14. GET `/api/v1/mobile/mahasiswa/siakad/profil`

> Mengambil biodata akademik mahasiswa, informasi Program Studi, Dosen Pembimbing Akademik (PA), dan payload QR Kartu Tanda Mahasiswa Digital (`ktm_qr_payload`).

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Profil akademik & KTM digital mahasiswa berhasil diambil.",
    "data": {
        "id": 12,
        "nim": "2501001",
        "nama_lengkap": "Mahasiswa Mobile Satu",
        "angkatan": 2025,
        "kelas": "25A",
        "jalur_kelas": "reguler",
        "semester_berjalan": 1,
        "status_mahasiswa": "aktif",
        "ktm_qr_payload": "RAG-KTM:2501001:12",
        "program_studi": {
            "id": 1,
            "kode_prodi": "TI",
            "nama_prodi": "Teknik Informatika",
            "jenjang": "S1"
        },
        "dosen_wali": null
    }
}
```

---

## 15. GET `/api/v1/mobile/mahasiswa/siakad/jadwal`

> Mengambil jadwal kuliah mingguan serta jadwal hari ini pada periode akademik terpilih.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Jadwal kuliah mahasiswa berhasil diambil.",
    "data": {
        "tahun_akademik_id": 4,
        "hari_ini": "Senin",
        "jadwal_hari_ini": [],
        "jadwal_mingguan": [
            {
                "kelas_id": 15,
                "kode_kelas": "IF-A",
                "nama_kelas": "Kelas IF-A",
                "kode_mk": "IF301",
                "nama_mk": "Pemrograman Mobile",
                "sks": 3,
                "hari": "Senin",
                "jam_mulai": "08:00",
                "jam_selesai": "09:40",
                "ruangan": "Lab 1",
                "dosen_pengampu": ["Dr. Dosen Pengampu, M.Kom."]
            }
        ]
    }
}
```

---

## 16. GET `/api/v1/mobile/mahasiswa/siakad/krs`

> Mengambil Kartu Rencana Studi (KRS) mahasiswa beserta daftar mata kuliah dan total SKS pada periode terpilih.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Data KRS mahasiswa berhasil diambil.",
    "data": {
        "tahun_akademik_id": 4,
        "krs": {
            "id": 31,
            "semester": 1,
            "status": "disetujui",
            "total_sks": 3,
            "items": [
                {
                    "krs_detail_id": 90,
                    "kelas_id": 15,
                    "kode_kelas": "IF-A",
                    "nama_kelas": "Kelas IF-A",
                    "kode_mk": "IF301",
                    "nama_mk": "Pemrograman Mobile",
                    "sks": 3
                }
            ]
        }
    }
}
```

---

## 17. GET `/api/v1/mobile/mahasiswa/siakad/khs`

> Mengambil Kartu Hasil Studi (KHS), Indeks Prestasi Semester (IPS), dan rincian nilai per mata kuliah pada periode terpilih.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `tahun_akademik_id` | integer | ❌ | Periode Aktif | Filter periode akademik |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Data KHS mahasiswa berhasil diambil.",
    "data": {
        "tahun_akademik_id": 4,
        "khs": {
            "krs_id": 31,
            "semester": 1,
            "total_sks": 3,
            "total_mutu": 12,
            "ips": 4.0,
            "items": [
                {
                    "krs_detail_id": 90,
                    "kode_mk": "IF301",
                    "nama_mk": "Pemrograman Mobile",
                    "sks": 3,
                    "nilai_angka": 88.5,
                    "nilai_huruf": "A",
                    "nilai_indeks": 4.0,
                    "mutu": 12.0,
                    "is_locked": true
                }
            ]
        }
    }
}
```

---

## 18. GET `/api/v1/mobile/mahasiswa/siakad/transkrip`

> Mengambil transkrip nilai kumulatif sementara mahasiswa beserta total SKS lulus dan IPK.

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Transkrip nilai sementara mahasiswa berhasil diambil.",
    "data": {
        "mahasiswa": {
            "id": 12,
            "nim": "2501001",
            "nama_lengkap": "Mahasiswa Mobile Satu"
        },
        "total_sks_lulus": 3,
        "total_mutu": 12.0,
        "ipk": 4.0,
        "items": [
            {
                "kode_mk": "IF301",
                "nama_mk": "Pemrograman Mobile",
                "sks": 3,
                "semester": 1,
                "nilai_angka": 88.5,
                "nilai_huruf": "A",
                "nilai_indeks": 4.0,
                "mutu": 12.0
            }
        ]
    }
}
```

---

## 19. GET `/api/v1/mobile/mahasiswa/sikeu/ringkasan`

> Mengambil ringkasan posisi keuangan mahasiswa (total tagihan, potongan beasiswa, total terbayar, sisa tunggakan, dan jumlah beasiswa/dispensasi aktif).

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Ringkasan keuangan mahasiswa berhasil diambil.",
    "data": {
        "total_tagihan": 4000000,
        "total_potongan": 500000,
        "total_terbayar": 1500000,
        "total_sisa_tagihan": 2500000,
        "jumlah_invoice": 1,
        "jumlah_invoice_lunas": 0,
        "jumlah_invoice_belum_lunas": 1,
        "beasiswa_aktif_count": 1,
        "dispensasi_aktif_count": 0,
        "memiliki_tunggakan_dispensasi": false
    }
}
```

---

## 20. GET `/api/v1/mobile/mahasiswa/sikeu/tagihan`

> Mengambil daftar seluruh invoice/tagihan milik profil mahasiswa yang terhubung ke akun login, termasuk komponen yang ditetapkan admin, sumber tagihan, status approval, dan kelayakan pembayaran.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `status` | string | ❌ | — | Filter berdasarkan status tagihan; gunakan `all` untuk semua status |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar tagihan & invoice mahasiswa berhasil diambil.",
    "data": {
        "ringkasan": {
            "total_tagihan": 4500000,
            "total_sisa_bayar": 2500000
        },
        "tagihan": [
            {
                "id": 44,
                "nomor_tagihan": "INV-20251-2501001",
                "source_system": "SIAKAD",
                "tahun_akademik_id": 12,
                "total_tagihan": 4500000,
                "total_potongan_beasiswa": 500000,
                "total_denda": 0,
                "total_bayar": 1500000,
                "sisa_bayar": 2500000,
                "status": "sebagian",
                "requires_approval": true,
                "status_approval": "approved",
                "can_pay": true,
                "h2h_billing_id": 9911,
                "h2h_id_tagihan": "BILL-9911",
                "h2h_custid": "20240001",
                "h2h_base_amount": 2500000,
                "h2h_admin_fee": 2750,
                "h2h_total_bridge": 2502750,
                "jatuh_tempo": "2026-12-01",
                "rincian_komponen": []
            }
        ]
    }
}
```

`can_pay` bernilai `false` jika tagihan lunas/tidak memiliki sisa, belum disetujui admin keuangan, atau sedang menunggu verifikasi pembayaran manual.
Field nominal `h2h_*` berisi snapshot billing H2H dan fee yang diterbitkan; nilainya `null` sebelum billing H2H diterbitkan. Perubahan konfigurasi fee tidak mengubah snapshot billing yang sudah ada.

---

## 21. GET `/api/v1/mobile/mahasiswa/sikeu/pembayaran`

> Mengambil riwayat transaksi pembayaran dan nomor kwitansi resmi mahasiswa.

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Riwayat pembayaran mahasiswa berhasil diambil.",
    "data": [
        {
            "id": 71,
            "tagihan_id": 44,
            "nomor_tagihan": "INV-20251-2501001",
            "nomor_kwitansi": "KWT-20251-0001",
            "jumlah_bayar": 1500000,
            "metode_pembayaran": "VA_BANK",
            "channel_bank": "BSI",
            "status_validasi": "valid",
            "tanggal_bayar": "2026-11-09T09:00:00+07:00"
        }
    ]
}
```

---

## 22. GET `/api/v1/mobile/mahasiswa/sikeu/beasiswa`

> Mengambil daftar riwayat penerimaan beasiswa mahasiswa yang memotong tagihan otomatis.

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar beasiswa mahasiswa berhasil diambil.",
    "data": [
        {
            "id": 3,
            "beasiswa_id": 1,
            "kode_beasiswa": "BEA-PRESTASI",
            "nama_beasiswa": "Beasiswa Prestasi Akademik",
            "tipe_potongan": "nominal",
            "nilai_potongan": 500000,
            "status_aktif": true
        }
    ]
}
```

---

## 23. GET `/api/v1/mobile/mahasiswa/sikeu/dispensasi`

> Mengambil daftar riwayat pengajuan dispensasi pembayaran mahasiswa beserta indikator peringatan apabila masih terdapat tunggakan dispensasi sebelumnya yang belum dilunasi.

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Daftar dispensasi pembayaran mahasiswa berhasil diambil.",
    "data": {
        "memiliki_tunggakan_dispensasi": false,
        "peringatan_tunggakan": null,
        "items": []
    }
}
```

---

## 24. GET `/api/v1/mobile/mahasiswa/sikeu/payment-channels`

> Mengambil informasi kanal pembayaran aktif yang dikonfigurasi admin (Midtrans, Xendit, atau BSN H2H).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

Tidak ada query parameter.

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Kanal pembayaran aktif berhasil dimuat.",
    "data": {
        "active_gateway": {
            "id": 1,
            "gateway_name": "midtrans",
            "environment": "sandbox",
            "is_active": true,
            "is_default": true,
            "va_fee": 4000,
            "vat_percent": 11,
            "charge_fee_to_payer": true,
            "admin_fee": 4440
        },
        "bsn_h2h_active": true,
        "bsn_admin_fee": 1500
    }
}
```

`admin_fee` adalah nilai yang digunakan checkout untuk gateway aktif, setelah memperhitungkan PPN dan pilihan admin untuk membebankan biaya kepada mahasiswa. `bsn_admin_fee` mengikuti konfigurasi H2H BSN; fallback Rp1.500 hanya digunakan bila belum ada konfigurasi gateway H2H.

### Response Error

* **`401 Unauthorized`**: Token tidak valid atau sesi berakhir.
* **`403 Forbidden`**: Pengguna tidak memiliki hak akses `sikeu.tagihan.read` atau bukan profil mahasiswa.

---

## 25. POST `/api/v1/mobile/mahasiswa/sikeu/invoice-batch`

> Membuat consolidated official invoice & nomor Virtual Account (VA) untuk checklist beberapa tagihan mahasiswa terpilih.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "tagihan_ids": [5, 6],
    "bank_kode": "BSN"
}
```

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Invoice berhasil dibuat.",
    "data": {
        "invoice_number": "INV-GABUNGAN-20261126-ABCD",
        "tanggal_terbit": "2026-11-26",
        "jatuh_tempo": "2026-12-26",
        "periode": "Semester 1",
        "mahasiswa": {
            "nama": "Ahmad Fauzi",
            "nim": "20240001",
            "prodi": "Teknik Informatika",
            "angkatan": 2024
        },
        "virtual_account": {
            "bank": "Bank BSN (Virtual Account)",
            "bank_kode": "BSN",
            "va_number": "9001220240001",
            "nominal_instruksi": 7500000,
            "expired_at": "2026-12-26 15:30:00"
        },
        "ringkasan": {
            "subtotal": 7500000,
            "potongan": 0,
            "denda": 0,
            "total_dibayar": 0,
            "sisa_tagihan": 7500000,
            "status": "belum_bayar",
            "jumlah_tagihan_terpilih": 2
        },
        "items": [
            {
                "deskripsi": "UKT Semester 1",
                "nama_biaya": "UKT",
                "tagihan_nomor": "INV-MHS-20260920-001",
                "nominal": 3750000,
                "potongan": 0,
                "nominal_bersih": 3750000
            }
        ]
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token kedaluwarsa / belum login.
* **`403 Forbidden`**: Pengguna tidak memiliki permission `sikeu.pembayaran.create`.
* **`422 Unprocessable Entity`**: Tagihan tidak ditemukan atau tidak ada tagihan terpilih.

---

## 26. POST `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}/terbitkan-h2h`

> Menerbitkan nomor billing H2H Bank Syariah Nasional (BSN) untuk tagihan milik mahasiswa yang sedang login.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### URL Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `id` | integer | ✅ | ID tagihan mahasiswa (`sikeu_tagihan_mahasiswa.id`) |

### Request Body

```json
{
    "force": false
}
```

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Billing H2H terbit. CUSTID 20240001 siap dibayar via BSN.",
    "data": {
        "custid": "20240001",
        "billnm": "Ahmad Fauzi",
        "amount": 3750000,
        "tagihan": {
            "id": 5,
            "nomor_tagihan": "INV-MHS-20260920-001",
            "h2h_custid": "20240001",
            "total_tagihan": 3750000,
            "status": "belum_bayar"
        }
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token kedaluwarsa.
* **`403 Forbidden`**: Akses ditolak (`sikeu.pembayaran.create`).
* **`404 Not Found`**: Tagihan tidak ditemukan atau bukan milik mahasiswa yang login.
* **`502 Bad Gateway`**: Gagal berkomunikasi dengan layanan BSN H2H upstream.

---

## 27. POST `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}/checkout`

> Menginisiasi transaksi gateway aktif untuk satu tagihan milik mahasiswa yang login. Gateway H2H menerbitkan billing BSN; Midtrans/Xendit membuat checkout tercatat.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### URL Parameters

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `id` | integer | ✅ | ID tagihan mahasiswa (`sikeu_tagihan_mahasiswa.id`) |

### Request Body

Tidak memerlukan request body (opsional payload kosong `{}`).

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Transaksi pembayaran berhasil dibuat.",
    "data": {
        "gateway_name": "midtrans",
        "order_id": "TAG-5-1732634400",
        "base_amount": 3750000,
        "admin_fee": 4440,
        "amount": 3754440,
        "token": "snap-token-xyz-123",
        "redirect_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-xyz-123",
        "expires_at": "2026-11-27T15:30:00.000000Z"
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token belum login atau tidak valid.
* **`403 Forbidden`**: Tidak memiliki izin `sikeu.pembayaran.create`.
* **`404 Not Found`**: Tagihan tidak ditemukan atau bukan milik akun mahasiswa.
* **`422 Unprocessable Entity`**: Tagihan sudah lunas, sisa nominal Rp 0, atau kredensial gateway belum lengkap.
* **`502 Bad Gateway`**: Upstream Payment Gateway gagal merespons atau membuat sesi transaksi.


---

## 27. Komponen Pembayaran Wajib & Mendatang — `GET /api/v1/mobile/mahasiswa/sikeu/komponen-pembayaran`

> Mengambil daftar komponen tarif (`sikeu_setting_tarif`) yang berlaku untuk angkatan, program studi, dan `program_khusus_id` mahasiswa (serta tarif global dengan `program_khusus_id IS NULL`), terbagi menjadi `pembayaran_wajib` dan `pembayaran_mendatang`. Pemilihan tarif memprioritaskan kombinasi `(prodi + program_khusus)` → `(global prodi + program_khusus)` → `(prodi + global jalur)` → `(global prodi + global jalur)`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (`200 OK`)

```json
{
    "status": "success",
    "message": "Komponen pembayaran wajib dan mendatang berhasil dimuat.",
    "data": {
        "angkatan": 2023,
        "semester_berjalan": 6,
        "pembayaran_wajib": [
            {
                "setting_tarif_id": 12,
                "master_biaya_id": 4,
                "kode": "SPP",
                "nama": "SPP Semester",
                "tipe": "perkuliahan",
                "nominal": 400000,
                "semester": 6,
                "is_recurring": true,
                "program_khusus_id": 4,
                "program_khusus": "Program Khusus K2",
                "jalur_kelas": "Reguler",
                "keterangan": null
            }
        ],
        "pembayaran_mendatang": [
            {
                "setting_tarif_id": 18,
                "master_biaya_id": 7,
                "kode": "KMHS-7",
                "nama": "Kemahasiswaan 7",
                "tipe": "kemahasiswaan",
                "nominal": 50000,
                "semester": 7,
                "is_recurring": false,
                "keterangan": null
            }
        ]
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token belum login atau tidak valid.
* **`403 Forbidden`**: Tidak memiliki izin `sikeu.tagihan.read`.

---

## 28. Buat Tagihan & Invoice Mandiri — `POST /api/v1/mobile/mahasiswa/sikeu/buat-tagihan`

> Mahasiswa memilih satu atau beberapa komponen `setting_tarif_ids` untuk dibuatkan `TagihanMahasiswa` beserta rincian `TagihanDetail` dan Virtual Account (BSN `73131013` + NIM/No. Daftar).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "setting_tarif_ids": [12, 18],
    "bank_kode": "BSN"
}
```

| Field | Type | Required | Validasi |
|---|---|---|---|
| `setting_tarif_ids` | integer[] | ✅ | `required\|array\|min:1`, tiap item `exists:sikeu_setting_tarif,id` |
| `bank_kode` | string | ❌ | Maks 20 karakter, default `BSN` |

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Tagihan & invoice berhasil dibuat.",
    "data": {
        "tagihan_id": 105,
        "invoice_number": "INV-INV-MHS-B23064-20261126181500",
        "virtual_account": {
            "bank": "Bank BSN (Virtual Account)",
            "bank_kode": "BSN",
            "va_number": "73131013B23064",
            "nominal_instruksi": 450000
        }
    }
}
```

### Response Error

* **`401 Unauthorized`**: Token belum login atau tidak valid.
* **`403 Forbidden`**: Tidak memiliki izin `sikeu.pembayaran.create`.
* **`422 Unprocessable Entity`**: `setting_tarif_ids` kosong, komponen tarif tidak aktif, atau tarif berasal dari `program_khusus_id` jalur lain yang tidak sesuai dengan jalur mahasiswa (tarif global `program_khusus_id IS NULL` tetap diperbolehkan).

```json
{
    "status": "error",
    "message": "Komponen tarif 'SPP Bulanan' hanya diperuntukkan bagi jalur Program Khusus K2 dan tidak sesuai dengan jalur mahasiswa.",
    "errors": {
        "setting_tarif_ids": [
            "Komponen tarif 'SPP Bulanan' hanya diperuntukkan bagi jalur Program Khusus K2 dan tidak sesuai dengan jalur mahasiswa."
        ]
    }
}
```


---

## POST `/api/v1/mobile/mahasiswa/sikeu/checkout-batch`

> Membuat transaksi Payment Gateway gabungan (Midtrans Snap / Xendit) untuk beberapa tagihan sekaligus dalam satu checkout.

### Request Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
    "tagihan_ids": [1, 2],
    "gateway_name": "bsn_h2h"
}
```

Field `gateway_name` bersifat opsional (`bsn_h2h`, `xendit`, `midtrans`). Jika dikosongkan, sistem memakai gateway default yang aktif. Untuk `bsn_h2h`, 1 atau lebih tagihan dapat dibayar dalam 1 transaksi dengan 1x biaya admin (default Rp 1.500).

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Transaksi pembayaran gabungan berhasil dibuat.",
    "data": {
        "gateway_name": "midtrans",
        "order_id": "TAGB-12-1796300000",
        "tagihan_ids": [1, 2],
        "base_amount": 2500000,
        "admin_fee": 4440,
        "amount": 2504440,
        "token": "snap-token-xyz",
        "redirect_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/..."
    }
}
```

`amount` adalah gross amount yang dikirim ke gateway (sisa pokok tagihan + biaya admin konfigurasi). Biaya admin tidak menambah nilai pokok tagihan yang dilunasi. Untuk BSN H2H, hanya satu tagihan yang dapat diterbitkan per transaksi; biaya H2H dibaca dari konfigurasi admin (termasuk PPN dan `charge_fee_to_payer`) dan ditampilkan dalam billing bank, di luar saldo tagihan RAG.
Nilai pokok dan biaya admin disimpan sebagai snapshot pada tagihan saat billing H2H diterbitkan. Checkout ulang memakai billing yang sama beserta nominal snapshot tersebut, walaupun admin kemudian mengubah konfigurasi biaya.

### Response Error

- **401 Unauthorized**:
  ```json
  {
      "status": "error",
      "message": "Unauthenticated."
  }
  ```
- **403 Forbidden**:
  ```json
  {
      "status": "error",
      "message": "Anda tidak memiliki izin untuk melakukan checkout tagihan ini."
  }
  ```
- **422 Unprocessable Entity**:
  ```json
  {
      "status": "error",
      "message": "Data yang diberikan tidak valid.",
      "errors": {
          "tagihan_ids": ["Pilih minimal satu tagihan yang belum lunas."]
      }
  }
  ```
- **502 Bad Gateway**:
  ```json
  {
      "status": "error",
      "message": "Gagal terhubung ke layanan Payment Gateway."
  }
  ```

---

## Tambahan Presensi per Pertemuan & Kelas

### GET `/api/v1/mobile/mahasiswa/presensi/pertemuan/{pertemuanId}`

Mengambil detail status presensi dan status pengajuan izin/sakit milik mahasiswa yang login untuk satu pertemuan tertentu (validasi keanggotaan kelas via KRS).

### GET `/api/v1/mobile/mahasiswa/lms/kelas/{kelasId}/rekap-absensi`

Mengambil rekap kehadiran pribadi mahasiswa (`hadir`, `sakit`, `izin`, `alfa`, `persen_kehadiran`, `memenuhi_syarat`) pada kelas tertentu.

---

## DELETE `/api/v1/mobile/mahasiswa/sikeu/tagihan/{id}`

> Membatalkan invoice mandiri (`INV-MHS-...`) atau billing H2H (`VA-...`) yang berstatus `belum_bayar`, `total_bayar = 0`, dan belum memiliki pembayaran pending/lunas agar komponen biaya kembali tersedia di daftar komponen.

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Invoice mandiri berhasil dibatalkan. Komponen kini tersedia kembali untuk dipilih.",
    "data": null
}
```

### Response Error (422 Unprocessable Entity)

```json
{
    "status": "error",
    "message": "Invoice yang sudah dibayar atau sedang diproses tidak dapat dibatalkan.",
    "errors": {
        "tagihan": ["Invoice yang sudah dibayar atau sedang diproses tidak dapat dibatalkan."]
    }
}
```
