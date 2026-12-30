# PresensiController & Mobile Attendance API

> **Modul**: SIMPEG (Sistem Informasi Kepegawaian & Presensi Biometrik)  
> **Base URL**: `/api/v1` dan `/api/simpeg`  
> **Autentikasi**: Bearer Token (Passport/Sanctum) / X-API-KEY (Integrasi)  
> **Dibuat**: 2026-09-14  
> **Diperbarui**: 2026-12-30

Dokumentasi ini mencakup endpoint presensi karyawan berbasis biometrik wajah (Python port 8001), geofencing Haversine, dan jadwal shift dinamis yang digunakan oleh aplikasi **Mobile Android (Flutter)** dan dashboard **SIMPEG Web**.

---

## Daftar Endpoint Utama

### 1. Mobile Android & Presensi Karyawan (`/api/v1/...`)

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/v1/auth/login` | Login karyawan mobile (Email / Username / NIP / NIDN) | ❌ Publik |
| GET | `/api/v1/auth/profile` | Profil karyawan & status biometrik terdaftar | ✅ Bearer |
| GET | `/api/v1/auth/me` | Alias profil karyawan & informasi sesi | ✅ Bearer |
| POST | `/api/v1/auth/consent` | Rekam persetujuan pemrosesan biometrik (UU PDP) | ✅ Bearer |
| POST | `/api/v1/auth/enroll-face` | Daftarkan foto wajah multi-shot / embedding | ✅ Bearer |
| POST | `/api/v1/auth/reset-face` | Reset data biometrik wajah karyawan | ✅ Bearer |
| POST | `/api/v1/auth/logout` | Revoke token mobile | ✅ Bearer |
| GET | `/api/v1/attendance/today` | Status presensi, lokasi kantor & jadwal shift hari ini | ✅ Bearer |
| POST | `/api/v1/attendance/clock-in` | Presensi masuk (validasi GPS, Anti Fake GPS, Face Score) | ✅ Bearer |
| POST | `/api/v1/attendance/clock-out` | Presensi pulang (validasi GPS & Face Score) | ✅ Bearer |
| POST | `/api/v1/attendance/keterangan` | Pengajuan mandiri izin, sakit, atau dinas luar | ✅ Bearer |
| GET | `/api/v1/attendance/history` | Riwayat presensi bulanan milik karyawan login | ✅ Bearer |
| GET | `/api/v1/attendance/recap` | Rekap kehadiran bulanan per individu | ✅ Bearer |

### 2. Validasi Biometrik Wajah ke Python Port 8001 (`/api/v1/face/...`)

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/face/health` | Cek status & koneksi ke Python port 8001 | ❌ Publik |
| POST | `/api/v1/face/verify` | Verifikasi kecocokan foto live vs embedding referensi | ❌ Publik |
| POST | `/api/v1/face/extract` | Ekstrak vektor embedding (512 float) dari foto | ❌ Publik |
| POST | `/api/v1/face/enroll` | Multi-shot enrollment dari beberapa foto | ❌ Publik |

### 3. Integrasi Sistem Eksternal (`/api/v1/integration/...`)

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/integration/attendances` | Ambil daftar log absensi (filter tanggal, NIP, dept) | ✅ X-API-KEY |
| GET | `/api/v1/integration/attendances/{id}` | Detail log presensi lengkap dengan GPS audit | ✅ X-API-KEY |
| GET | `/api/v1/integration/attendances/recap` | Rekapitulasi kehadiran organisasi per bulan/tahun | ✅ X-API-KEY |

### 4. Otomasi Presensi, Toleransi Shift, Mesin Fingerprint & Cut-off (`/api/simpeg/presensi/...`)

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/simpeg/presensi/fingerprint/sync` | Sinkronisasi batch punch log mesin absensi biometrik | ✅ Bearer |
| POST | `/api/simpeg/presensi/daily-cutoff` | Eksekusi cut-off harian untuk menandai pegawai tidak hadir sebagai Alfa | ✅ Bearer |
| POST | `/api/simpeg/presensi/shift-assign-bulk` | Penugasan kelompok shift secara massal ke pegawai / unit kerja | ✅ Bearer |
| GET | `/api/simpeg/presensi/pegawai/{id}/office-locations` | Lokasi absen sah pegawai (utama + tambahan) | ✅ Bearer |
| PUT | `/api/simpeg/presensi/pegawai/{id}/office-locations` | Atur lokasi absen tambahan pegawai | ✅ Bearer |
| POST | `/api/simpeg/presensi/office-assign-bulk` | Tugaskan lokasi tambahan massal (misal semua dosen) | ✅ Bearer |
| POST | `/api/simpeg/presensi/koreksi` | Koreksi presensi pada matriks bundle oleh Admin dengan audit trail data asal | ✅ Bearer |
| GET | `/api/simpeg/presensi?type=bundle` | Daftar Rekapan Bundle Periode Presensi (dengan total pegawai & status pembayaran) | ✅ Bearer |
| GET | `/api/simpeg/presensi/{id}?bundle=1&view=matrix` | Rincian Bundle Matriks Presensi Siklus 26 - 25 | ✅ Bearer |
| POST | `/api/simpeg/presensi/{id}/process-payroll` | Kunci permanen bundle presensi & hasilkan draft payroll pegawai | ✅ Bearer |

---

## Daftar Kredensial Login Siap Pakai

Semua akun berikut menggunakan password default: `password`

| Peran | Username | Email | NIP | Nama Lengkap |
|---|---|---|---|---|
| Admin & Dosen | `admin` | `admin@kampus.ac.id` | `198501152010121001` | Dr. Wasis Utama, M.T. |
| Dosen Demo | `dosen` | `dosen@kampus.ac.id` | `199008152015122001` | Anisa Rahmawati, M.Kom. |
| Tendik Demo | `tendik` | `tendik@kampus.ac.id` | `199205102016031002` | Rahmat Hidayat, S.Kom. |
| Pimpinan / Dosen | `wasis` | `wasis@kampus.ac.id` | `198501152010121099` | Wasis Utama, Ph.D. |
| Admin SIMPEG | `admin_simpeg` | `admin.simpeg@kampus.ac.id` | `198811202012011003` | Staff Admin SIMPEG |
| Dosen Informatika | `if_dosen1` | `if.dosen1@kampus.ac.id` | `1991061520101101` | Prof. Dr. Ir. H. Ahmad Dahlan, M.Kom |
| Tendik Staff | `tendik_101` | `tendik_101@kampus.ac.id` | `199002102015032001` | Siti Rahmawati, A.Md. |

---

## Detail Request & Response

### POST `/api/v1/auth/login`
Mendukung body dengan key `username`, `email`, `login`, atau `identifier`.

**Request Body (Format 1 - via Username/Email/NIP):**
```json
{
  "username": "dosen",
  "password": "password",
  "device_name": "flutter-android-device"
}
```

*Atau menggunakan key `login`:*
```json
{
  "login": "199008152015122001",
  "password": "password"
}
```

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "success": true,
  "message": "Login berhasil",
  "token": "eyJ0eXAiOiJKV1QiLCJhbGci...",
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGci...",
  "token_type": "Bearer",
  "data": {
    "token": "eyJ0eXAiOiJKV1QiLCJhbGci...",
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGci...",
    "token_type": "Bearer",
    "user": {
      "id": 2,
      "name": "Anisa Rahmawati, M.Kom.",
      "username": "dosen",
      "email": "dosen@kampus.ac.id",
      "roles": ["dosen"]
    },
    "employee": {
      "id": 1,
      "employee_code": "199008152015122001",
      "nip": "199008152015122001",
      "nidn": null,
      "position": "dosen",
      "department": "Rektorat Universitas",
      "is_face_enrolled": false,
      "face_enrolled_at": null,
      "consent_pdp_at": null,
      "office": {
        "id": 1,
        "name": "Politeknik Indonusa Surakarta",
        "address": "Jl. KH Samanhudi No.84, Sondakan, Laweyan, Surakarta, Jawa Tengah 57147",
        "latitude": -7.5675,
        "longitude": 110.8036,
        "radius_meters": 150,
        "is_active": true
      },
      "shift": {
        "id": 1,
        "name": "Shift Reguler 5 Hari"
      }
    }
  }
}
```

---

### GET `/api/v1/attendance/today` & `GET /api/simpeg/presensi/today`

Mengambil status presensi hari ini, authoritative server time (anti clock-tampering di Android/iOS), jadwal kerja/shift aktif, dan helper status flags untuk antarmuka tombol presensi mobile.

> **Izin parsial bebas absen aplikasi (`is_exempt_app_attendance = true`):** Bila pegawai memiliki izin jam kerja yang telah `disetujui` pada hari ini dengan flag `is_exempt_app_attendance = true` (contoh: *Presentasi Humas* pada role `humas_marketing`), endpoint `GET /api/simpeg/presensi/today` mengembalikan `is_app_attendance_required: false` beserta objek `attendance_exemption`:
> ```json
> {
>   "is_app_attendance_required": false,
>   "attendance_exemption": {
>     "izin_id": 12,
>     "kode": "IZIN_PRESENTASI_HUMAS",
>     "nama": "Presentasi Humas",
>     "jam_mulai": "08:30:00",
>     "jam_selesai": "13:00:00",
>     "alasan": "Presentasi Humas di SMA Negeri 2"
>   }
> }
> ```
> Jika pegawai tetap melakukan absen melalui aplikasi pada hari tersebut, keterlambatan/pulang cepat dimaafkan. Bila izin masih `menunggu` atau `ditolak`, `is_app_attendance_required` tetap `true` dan `attendance_exemption` bernilai `null`.

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "success": true,
  "data": {
    "server_time": "2026-09-17T12:00:00.000000+07:00",
    "server_timestamp": 1789621200,
    "server_date": "2026-09-17",
    "server_time_formatted": "12:00:00",
    "can_clock_in": true,
    "can_clock_out": false,
    "is_app_attendance_required": true,
    "attendance_exemption": null,
    "is_clocked_in": false,
    "is_clocked_out": false,
    "clock_in_time": null,
    "clock_out_time": null,
    "status": "belum_absen",
    "user": {
      "id": 2,
      "name": "Anisa Rahmawati, M.Kom.",
      "username": "dosen",
      "email": "dosen@kampus.ac.id",
      "avatar": "https://ui-avatars.com/api/?name=Anisa+Rahmawati..."
    },
    "employee": {
      "id": 1,
      "employee_code": "199008152015122001",
      "nip": "199008152015122001",
      "nama": "Anisa Rahmawati, M.Kom.",
      "avatar": "https://ui-avatars.com/api/?name=Anisa+Rahmawati...",
      "foto_url": "https://ui-avatars.com/api/?name=Anisa+Rahmawati...",
      "position": "dosen",
      "department": "Rektorat Universitas",
      "is_face_enrolled": true,
      "office": {
        "id": 1,
        "name": "Politeknik Indonusa Surakarta",
        "latitude": -7.5675,
        "longitude": 110.8036,
        "radius_meters": 150
      }
    },
    "schedule": {
      "start_time": "08:00:00",
      "end_time": "17:00:00",
      "late_tolerance_minutes": 15,
      "early_leave_tolerance_minutes": 15,
      "max_early_clock_in_minutes": 60,
      "max_late_clock_in_minutes": 240,
      "max_early_clock_out_minutes": null,
      "max_late_clock_out_minutes": 240,
      "earliest_clock_in": "07:00:00",
      "latest_clock_in": "12:00:00",
      "earliest_clock_out": "16:45:00",
      "latest_clock_out": "21:00:00",
      "is_day_off": false,
      "is_overnight": false,
      "duty_date": "2026-09-17"
    },
    "office": {
      "id": 1,
      "name": "Politeknik Indonusa Surakarta",
      "latitude": -7.5675,
      "longitude": 110.8036,
      "radius_meters": 150
    },
    "allowed_offices": [
      { "id": 1, "name": "Politeknik Indonusa Surakarta", "latitude": -7.5675, "longitude": 110.8036, "radius_meters": 150 },
      { "id": 2, "name": "Gedung Kuliah Kampus 2", "latitude": -7.6, "longitude": 110.85, "radius_meters": 150 }
    ],
    "attendance": null
  }
}
```

> `allowed_offices` = seluruh titik absen sah pegawai (utama + tambahan multi-lokasi); mobile dapat menampilkan semua pin geofence. Clock-in/out diterima bila masuk radius salah satu titik.

---

### POST `/api/v1/attendance/clock-in` & `POST /api/simpeg/presensi/clock-in`

Mencatat presensi masuk karyawan dengan validasi geofencing, GPS accuracy, anti-mock GPS, dan biometrik wajah. Mendukung auto-sync ke kolom legacy `jam_masuk` dan `lat_long`, serta penyimpanan foto presensi.

> **Auto-Cutoff Presensi Masuk & Pengalihan Presensi Pulang:**
> - Jika scan dilakukan setelah batas akhir toleransi masuk (`max_late_clock_in_minutes`, misal pukul 12:00 pada shift jam 08:00) atau setelah jam pulang shift, request secara otomatis dialihkan dan dicatat sebagai **Presensi Pulang (Clock Out)** tanpa mencatat jam masuk (`clock_in = null`), dengan catatan *"Presensi pulang tercatat tanpa presensi masuk sebelumnya"*.
> - Jika verifikasi biometrik wajah berhasil namun ada kriteria lain yang gagal (misal di luar radius kantor atau di luar jam presensi), response API mengembalikan pesan transparan: `"Verifikasi wajah berhasil (Kemiripan: X%), namun presensi ditolak: [alasan rincian]"`.

**Request Body:**
```json
{
  "latitude": -7.5675,
  "longitude": 110.8036,
  "accuracy": 10.0,
  "face_score": 0.88,
  "face_image": "data:image/jpeg;base64,...",
  "is_mock_location": false,
  "device_id": "flutter-android-device-uuid",
  "notes": "Hadir tepat waktu"
}
```

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "success": true,
  "message": "Presensi masuk berhasil (Tepat Waktu).",
  "data": {
    "id": 109,
    "pegawai_id": 1,
    "tanggal": "2026-09-17",
    "jam_masuk": "08:00:00",
    "clock_in": "2026-09-17T08:00:00.000000Z",
    "lat_long": "-7.5675,110.8036",
    "status": "hadir",
    "late_minutes": 0,
    "clock_in_latitude": -7.5675,
    "clock_in_longitude": 110.8036,
    "clock_in_distance_meters": 0,
    "clock_in_face_score": 0.88,
    "foto_url": "http://localhost:8000/storage/simpeg/presensi/2026/09/uuid.jpg"
  }
}
```

---

### POST `/api/v1/attendance/clock-out` & `POST /api/simpeg/presensi/clock-out`

Mencatat presensi pulang karyawan. Nilai `face_score` dan `is_mock_location` bersifat opsional (default terisi aman). Memeriksa pembukaan jam pulang (`earliest_clock_out`) dan batas maksimal scan pulang (`latest_clock_out` via `max_late_clock_out_minutes`).

**Request Body:**
```json
{
  "latitude": -7.5675,
  "longitude": 110.8036,
  "accuracy": 12.0,
  "face_image": "data:image/jpeg;base64,...",
  "notes": "Pulang kerja"
}
```

> **Shift lintas hari (misal satpam 22:00-06:00):** clock-out pagi (misal Selasa 06:05) otomatis menutup record tanggal dinas kemarin (Senin), bukan mencari record hari ini. Endpoint `today`/`todayStatus` di jam 00:xx-06:xx menampilkan record dinas kemarin yang masih terbuka (`can_clock_out: true`) dengan `schedule.is_overnight: true` dan `schedule.duty_date` = tanggal dinas. Clock-in 00:xx (misal 00:30) tercatat sebagai `terlambat` pada tanggal dinas kemarin. Cut-off menunda Alfa sampai jam pulang shift terlewati.

> **Idempoten clock-out ganda:** bila klien mengirim 2x `POST clock-out` (misal auto-detect + tombol manual beradu), request kedua yang pesannya mengandung *"sudah melakukan presensi pulang"* tetapi `clock_out` SUDAH tercatat dikembalikan sebagai **200 sukses** dengan pesan `Presensi pulang sudah tercatat sebelumnya.` (bukan 422) — sehingga klien hanya menampilkan 1 dialog sukses. Klien mengenali kasus duplikat via HTTP 200 + pesan khusus tersebut. Kegagalan validasi lain dikembalikan sebagai **422** dengan envelope murni `{status: "error", message, errors}`.

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Presensi pulang berhasil dicatat.",
  "data": { "id": 109, "tanggal": "2026-10-10", "clock_out": "2026-10-10T09:30:00.000000Z" }
}
```

**Response Duplikat Idempoten (200 OK):**
```json
{
  "status": "success",
  "message": "Presensi pulang sudah tercatat sebelumnya.",
  "data": { "id": 109, "tanggal": "2026-10-10", "clock_out": "2026-10-10T09:30:00.000000Z" }
}
```

**Response Gagal Validasi (422 Unprocessable Entity):**
```json
{
  "status": "error",
  "message": "Presensi pulang ditolak: ...",
  "errors": { "attendance": ["Presensi pulang ditolak: ..."] }
}
```

---

### POST `/api/v1/attendance/keterangan`

Pengajuan mandiri izin, sakit, atau dinas luar oleh pegawai langsung dari aplikasi mobile. Mendukung upload berkas/foto lampiran bukti (surat dokter / surat penugasan dinas) hingga 5MB (PDF/JPG/PNG).

**Request Body (Multipart Form-Data / JSON):**
```
tanggal: "2026-09-28"
status_kehadiran: "sakit"  (atau key "status")
catatan: "Demam tinggi, istirahat dokter"  (atau key "notes")
file: [File Binary: surat_dokter.pdf / .jpg / .png]  (atau key "lampiran" / "foto" / "bukti")
```

---

### GET `/api/v1/attendance/history`

Mengambil riwayat presensi individu dengan paginasi server-side dan filter.

**Query Parameters:**
- `per_page`: int (default: 30, max: 100)
- `page`: int
- `month`: int (1-12, wajib bersama `year`)
- `year`: int (e.g. 2026)
- `start_date`: YYYY-MM-DD (wajib bersama `end_date`)
- `end_date`: YYYY-MM-DD
- `status`: hadir | terlambat | izin | sakit | dinas | alfa

> Jika `month`+`year` dikosongkan → data terakhir. Envelope standar: `data` berisi
> array items, paginasi di `meta` (lihat panduan APK untuk cara parsing toleran).

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Riwayat presensi berhasil diambil",
  "data": [
    {
      "id": 123,
      "tanggal": "2026-10-10",
      "clock_in": "2026-10-10T00:02:11.000000Z",
      "clock_out": "2026-10-10T09:30:05.000000Z",
      "status": "hadir",
      "late_minutes": 0,
      "rejection_reason": null,
      "clock_in_face_score": 0.91,
      "clock_out_face_score": 0.88,
      "office_location": { "id": 1, "name": "Kampus Utama" }
    }
  ],
  "meta": { "current_page": 1, "per_page": 30, "total": 31, "last_page": 2 }
}
```

### GET `/api/v1/attendance/recap` & `GET /api/simpeg/presensi/recap`

Rekap sebulan untuk tabel `tanggal | scan masuk | terlambat | scan pulang | keterangan`.

**Query Parameters (mobile):**
- `start_date`: YYYY-MM-DD (diprioritaskan bila diisi bersama `end_date`)
- `end_date`: YYYY-MM-DD
- fallback `month` + `year` bila rentang tidak diisi

**Query Parameters (web SIMPEG):** sama, ditambah `pegawai_id` untuk rekap pegawai tertentu.

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Rekap presensi berhasil diambil",
  "data": {
    "employee": { "id": 5, "employee_code": "1990...", "name": "...", "department": "...", "position": "dosen", "shift_name": "Shift Reguler 5 Hari" },
    "filter": { "start_date": "2026-10-01", "end_date": "2026-10-31" },
    "summary": { "total_days": 31, "total_hadir": 20, "total_terlambat": 2, "total_alpa": 1, "total_libur": 8 },
    "rows": [
      {
        "date": "2026-10-10",
        "tanggal": "10 Okt 2026",
        "day_name": "Jumat",
        "scan_masuk": "07:02:11",
        "terlambat": "-",
        "scan_pulang": "16:30:05",
        "keterangan": "-",
        "status_badge": "hadir"
      }
    ]
  }
}
```

> `status_badge`: `hadir | terlambat | alpa | libur_nasional | libur_reguler | izin | sakit | dinas | cuti | ditolak | menunggu_approval | belum_absen`. Kolom `terlambat` memakai format `jam.menit` (mis. `0.16`) atau `-`.

**Response Error (422 Unprocessable Entity)** — rentang tanggal terbalik:
```json
{
  "status": "error",
  "message": "Tanggal akhir tidak boleh lebih awal dari tanggal awal.",
  "errors": { "end_date": ["Tanggal akhir tidak boleh lebih awal dari tanggal awal."] }
}
```

---

### GET `/api/v1/face/health`
Mengecek konektivitas dan kesiapan microservice Python yang berjalan di port 8001.

**Response (200 OK):**
```json
{
  "status": "success",
  "connected": true,
  "target_url": "http://127.0.0.1:8001",
  "python_service": {
    "status": "healthy",
    "service": "Absen Face Recognition Microservice",
    "version": "1.0.7",
    "engine": "ArcFace",
    "deepface_available": true,
    "default_threshold": 0.68
  }
}
```

---

### 4. Presensi Web SIMPEG (`/api/simpeg/presensi/...`)

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/simpeg/presensi` | Daftar presensi (Realtime biometrik atau `type=bundle`) dengan filter & dynamic sorting (`sort_by`, `sort_order`) | ✅ Bearer |
| POST | `/api/simpeg/presensi/bundle/sync` | Sinkronisasi otomatis log realtime ke Rekap Bundle siklus 26 s/d 25 | ✅ Bearer |
| POST | `/api/simpeg/presensi/{id}/approve` | Persetujuan manual HR (clock-in hari libur / upaya ditolak) | ✅ Bearer |
| PATCH | `/api/simpeg/presensi/log/{id}` | Edit / reset sebagian log (reset masuk saja / pulang saja) | ✅ Bearer |
| POST | `/api/simpeg/presensi/keterangan` | Tetapkan keterangan ketidakhadiran (izin/sakit/dinas/alfa) untuk pegawai terjadwal masuk tanpa log | ✅ Bearer |
| GET | `/api/simpeg/presensi/recap` | Rekap bulanan per pegawai (silang cuti disetujui) | ✅ Bearer |

> Clock-in valid langsung tercatat `hadir`/`terlambat` tanpa verifikasi. Verifikasi manual hanya untuk clock-in di hari libur jadwal shift (`menunggu_approval`) dan upaya yang ditolak validasi (`ditolak`).

### POST `/api/simpeg/presensi/bundle/sync`

Endpoint untuk menyinkronkan seluruh log presensi realtime (`simpeg_presensi_pegawai`) ke dalam Rekap Bundle periode yang sesuai dengan siklus kampus (tanggal 26 bulan sebelumnya s/d tanggal 25 bulan berjalan).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Seluruh log presensi realtime berhasil disinkronkan ke Rekap Bundle sesuai siklus periode 26 s/d 25.",
  "data": {
    "total_bundles": 1,
    "bundles": [
      {
        "id": 1,
        "nama_periode": "Presensi Februari 2026",
        "bulan_tahun": "2026-02",
        "tanggal_awal": "2026-01-26",
        "tanggal_akhir": "2026-02-25",
        "total_record": 24,
        "total_pegawai": 4,
        "is_completed": true,
        "affected_rows": 24
      }
    ]
  }
}
```

### Response Error (403 Forbidden)

```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk menyinkronkan bundle presensi."
}
```

### Response Error (401 Unauthorized)

```json
{
  "message": "Unauthenticated."
}
```



### GET `/api/simpeg/presensi`

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `type` | string | ❌ | — | `bundle` untuk melihat daftar periode presensi, atau kosongkan untuk realtime biometrik logs |
| `search` | string | ❌ | — | Pencarian nama, NIP, NIDN, NUPTK |
| `status` | string | ❌ | — | Filter status kehadiran (`hadir`, `terlambat`, `izin`, `sakit`, `dinas`, `alfa`) |
| `status_kepegawaian` | string | ❌ | — | Filter kategori peserta/kepegawaian (`magang`, `pegawai`, atau nilai status kepegawaian spesifik) |
| `tanggal` | date | ❌ | — | Filter tanggal presensi format YYYY-MM-DD |
| `start_date` | date | ❌ | — | Tanggal awal rentang presensi |
| `end_date` | date | ❌ | — | Tanggal akhir rentang presensi |
| `month` | integer | ❌ | — | Bulan (1-12) |
| `year` | integer | ❌ | — | Tahun (contoh: 2026) |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan (`created_at`, `tanggal`, `clock_in`, `clock_out`, `status_kehadiran`, `id`) |
| `sort_order` | string | ❌ | `desc` | Arah pengurutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah baris data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman pagination |

**Hak Akses RBAC:**
- Pengguna dengan permission `simpeg.presensi.manage` / `simpeg.presensi.read` atau role `admin_simpeg` / `admin` dapat melihat presensi seluruh pegawai.
- Karyawan biasa tanpa permission di atas secara otomatis difilter hanya melihat log presensi milik dirinya sendiri (`pegawai_id`).

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Data presensi biometrik berhasil diambil",
    "data": [
        {
            "id": 101,
            "employee_id": 10,
            "tanggal": "2026-09-19",
            "clock_in": "07:45:00",
            "clock_out": "16:05:00",
            "status_kehadiran": "hadir",
            "employee": {
                "id": 10,
                "nama_lengkap": "Dr. Siti Aminah, M.Kom",
                "nip": "198501012010122001"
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
        "status": "",
        "tanggal": "",
        "start_date": "",
        "end_date": "",
        "month": "",
        "year": "",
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
    "message": "Unauthenticated."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki hak akses melihat data presensi."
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


### POST `/api/simpeg/presensi/keterangan`

Idempotent per pasangan (`pegawai_id`, `tanggal`). Data hasil scan (`clock_in`/`clock_out`) **tidak dapat** ditimpa lewat endpoint ini (`422`).

**Request Body:**
```json
{
  "pegawai_id": "integer, required, exists:simpeg_pegawai,id",
  "tanggal": "string, required, format YYYY-MM-DD",
  "status_kehadiran": "enum: izin|sakit|dinas|alfa, required",
  "catatan": "string, nullable, max 1000"
}
```

**Response Sukses (201 Created):**
```json
{
  "status": "success",
  "message": "Keterangan ketidakhadiran (izin) berhasil disimpan.",
  "data": { "id": 55, "pegawai_id": 3, "tanggal": "2026-09-11", "status_kehadiran": "izin" }
}
```

**422 Unprocessable Entity** (sudah ada hasil scan):
```json
{
  "status": "error",
  "message": "Tanggal tersebut sudah memiliki data hasil scan presensi dan tidak dapat ditimpa dengan keterangan manual."
}
```

### GET `/api/simpeg/presensi/recap` — prioritas keterangan per tanggal

**Query Parameters:** `pegawai_id` (default: pegawai login), `start_date` + `end_date` (diprioritaskan), fallback `month` + `year`.

**Bentuk respons:** `{employee, filter, summary, rows}` — lihat contoh pada bagian `GET /api/v1/attendance/recap` di atas (kunci lama `period` dipertahankan sebagai alias).

1. Ada log presensi → pakai status log (`hadir`, `terlambat`, `ditolak`, `menunggu_approval`, atau `izin`/`sakit`/`dinas`/`alfa` dari input HR).
2. Tanpa log + tanggal merah → `libur_nasional`.
3. Tanpa log + hari libur shift → `libur_reguler`.
4. Tanpa log + ada cuti berstatus `approved` menutupi tanggal → badge `cuti`/`sakit`, keterangan mis. `Cuti Tahunan (disetujui)`.
5. Tanpa log + hari kerja yang sudah lewat → `alpa` (`Tidak Hadir (Alpa)`).

**Ringkasannya (`summary`):** `total_hadir`, `total_terlambat`, `total_alpa`, `total_libur`, ditambah `total_izin`, `total_sakit`, `total_dinas`, `total_cuti`.

---

### DELETE `/api/simpeg/presensi/log/{id}`

Menghapus 1 baris log presensi individual (`Attendance`) berdasarkan ID log.

**Hak Akses RBAC:**
- Memerlukan salah satu dari: `simpeg.presensi.delete`, `simpeg.presensi.manage`, atau role `admin` / `super_admin`.
- Menghapus record secara permanen dari tabel `simpeg_presensi_pegawai` dan mencatat jejak audit ke tabel `audit_logs` (`module: 'SIMPEG'`, `action: 'delete'`).

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Log presensi berhasil dihapus."
}
```

---

### PATCH `/api/simpeg/presensi/log/{id}`

Edit / reset sebagian log presensi realtime (misal salah tekan scan pulang: reset `clock_out` saja tanpa menghapus `clock_in`).

**Hak Akses RBAC:** `simpeg.presensi.manage` / `admin` / `admin_simpeg`.

**Request Body (input jam dalam WIB, disimpan sesuai `APP_TIMEZONE`):**
```json
{
  "tanggal": "2026-10-10",
  "jam_masuk": "07:41",
  "jam_keluar": "16:05",
  "reset_clock_in": false,
  "reset_clock_out": true,
  "status": "hadir",
  "catatan": "Koreksi HR: reset pulang tidak sengaja"
}
```

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

| Field | Type | Deskripsi |
|---|---|---|
| `tanggal` | date YYYY-MM-DD | Ubah tanggal dinas |
| `jam_masuk` | string HH:MM / HH:MM:SS | Koreksi jam masuk (WIB) |
| `jam_keluar` | string HH:MM / HH:MM:SS | Koreksi jam pulang (WIB) |
| `reset_clock_in` | boolean | `true` = kosongkan scan masuk saja. Bila tidak ada scan tersisa & tanpa status eksplisit, baris log otomatis dihapus agar status kembali kosong |
| `reset_clock_out` | boolean | `true` = kosongkan scan pulang saja. Bila tidak ada scan tersisa & tanpa status eksplisit, baris log otomatis dihapus agar status kembali kosong |
| `status` / `status_kehadiran` | enum | `hadir,terlambat,tidak_absen_masuk,menunggu_approval,ditolak,izin,sakit,dinas,alfa` |
| `catatan` / `notes` | string | Catatan koreksi |

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Log presensi berhasil diperbarui.",
  "data": { "id": 101, "tanggal": "2026-10-10", "clock_in": "2026-10-10T00:41:00.000000Z" }
}
```

**Response Sukses Reset Hingga Kosong (200 OK, baris terhapus):**
```json
{
  "status": "success",
  "message": "Scan presensi berhasil direset. Status kehadiran kembali kosong.",
  "data": null
}
```

**Response Error:**

**403 Forbidden** (tanpa permission `simpeg.presensi.manage`)
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengedit log presensi."
}
```

**404 Not Found** (ID log tidak ditemukan)
```json
{
  "status": "error",
  "message": "Data presensi tidak ditemukan."
}
```

**422 Unprocessable Entity** (format jam salah / validasi gagal)
```json
{
  "status": "error",
  "message": "Format jam_masuk tidak valid. Gunakan HH:MM atau HH:MM:SS (WIB).",
  "errors": {
    "jam_masuk": ["Format jam HH:MM / HH:MM:SS."]
  }
}
```

> `config/app.php` membaca `APP_TIMEZONE` (default `Asia/Jakarta`). Kolom datetime (`clock_in`/`clock_out`) tetap diserialisasi sebagai ISO-8601 UTC (`...Z`) di JSON untuk dikonversi ke `Asia/Jakarta` di frontend, sedangkan `jam_masuk`/`jam_keluar` menyimpan wall-time WIB (`HH:MM:SS`).

---

### Logika Presensi Shift & Multi-Lokasi Otomatis

1. **Scan Setelah Shift Selesai (Clock-out Tanpa Clock-in):**
   - Jika pegawai pada jadwal shift (misal 08:00 - 16:00) belum sempat melakukan clock-in dan baru melakukan scan pada atau setelah jam shift berakhir (misal jam 17:00), sistem otomatis mencatat aktivitas tersebut sebagai **Presensi Pulang (Clock-out)**.
   - Kolom `clock_in` dan `jam_masuk` dibiarkan `null`, `clock_out` dan `jam_keluar` terisi dengan waktu scan aktual, serta `notes` diberi keterangan *"Presensi pulang tercatat tanpa presensi masuk sebelumnya"*.
   - Jika pegawai menggunakan endpoint `/api/v1/attendance/clock-in` saat shift sudah berakhir, request otomatis didelegasikan ke `processClockOut` tanpa error.

2. **Multi-Lokasi Kampus Otomatis:**
   - Pegawai tidak diwajibkan dikaitkan ke satu kantor tertentu secara kaku.
   - `getAllowedOfficeLocations()` mengembalikan seluruh lokasi kantor/kampus aktif (`OfficeLocation::where('is_active', true)`).
   - Validasi koordinat GPS mencocokkan ke lokasi kampus terdekat yang berada dalam radius geofence.

3. **Pencegahan Salah Scan Pulang Sesaat Setelah Masuk (Cooldown & Jendela Jam Pulang):**
   - **Terkunci di Mobile UI (`can_clock_out: false`)**: Setelah pegawai berhasil melakukan presensi masuk (misal jam 08:00), tombol presensi pulang di aplikasi mobile **tidak aktif** (`can_clock_out = false`) hingga jam kerja memasuki jendela jam pulang shift (misal pukul 15:45 pada shift 08:00 - 16:00).
   - **Pencegahan Duplikasi Masuk**: Jika pegawai mencoba scan masuk lagi di jam 08:01 untuk "memastikan", sistem menolak dengan status 422 (*"Karyawan sudah melakukan presensi masuk yang sah hari ini"*), sehingga data jam masuk awal (08:00:00) tetap aman dan tidak tertimpa.
   - **Validasi Server Cooldown**: Jika ada request presensi pulang sesaat setelah presensi masuk (kurang dari jeda minimal 15 menit), sistem menolak dengan validasi (*"Presensi pulang tidak dapat dilakukan sesaat setelah presensi masuk (jeda minimal 15 menit)"*).

---

### GET `/api/simpeg/presensi/{id}?bundle=1&view=matrix`

Mengambil data rekap matriks presensi bulanan (siklus tanggal 26 s/d 25) per pegawai dengan indikator 2 kotak per hari (scan masuk dan scan pulang) lengkap dengan perhitungan persentase kehadiran.

**Hak Akses RBAC:** `simpeg.presensi.read` / `simpeg.presensi.manage` / `admin` / `admin_simpeg`

**Request Headers:**
| Header | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `Authorization` | string | Ya | `Bearer <token>` |
| `Accept` | string | Ya | `application/json` |

**Query Parameters:**
| Parameter | Tipe | Default | Keterangan |
|---|---|---|---|
| `bundle` | integer/boolean | `1` | Mengambil data dalam bentuk bundle periode |
| `view` | string | `matrix` | Format tampilan matriks kehadiran per hari (`matrix`) |
| `search` | string | - | Filter pencarian nama pegawai atau NIP |
| `exclude_dosen_luar` | boolean/integer | `0` | Isi `1`/`true` saat cetak bundle agar pegawai berstatus kepegawaian `dosen_luar` dikecualikan |
| `page` | integer | `1` | Nomor halaman pagination |
| `per_page` | integer | `15` | Jumlah pegawai per halaman (alias: `limit`, maks 100) |
| `sort_by` | string | `nama_lengkap` | Kolom pengurutan data (`nama_lengkap`, `nip`) |
| `sort_dir` | string | `asc` | Arah pengurutan (`asc`, `desc`) |

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Data matriks presensi berhasil diambil",
  "data": {
    "periode": {
      "id": 2,
      "nama_periode": "Presensi Oktober 2026",
      "tanggal_awal": "2026-09-26",
      "tanggal_akhir": "2026-10-25",
      "bulan_tahun": "2026-10",
      "total_record": 10,
      "total_pegawai": 205
    },
    "days": [
      {
        "index": 1,
        "date": "2026-09-26",
        "day": 26,
        "month": 9,
        "day_name": "Sab",
        "is_sunday": false,
        "is_holiday": false,
        "holiday_name": null
      }
    ],
    "matrix": [
      {
        "pegawai_id": 1,
        "nip": "19920815175838",
        "nama_lengkap": "Dr. Superadmin, M.Kom",
        "status_kepegawaian": "tetap_yayasan",
        "matrix": {
          "2026-09-26": {
            "id": null,
            "date": "2026-09-26",
            "is_holiday": false,
            "scheduled_start": "08:00:00",
            "scheduled_end": "14:00:00",
            "status_kehadiran": "alfa",
            "in_status": "absent",
            "in_time": null,
            "in_minutes_late": 0,
            "in_excused_by_izin": false,
            "in_izin_label": null,
            "out_status": "absent",
            "out_time": null,
            "out_minutes_early": 0,
            "out_excused_by_izin": false,
            "out_izin_label": null,
            "catatan": null
          }
        },
        "summary": {
          "total_hadir": 20,
          "total_terlambat": 2,
          "total_pulang_cepat": 0,
          "total_izin": 1,
          "total_alfa": 0,
          "total_hari_kerja": 21,
          "persentase": 95.2
        }
      }
    ]
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 14,
    "per_page": 15,
    "to": 15,
    "total": 205
  }
}
```

**Response Error:**

*401 Unauthorized:*
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

*403 Forbidden:*
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses (permission) untuk melihat Presensi."
}
```

*403 Forbidden (Akun Dosen Luar / Peserta Magang pada mode bundle):*
```json
{
  "status": "error",
  "message": "Data rekap bundle presensi hanya tersedia untuk pegawai tetap/kontrak kampus."
}
```

*404 Not Found:*
```json
{
  "status": "error",
  "message": "Data presensi periode tidak ditemukan."
}
```

---

### POST `/api/simpeg/presensi/koreksi`
Koreksi status/log presensi pada matriks bundle oleh Admin dengan audit trail data asal (merekam status, jam masuk/pulang awal, serta alasan koreksi admin ke catatan/audit logs, serta menyinkronkan `status`, `status_kehadiran`, `clock_in`, `jam_masuk`, `clock_out`, `jam_keluar`, `notes`, `catatan`, `late_minutes`, dan `early_leave_minutes` agar konsisten dengan Log Realtime).

**Headers:**
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

**Request Body:**
```json
{
  "presensi_periode_id": 1,
  "pegawai_id": 3,
  "tanggal": "2026-01-27",
  "status_kehadiran": "hadir",
  "jam_masuk": "08:00:00",
  "jam_keluar": "16:00:00",
  "alasan_koreksi": "Pegawai hadir dinas luar, lupa scan fingerprint di pos utama"
}
```

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Presensi tanggal 2026-01-27 berhasil dikoreksi dengan audit data asal.",
  "data": {
    "presensi": {
      "id": 142,
      "presensi_periode_id": 1,
      "pegawai_id": 3,
      "tanggal": "2026-01-27",
      "jam_masuk": "08:00:00",
      "jam_keluar": "16:00:00",
      "status_kehadiran": "hadir",
      "is_approved_by_admin": true,
      "approved_by": 1,
      "approved_at": "2026-10-11 10:45:00",
      "source": "koreksi_admin",
      "catatan": "[Koreksi Admin] Oleh: Admin (11/10/2026 10:45) | Data Awal: Tidak Absen (Alpa / Belum Tercatat) | Alasan: Pegawai hadir dinas luar, lupa scan fingerprint di pos utama",
      "updated_at": "2026-10-11T03:45:00.000000Z",
      "created_at": "2026-10-11T03:45:00.000000Z"
    },
    "data_awal_keterangan": "Data Awal: Tidak Absen (Alpa / Belum Tercatat)",
    "audit_catatan": "[Koreksi Admin] Oleh: Admin (11/10/2026 10:45) | Data Awal: Tidak Absen (Alpa / Belum Tercatat) | Alasan: Pegawai hadir dinas luar, lupa scan fingerprint di pos utama"
  }
}
```

**Response Error (400 Bad Request):**
```json
{
  "status": "error",
  "message": "Permintaan koreksi presensi tidak dapat diproses."
}
```

**Response Error (401 Unauthorized):**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

**Response Error (403 Forbidden):**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki izin untuk melakukan koreksi presensi."
}
```

**Response Error (404 Not Found):**
```json
{
  "status": "error",
  "message": "Periode presensi atau data pegawai tidak ditemukan."
}
```

**Response Error (422 Unprocessable Entity):**
```json
{
  "status": "error",
  "message": "Data yang diberikan tidak valid.",
  "errors": {
    "alasan_koreksi": [
      "Alasan koreksi presensi wajib diisi oleh admin sebagai catatan audit."
    ]
  }
}
```

**Response Error (422 Unprocessable Entity — Peserta Magang / Dosen Luar):**
```json
{
  "status": "error",
  "message": "Peserta Magang tidak masuk ke rekap bundle presensi pegawai."
}
```

---

### GET `/api/simpeg/presensi?type=bundle`

> Mengambil daftar rekapan bundle periode presensi (siklus cut-off 26 s/d 25) dilengkapi status penguncian, total pegawai terdaftar, dan status pembayaran ke SIKEU (`belum_diproses`, `draft`, `submitted_to_sikeu`, `paid`).

**Headers:**
- `Authorization: Bearer {token}`
- `Accept: application/json`

**Query Parameters:**

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `type` | string | ✅ | `bundle` | Tipe data yang diminta (`bundle`) |
| `search` | string | ❌ | — | Pencarian nama periode atau catatan |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan (`created_at`, `id`, `nama_periode`, `tanggal_awal`, `tanggal_akhir`, `total_record`) |
| `sort_dir` | string | ❌ | `desc` | Arah urutan (`asc` / `desc`) |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `limit` | integer | ❌ | `15` | Alias opsional untuk `per_page` |
| `page` | integer | ❌ | `1` | Nomor halaman data |

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "data": [
    {
      "id": 1,
      "nama_periode": "Bundle Presensi Siklus September - Oktober 2026",
      "bulan_tahun": "2026-10",
      "tanggal_awal": "2026-09-26",
      "tanggal_akhir": "2026-10-25",
      "total_record": 150,
      "is_locked": true,
      "status_pembayaran": "draft",
      "total_pegawai": 25,
      "created_at": "2026-10-10T08:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "to": 1,
    "total": 1
  }
}
```

**Response Error:**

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
  "message": "Anda tidak memiliki hak akses (permission) untuk melihat Presensi."
}
```

---

### POST `/api/simpeg/presensi/{id}/process-payroll`

> Memproses rekapitulasi kehadiran dari bundle periode presensi, menggantikan data draft payroll lama di tabel `simpeg_gaji_pegawai` dan `simpeg_gaji_detail`, mengunci bundle secara permanen (*is_locked = true*), menandai `status_pembayaran = 'draft'`, serta menghitung nominal kehadiran (`validAttendanceDays * tarifHarian`). Kehadiran valid hanya dihitung jika scan masuk & pulang lengkap atau dinas luar yang telah disetujui.

**Headers:**
- `Authorization: Bearer {token}`
- `Accept: application/json`

**URL Parameters:**
- `id` (integer, required): ID bundle presensi (`simpeg_presensi_periode`).

**Response Sukses (200 OK):**
```json
{
  "status": "success",
  "message": "Payroll untuk bundle 'Bundle Presensi Siklus September - Oktober 2026' berhasil diproses dan dikunci. Data kehadiran 25 pegawai berhasil masuk ke halaman Payroll & Slip Gaji.",
  "data": {
    "bundle_id": 1,
    "nama_periode": "Bundle Presensi Siklus September - Oktober 2026",
    "total_pegawai": 25,
    "periode_bulan_tahun": "2026-10",
    "is_locked": true,
    "status_pembayaran": "draft",
    "status_payroll": "Diproses ke Payroll"
  }
}
```

**Response Error (422 Unprocessable Entity - Bundle Sudah Dibayarkan/Paid):**
```json
{
  "status": "error",
  "message": "Bundle presensi 'Bundle Presensi Siklus September - Oktober 2026' sudah berstatus dibayarkan (Paid) dan tidak dapat diproses ulang ke Payroll."
}
```

**Response Error (400 Bad Request - Bundle Sudah Terkunci):**
```json
{
  "status": "error",
  "message": "Bundle presensi 'Bundle Presensi Siklus September - Oktober 2026' sudah pernah diproses ke Payroll dan berstatus terkunci."
}
```

**Response Error (401 Unauthorized):**
```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

**Response Error (403 Forbidden):**
```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk memproses Payroll."
}
```

**Response Error (404 Not Found):**
```json
{
  "status": "error",
  "message": "Bundle presensi tidak ditemukan."
}
```

---

### Kebijakan Pengecualian Pegawai `dosen_luar` (Dosen Luar)

Pegawai dengan `status_kepegawaian = 'dosen_luar'` tidak mengikuti presensi pegawai maupun rekap bundle:
- **Akses Portal Presensi Pegawai (`GET /api/simpeg/presensi`, `GET /api/simpeg/presensi/{id}`)**: User non-manager berstatus `dosen_luar` ditolak dengan HTTP `403 Forbidden`:
  ```json
  {
    "status": "error",
    "message": "Menu dan data presensi pegawai tidak tersedia untuk Dosen Luar."
  }
  ```
- **Input / Koreksi / Keterangan (`clock-in`, `clock-out`, `store`, `updateLog`, `koreksiBundle`, `setKeterangan`)**: Ditolak dengan HTTP `422 Unprocessable Entity`:
  ```json
  {
    "status": "error",
    "message": "Pegawai dengan status kepegawaian Dosen Luar tidak mengikuti presensi pegawai."
  }
  ```
- **Fingerprint Sync, Cut-off Harian, Upload Rekap & Bundle Matrix (`type=bundle`, `view=matrix`, `autoSyncBundlesFromRealtime`)**: Catatan milik `dosen_luar` dilewati saat sinkronisasi/import/cut-off dan selalu dikecualikan dari bundle matriks maupun flat list tanpa memerlukan parameter tambahan.
- **Process Payroll (`POST /api/simpeg/presensi/{id}/process-payroll`)**: `dosen_luar` diperlakukan bebas absensi (`jumlah_hari_hadir_tepat_waktu = 0` dan komponen kehadiran `0`), sementara honorarium mengajar SKS tetap dihitung.

---

### Perilaku Matriks, Cut-off & Rekap untuk Izin Parsial Bebas Absen Aplikasi

- **Sinkronisasi Otomatis**: Saat izin jam kerja dengan `simpeg_master_jenis_izin_jam_kerja.is_exempt_app_attendance = true` (misalnya `Presentasi Humas`) disetujui, listener `SinkronisasiPresensiIzinJamKerja` mencatat atau memperbarui baris `simpeg_presensi_pegawai` secara idempoten menjadi `status_kehadiran = "dinas"`, `status = "approved"`, `source = "izin_jam_kerja"`, `is_approved_by_admin = true`, `late_minutes = 0`, `early_leave_minutes = 0` (dengan pencatatan `AuditLogService`).
- **Matriks Bundle (`GET /api/simpeg/presensi/{id}?bundle=1&view=matrix`)**: Hari dengan izin bebas absen aplikasi yang sudah disetujui ditampilkan sebagai `in_status: "permission"`, `out_status: "permission"`, `status_kehadiran: "dinas"` (kuning), tidak dihitung sebagai `alfa`, dan masuk perhitungan `total_hadir` — termasuk bila catatan sempat bertatus `alfa` sebelum izin disetujui atau belum ada baris presensi.
- **Cut-off Harian (`AttendanceCutoffService`)**: Melewati pegawai yang memiliki izin bebas absen aplikasi berstatus `disetujui` pada tanggal terkait serta memastikan status `approved` yang sah tidak ditimpa menjadi `alfa`.
- **Rekap (`AttendanceRecapService`)**: Baris `status = "approved"` tanpa scan ditampilkan sebagai badge `dinas`/`izin`/`sakit` (sesuai `status_kehadiran`), bukan `alpa` maupun `hadir` kosong.




