# FeederSyncController

> **Modul**: SIAKAD  
> **Base URL**: `/api/v1/siakad/feeder-sync`  
> **Autentikasi**: Bearer Token (Sanctum/Passport)  
> **Dibuat**: 2026-08-25  
> **Diperbarui**: 2026-09-14

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/feeder-sync/config` | Mengambil konfigurasi koneksi Neo Feeder (URL & Username, password masked) | ✅ Admin |
| POST | `/api/v1/siakad/feeder-sync/config` | Menyimpan konfigurasi URL, username, dan password Neo Feeder | ✅ Admin |
| GET | `/api/v1/siakad/feeder-sync/token` | Uji koneksi ke Neo Feeder (token tidak dikirim) | ✅ Admin |
| POST | `/api/v1/siakad/feeder-sync/trigger` | Menjalankan proses sinkronisasi/tarik data per entitas | ✅ Admin |
| GET | `/api/v1/siakad/feeder-sync/dosen/perlu-sync` | Daftar dosen berubah sejak sync terakhir | izin `siakad.feeder.manage` |
| POST | `/api/v1/siakad/feeder-sync/dosen/sync` | Cocokkan dengan Feeder (maks 50) | izin `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/penugasan/perlu-sync` | Penugasan dosen baru/berubah di Feeder | izin `siakad.feeder.manage` |
| POST | `/api/v1/siakad/feeder-sync/penugasan/sync` | Antrekan sync penugasan terpilih (maks 50) | izin `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/progress/{progressId}` | Progres sync | izin `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/{dosen\|penugasan}/prerequisites` | Prasyarat sync | izin `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/logs` | Riwayat log eksekusi sinkronisasi (paginated) | ✅ Admin |
| GET | `/api/v1/siakad/feeder-sync/mappings` | Pemetaan ID Lokal dengan ID Feeder PDDikti | ✅ Admin |

---

## GET /api/v1/siakad/feeder-sync/config

> Mengambil konfigurasi koneksi Neo Feeder saat ini.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "data": {
        "url": "http://10.211.55.3:8082/ws/live2.php",
        "username": "admin",
        "password": "******"
    }
}
```

---

## POST /api/v1/siakad/feeder-sync/config

> Menyimpan konfigurasi koneksi Neo Feeder.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body
```json
{
    "url": "http://10.211.55.3:8082/ws/live2.php",
    "username": "admin",
    "password": "secretpassword"
}
```

---

## GET /api/v1/siakad/feeder-sync/token

> Uji koneksi dan autentikasi ke Web Service Neo Feeder PDDikti secara STRICT. Token Feeder tidak dikirim ke klien.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Berhasil terhubung ke Web Service Neo Feeder",
    "data": {
        "connected": true
    }
}
```

### Response Gagal / Offline (503 Service Unavailable)
```json
{
    "status": "error",
    "message": "Gagal terhubung ke Web Service Neo Feeder: Connection refused"
}
```

---

## POST /api/v1/siakad/feeder-sync/trigger

> Memulai proses sinkronisasi atau penarikan data antara SIAKAD lokal dan Neo Feeder PDDikti.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body
```json
{
    "entity_type": "pull_dosen"
}
```

**Pilihan `entity_type` yang didukung:**
- `pull_dosen`: Menarik (PULL) daftar dosen resmi dari Neo Feeder (`GetListDosen`), memperbarui `id_feeder` & NIDN, atau membuat record dosen baru jika belum ada tanpa menghapus/menimpa NIP lokal.
- `dosen`: Mencocokkan data dosen lokal yang memiliki NIDN ke Neo Feeder (`DetailBiodataDosen`). Dosen ber-NIP lokal tanpa NIDN otomatis di-skip secara aman.
- `penugasan_dosen`: Menarik penugasan dosen PT dari Feeder (`GetListPenugasanDosen`) untuk mendapatkan `id_registrasi_dosen` per tahun ajaran.
- `mahasiswa`: Sinkronisasi batch mahasiswa.
- `biodata_mahasiswa`: Sinkronisasi biodata mahasiswa.
- `riwayat_pendidikan_mahasiswa`: Sinkronisasi riwayat pendidikan mahasiswa.
- `mata_kuliah`: Sinkronisasi data kurikulum dan mata kuliah.
- `prodi`: Pull daftar prodi menggunakan `GetProdi`; nilai UUID `id_prodi` dipetakan ke `siakad_program_studi.id_feeder`. Pull ini juga tersedia pada Pengaturan Integrasi API → Migrasi Program Studi dengan sumber PDDIKTI. Gunakan salah satu jalur tersebut untuk mengisi mapping prodi sebelum impor kurikulum dan mata kuliah.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Sinkronisasi pull_dosen ke Neo Feeder PDDikti selesai",
    "data": {
        "id": 12,
        "entity_type": "pull_dosen",
        "sync_type": "pull",
        "total_records": 10,
        "success_count": 10,
        "failed_count": 0,
        "status": "success",
        "details": [
            {
                "nama_dosen": "Dr. Budi Santoso, M.Kom",
                "nidn": "0012345678",
                "status": "created"
            }
        ]
    }
}
```

---

## GET /api/v1/siakad/feeder-sync/logs

> Menampilkan riwayat log aktivitas sinkronisasi Neo Feeder.

### Headers
| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `page` | integer | ❌ | `1` | Nomor halaman yang ditampilkan |
| `per_page` | integer | ❌ | `15` | Jumlah entri per halaman |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "data": [
        {
            "id": 1,
            "entity_type": "pull_dosen",
            "sync_type": "pull",
            "total_records": 100,
            "success_count": 100,
            "failed_count": 0,
            "status": "success",
            "details": [
                {
                    "nama_dosen": "Dr. Budi Santoso, M.Kom",
                    "nidn": "0012345678",
                    "status": "created"
                }
            ]
        }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1 }
}
```

---

## GET /api/v1/siakad/feeder-sync/mappings

> Menampilkan pemetaan ID entitas lokal SIAKAD dengan ID Feeder PDDikti.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `entity_type` | string | ❌ | — | Filter jenis entitas, misalnya `dosen`, `kelas`, `mahasiswa`, `mata_kuliah`, `prodi`, atau `semester`. |
| `sync_status` | string | ❌ | — | Filter status: `synced`, `pending`, atau `failed`. |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman. |
| `page` | integer | ❌ | `1` | Nomor halaman. |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "data": [
        {
            "id": 1,
            "entity_type": "semester",
            "local_id": 3,
            "feeder_id": "20261",
            "sync_status": "synced",
            "last_synced_at": "2026-11-21T10:00:00.000000Z"
        }
    ],
    "meta": { "current_page": 1, "per_page": 15, "total": 1 }
}
```

---

## Sync Dosen dan Penugasan (berjalan di antrean)

Headers semua endpoint: `Authorization: Bearer {token}`, `Accept: application/json`; POST menambah `Content-Type: application/json`. Izin: `siakad.feeder.manage`.

Sync berjalan sebagai job queue (`QUEUE_CONNECTION=database`), jadi **queue worker wajib berjalan** (`php artisan queue:listen`). Satu lock per domain; Sync Dosen memakai lock yang sama dengan sync dosen penuh di IAM. Progres disimpan 2 jam. Arahnya hanya Feeder -> SIAKAD.

Galat umum:

`401` `{"message":"Unauthenticated."}`
`403` `{"message":"Anda tidak memiliki izin untuk aksi ini."}`
`400` `{"status":"error","message":"Integrasi belum terdaftar. Jalankan IamApiIntegrationSeeder."}`
`403` (progres milik orang lain) `{"status":"error","message":"Anda tidak memiliki akses ke progres ini."}`
`409` `{"status":"error","message":"Sinkronisasi dosen PDDIKTI sedang berjalan. Tunggu hingga selesai."}`
`422` `{"status":"error","message":"Prasyarat belum terpenuhi: Semester Ganjil 2026.","errors":{"prasyarat":["Semester Ganjil 2026"]}}`
`502` `{"status":"error","message":"Permintaan ke Neo Feeder gagal (GetListPenugasanDosen). Periksa koneksi ke server Feeder."}`

### GET /api/v1/siakad/feeder-sync/dosen/perlu-sync

Query: `page` (1), `per_page` (15, maks 50), `sort_order` (`asc`/`desc`, bawaan `desc`), `search` (nama/NIDN/NIP/NUPTK/catatan), `program_studi_id`, `jenis_kelamin` (`L`/`P`), `status_aktif`, `alasan` (`belum`/`gagal`/`berubah`), `lahir_dari`/`lahir_sampai`, `diubah_dari`/`diubah_sampai`, `sync_dari`/`sync_sampai` (`Y-m-d`); `meta.status_list` berisi pilihan status. Muncul bila belum pernah sync, gagal/berbeda, atau `updated_at` lebih baru dari sync terakhir.

```json
{"status":"success","message":"Daftar dosen perlu sync berhasil diambil.","data":[{"id":1,"nidn":"0001","nuptk":null,"nip":null,"nama_lengkap":"Ada","jenis_kelamin":"L","tanggal_lahir":"1990-01-31","program_studi":"D3 Farmasi","status_aktif":"Aktif","id_feeder":null,"updated_at":"2026-12-24T01:00:00+00:00","last_synced_at":null,"alasan":"Belum pernah sync","perubahan":[],"pesan":null}],"meta":{"current_page":1,"last_page":1,"per_page":15,"total":1,"from":1,"to":1,"status_list":["Aktif"]}}
```

### POST /api/v1/siakad/feeder-sync/dosen/sync

```json
{"dosen_ids":[1,2]}
```

`dosen_ids` wajib, 1-50 ID. Response `202`:

```json
{"status":"success","message":"Sinkronisasi dosen dijadwalkan.","data":{"progress_id":"0f8b1c2e-1d3a-4b5c-9e7f-2a6d8c4b1e90"}}
```

Pemetaan: `id_feeder`, lalu NIDN. Dicocokkan lewat `GetListDosen` (limit 500); tiap dosen disimpan sebelum dosen berikutnya. Data lokal tidak ditimpa; perbedaan dilaporkan. ID Feeder yang sudah dipakai dosen lain ditolak. Idempoten.

### GET /api/v1/siakad/feeder-sync/penugasan/perlu-sync

Query: `tahun` (bawaan tahun akademik aktif), `page` (1), `per_page` (15, maks 50), `sort_order` (bawaan `asc`), `search` (nama/NIDN/no. surat/catatan/kolom berubah), `program_studi_id`, `homebase` (`0`/`1`), `alasan` (`Baru`/`Berubah`), `kesiapan` (`siap`/`tertahan`), `tmt_dari`/`tmt_sampai`, `surat_dari`/`surat_sampai` (`Y-m-d`), `batch` (1, maks 40). Pratinjau, tidak menulis: tiap request hanya mengambil satu batch 500 baris Feeder (di-cache 5 menit); `meta` memuat `batch` dan `batch_total` (`null` bila count Feeder tidak tersedia), pencarian berlaku pada batch tersebut.

```json
{"status":"success","message":"Daftar penugasan perlu sync berhasil diambil.","data":[{"id":"uuid","dosen_id":1,"program_studi_id":2,"nama_dosen":"Ada","nidn":"0001","program_studi":"Farmasi","nomor_surat_tugas":"ST-1","tanggal_surat_tugas":"2026-05-25","tmt_surat_tugas":"2026-05-25","is_homebase":true,"alasan":"Baru","perubahan":[],"halangan":null}],"meta":{"current_page":1,"last_page":1,"per_page":15,"total":1,"from":1,"to":1,"tahun":2026,"tahun_list":[2026,2025],"batch":1,"batch_total":1}}
```

### POST /api/v1/siakad/feeder-sync/penugasan/sync

```json
{"tahun":2026,"ids":["uuid-registrasi-dosen"]}
```

`tahun` 4 digit, `ids` 1-50. Response `202` berisi `data.progress_id`. Worker mengambil `GetListPenugasanDosen` per 500 (maks 40 halaman), menyimpan tiap batch sebelum batch berikutnya, total dari `GetCountPenugasanSemuaDosen`. Disimpan pada semester Ganjil; kunci dosen + prodi + semester, sehingga idempoten. Dilewati dengan alasan: penugasan berakhir, dosen/prodi belum ada, ganda. Nilai kosong tidak menimpa data lokal. Tidak ada penghapusan. `fetched = created + updated + skipped`; tiap alasan skip ada di `alasan_skip`. Penugasan yang pernah dihapus di SIAKAD tetapi masih aktif di Feeder dipulihkan.

Sync seluruh penugasan tahun aktif juga bisa lewat `POST /api/admin/api-integrations/{id}/sync` pada integrasi `siakad_penugasan_dosen`.

### GET /api/v1/siakad/feeder-sync/progress/{progressId}

Hanya peminta atau superadmin. `status`: `queued`, `running`, `completed`, `failed`.

```json
{"status":"success","message":"Progres sinkronisasi berhasil diambil.","data":{"progress_id":"uuid","status":"completed","phase":"completed","progress":100,"processed":92,"total":92,"message":"Sinkronisasi penugasan dosen PDDIKTI selesai.","result":{"processed":92,"fetched":92,"created":77,"updated":0,"skipped":15,"alasan_skip":[{"id":"uuid","pesan":"Penugasan sudah berakhir di Feeder."}],"berhasil":77,"gagal":15,"rincian":[{"id":"uuid","nama":"Ada","status":"success","pesan":null}]}}}
```

`404` `{"status":"error","message":"Proses sinkronisasi tidak ditemukan atau sudah kedaluwarsa."}`

### GET /api/v1/siakad/feeder-sync/penugasan/prerequisites dan /dosen/prerequisites

Query `tahun` (penugasan). Dosen tidak punya prasyarat (`data: []`).

```json
{"status":"success","message":"Prasyarat sinkronisasi berhasil diambil.","data":[{"key":"siakad_tahun_akademik","name":"Semester Ganjil 2026","required":true,"ready":true,"data_count":1}]}
```

---

## Izin dan push nonaktif (berlaku untuk semua endpoint di atas)

Headers: `Authorization: Bearer {token}`, `Accept: application/json`.

Seluruh `/api/v1/siakad/feeder-sync/*` butuh izin `siakad.feeder.manage`.

Aksi tulis Feeder (`Insert*`, `Update*`, `Delete*`) mati selama `NEO_FEEDER_PUSH_ENABLED` tidak `true` (bawaan `false`), kecuali kelas dan dosen pengajar yang punya saklar sendiri (lihat Sync Kelas Kuliah). `POST /trigger` dengan `entity_type` `mahasiswa`, `biodata_mahasiswa`, `riwayat_pendidikan_mahasiswa`, atau `mata_kuliah` ditolak:

`400`:
```json
{"status":"error","message":"Kirim data ke Neo Feeder sedang dinonaktifkan."}
```

`401` (tanpa token):
```json
{"message":"Unauthenticated."}
```

`403` (tanpa izin):
```json
{"message":"Anda tidak memiliki izin untuk aksi ini."}
```

---

## POST /api/v1/siakad/feeder-sync/trigger dengan `entity_type: "pull_dosen"`

Headers: `Authorization: Bearer {token}`, `Accept: application/json`, `Content-Type: application/json`. Izin `siakad.feeder.manage`.

Request body:

```json
{"entity_type":"pull_dosen"}
```

`200`:

```json
{"status":"success","message":"Sinkronisasi pull_dosen ke Neo Feeder PDDikti selesai","data":{"id":1,"entity_type":"dosen","sync_type":"pull","status":"partial","total_records":3,"success_count":2,"failed_count":1,"created_count":1,"updated_count":0,"rincian":[{"id":"Rusak","nama":"Rusak","status":"failed","pesan":"Gagal disimpan. Detail ada di log server."}],"alasan_skip":[{"id":null,"pesan":"1 baris merujuk dosen yang sama dalam satu tarikan."}]}}
```

| Field | Arti |
|---|---|
| `total_records` | baris yang diambil (fetched), dari `GetCountDosen` bila tersedia |
| `created_count` | dosen baru |
| `updated_count` | dosen diperbarui |
| `failed_count` | baris gagal, dirinci di `rincian` (maks 100; `id` berisi nama dosen) |
| `alasan_skip` | baris berhasil yang merujuk dosen yang sama (`success - created - updated`) |

**Idempotensi:** dosen dicocokkan lewat `id_feeder`, NIDN, lalu NUPTK; tarikan ulang memperbarui baris yang sama. **Paginasi:** 500 baris per halaman, maks 100 halaman.

Galat:

`401` `{"message":"Unauthenticated."}`
`403` `{"message":"Anda tidak memiliki izin untuk aksi ini."}`
`422` `{"message":"The selected entity type is invalid.","errors":{"entity_type":["The selected entity type is invalid."]}}`
`500` `{"status":"error","message":"Permintaan ke Neo Feeder gagal (GetListDosen). Periksa koneksi ke server Feeder."}`

---

## Sync Kelas Kuliah (SIAKAD -> Neo Feeder)

Kelas **dan dosen pengajarnya**, bersumber dari Distribusi Mengajar: satu mata kuliah + satu rombel = satu kelas Feeder. Jadwal kelas tidak disyaratkan. Dosen mengikuti RPS disetujui pada tahun ajaran yang sama; bila tidak ada, mengikuti distribusi.

Headers: `Authorization: Bearer {token}`, `Accept: application/json`. Izin `siakad.feeder.manage`.

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/feeder-sync/kelas/perlu-sync` | Pratinjau (data lokal, tidak menulis) | Bearer, `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/kelas/prerequisites` | Prasyarat per `semester`, `mode=kirim\|tarik` | Bearer, `siakad.feeder.manage` |
| POST | `/api/v1/siakad/feeder-sync/kelas/sync` | Antrekan kirim atau tarik ID | Bearer, `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/progress/{progressId}` | Progres dan hasil | Bearer, `siakad.feeder.manage` |

Query pratinjau: `semester` (5 digit, bawaan semester aktif), `search` (maks 100), `program_studi_id`, `alasan` (`baru|berubah|dosen|gagal`), `kesiapan` (`siap|tertahan`), `sync_dari/sampai` (`Y-m-d`), `page`, `per_page` (bawaan 15, maks 50), `sort_order` (`asc` bawaan).

`200` pratinjau (`id` = `{mata_kuliah_id}-{rombel_id}`):

```json
{"status":"success","message":"Daftar kelas kuliah perlu sync berhasil diambil.","data":[{"id":"812-3","id_feeder":null,"nama_kelas":"SISTEM OPERASI 25A","rombel":"25A","nama_feeder":"25A","mata_kuliah":"SISTEM OPERASI","kode_mk":"TRPLIK4303","program_studi":"Teknologi Rekayasa Perangkat Lunak","program_studi_id":11,"dosen":[{"nama":"Dosen A","sks":3,"penugasan":false}],"last_synced_at":null,"alasan":"baru","pesan":"Dosen menyusul, belum ada ID penugasan: Dosen A.","halangan":null}],"meta":{"current_page":1,"last_page":1,"per_page":15,"total":1,"semester":"20262","semester_list":[{"value":"20262","label":"2026/2027 Genap"}]}}
```

| `alasan` | Arti |
|---|---|
| `baru` | Belum ber-ID Feeder |
| `berubah` | Data kelas, dosen, SKS, atau ID penugasan berbeda dari yang terakhir dikirim |
| `dosen` | Kelas sudah di Feeder, dosennya belum lengkap terkirim |
| `gagal` | Sync terakhir ditolak |

`200` prasyarat (hanya `required: true` yang menahan):

```json
{"status":"success","message":"Prasyarat sinkronisasi berhasil diambil.","data":[{"key":"siakad_tahun_akademik","name":"Semester 20262 ber-ID Feeder","required":true,"ready":true,"data_count":1},{"key":"siakad_distribusi_mengajar","name":"Distribusi Mengajar aktif semester 20262","required":true,"ready":true,"data_count":7},{"key":"neo_feeder_push","name":"Kirim kelas ke Feeder diaktifkan di server","required":true,"ready":false,"data_count":0},{"key":"siakad_penugasan_dosen","name":"Penugasan dosen 2026 ber-ID Feeder","required":false,"ready":false,"data_count":0},{"key":"neo_feeder_push_dosen","name":"Kirim dosen pengajar ke Feeder diaktifkan di server","required":false,"ready":false,"data_count":0}]}
```

(juga `siakad_program_studi` dan `siakad_mata_kuliah`, wajib). `mode=tarik` tanpa prasyarat saklar kirim dan dosen.

Body: `{"semester":"20262","ids":["812-3"],"mode":"kirim"}` (`ids` wajib, 1-50, unik; `mode` `kirim` bawaan atau `tarik`). `202`:

```json
{"status":"success","message":"Sinkronisasi kelas kuliah dijadwalkan.","data":{"progress_id":"9b1c0f6e-7d0a-4c11-9d55-0c3f7a1e2b44"}}
```

`200` progres:

```json
{"status":"success","message":"Progres sinkronisasi berhasil diambil.","data":{"progress_id":"9b1c0f6e-7d0a-4c11-9d55-0c3f7a1e2b44","status":"completed","phase":"saving","progress":100,"processed":1,"total":1,"message":"Sudah memproses 1 dari 1 kelas.","result":{"processed":1,"fetched":1,"created":1,"updated":0,"skipped":0,"alasan_skip":[{"id":null,"pesan":"SISTEM OPERASI 25A: kelas terkirim, belum ada ID penugasan untuk Dosen A."}],"berhasil":1,"gagal":0,"rincian":[{"id":"812-3","nama":"SISTEM OPERASI 25A","status":"success","pesan":null}]}}}
```

Hitungan per kelas: `created`, `updated`, `skipped`, `berhasil`, `gagal`. Kelas yang terkirim tetapi ada dosen yang ditolak dihitung `gagal` sekaligus `created`/`updated`. Pada `tarik`, `created` selalu 0 dan kelas yang sudah ber-ID dihitung `skipped`.

| Field Feeder | Sumber |
|---|---|
| `id_prodi`, `id_matkul` | Distribusi Mengajar (`id_feeder` prodi dan mata kuliah) |
| `id_semester` | `siakad_tahun_akademik.id_feeder` |
| `nama_kelas_kuliah` | Kode rombel (maks 5 karakter) |
| `kapasitas` | Jadwal kelas dengan mata kuliah dan rombel sama; bila belum ada, tidak dikirim |
| `id_registrasi_dosen` | `siakad_dosen_penugasan.id_feeder` pada tahun ajaran (prodi lalu homebase) |
| `sks_substansi_total` | SKS dosen di distribusi, cadangan SKS mata kuliah |
| `rencana_minggu_pertemuan`, `id_jenis_evaluasi` | 16 dan 1 (Evaluasi Akademik); realisasi tidak dikirim |

**Halangan (kelas tidak dikirim):** nama rombel tidak menghasilkan kode, prodi/mata kuliah belum ber-ID Feeder, dua rombel bernama sama.

**Migrasi:** ID lama dari jadwal dipindahkan; bila mata kuliahnya tidak dapat dipastikan dari distribusi, ID dilewati dan dicatat di log server (pulihkan dengan Tarik ID).

**Cari sebelum tulis:** `GetListKelasKuliah` (semester + mata kuliah, `limit` 500) dan `GetDosenPengajarKelasKuliah` (`limit` 100); respons penuh atau baris tanpa ID ditolak. Yang sudah ada diperbarui, bukan digandakan. Data yang dihapus di SIAKAD tidak dihapus di Feeder.

**Penyimpanan:** `siakad_feeder_kelas` (ID kelas per tahun akademik + mata kuliah + rombel, `id_aktivitas_mengajar` per dosen), status di `siakad_feeder_mappings` (`kelas_kuliah`), riwayat di `siakad_feeder_sync_logs`; setiap perubahan dicatat di audit log. Jalankan migrasi `2026_12_24_160000_create_siakad_feeder_kelas_table`.

**Antrean:** satu kunci per jenis sync; tiap ID disimpan begitu diterima.

**Saklar:** kelas `NEO_FEEDER_PUSH_KELAS_ENABLED`, dosen `NEO_FEEDER_PUSH_PENGAJAR_ENABLED` (bawaan `false`; `NEO_FEEDER_PUSH_ENABLED` menyalakan keduanya).

**Uji Koneksi** (integrasi `siakad_push_kelas_kuliah`) hanya membaca satu baris `GetListKelasKuliah`; sync dari Pengaturan API ditolak `400`.

`entity_type` `kelas` dan `ajar_dosen` dihapus dari `POST /api/v1/siakad/feeder-sync/trigger` (`422`).

Galat: `401` `{"message":"Unauthenticated."}`; `403` GET `{"message":"Anda tidak memiliki izin sinkronisasi Feeder."}`, POST `{"message":"This action is unauthorized."}`; `404` progres tidak ditemukan; `409` sync lain berjalan; `422` `{"status":"error","message":"Prasyarat belum terpenuhi: Kirim kelas ke Feeder diaktifkan di server.","errors":{"prasyarat":["Kirim kelas ke Feeder diaktifkan di server"]}}`; `503` queue tidak tersedia. Galat Feeder per kelas/dosen di `rincian[].pesan`, mis. `Feeder menolak InsertKelasKuliah (kode 5). Periksa data kelas; rinciannya ada di log server.` (`error_desc` hanya di log server).

---

## Sync Peserta Kelas (SIAKAD -> Neo Feeder)

Sumber: KRS berstatus `disetujui`/`dikunci`, detail `aktif`. Satu baris = satu mata kuliah + rombel; kelasnya harus sudah ber-ID Feeder.

Headers: `Authorization: Bearer {token}`, `Accept: application/json`. Izin `siakad.feeder.manage`.

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/feeder-sync/peserta/perlu-sync` | Pratinjau (data lokal, tidak menulis) | Bearer, `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/peserta/prerequisites` | Prasyarat per `semester` | Bearer, `siakad.feeder.manage` |
| POST | `/api/v1/siakad/feeder-sync/peserta/sync` | Antrekan pengiriman | Bearer, `siakad.feeder.manage` |
| GET | `/api/v1/siakad/feeder-sync/progress/{progressId}` | Progres dan hasil | Bearer, `siakad.feeder.manage` |

Query pratinjau: `semester` (5 digit, bawaan semester aktif), `search` (maks 100), `program_studi_id`, `alasan` (`baru|berubah|gagal`), `kesiapan` (`siap|tertahan`), `peserta_dari/sampai` (angka, jumlah peserta), `sync_dari/sampai` (`Y-m-d`), `page`, `per_page` (bawaan 15, maks 50), `sort_order` (`asc` bawaan).

`200` pratinjau (`id` = `{mata_kuliah_id}-{rombel_id}`; rombel `0` bila tidak bisa ditentukan):

```json
{"status":"success","message":"Daftar peserta kelas perlu sync berhasil diambil.","data":[{"id":"812-3","nama_kelas":"SISTEM OPERASI 25A","rombel":"25A","mata_kuliah":"SISTEM OPERASI","kode_mk":"TRPLIK4303","program_studi":"Teknologi Rekayasa Perangkat Lunak","program_studi_id":11,"jumlah_peserta":24,"jumlah_kirim":24,"last_synced_at":null,"alasan":"baru","pesan":null,"halangan":null}],"meta":{"current_page":1,"last_page":1,"per_page":15,"total":1,"semester":"20262","semester_list":[{"value":"20262","label":"2026/2027 Genap"}]}}
```

`200` prasyarat:

```json
{"status":"success","message":"Prasyarat sinkronisasi berhasil diambil.","data":[{"key":"siakad_krs","name":"KRS disetujui semester 20262","required":true,"ready":true,"data_count":168},{"key":"siakad_kelas","name":"Kelas semester ini yang sudah ber-ID Feeder","required":true,"ready":true,"data_count":7},{"key":"neo_feeder_push","name":"Kirim peserta kelas ke Feeder diaktifkan di server","required":true,"ready":false,"data_count":0}]}
```

Body: `{"semester":"20262","ids":["812-3"]}` (`ids` wajib, 1-50 kelas, unik). `202`:

```json
{"status":"success","message":"Sinkronisasi peserta kelas dijadwalkan.","data":{"progress_id":"9b1c0f6e-7d0a-4c11-9d55-0c3f7a1e2b44"}}
```

`200` progres:

```json
{"status":"success","message":"Progres sinkronisasi berhasil diambil.","data":{"progress_id":"9b1c0f6e-7d0a-4c11-9d55-0c3f7a1e2b44","status":"completed","phase":"saving","progress":100,"processed":1,"total":1,"message":"Sudah memproses 1 dari 1 kelas.","result":{"processed":1,"fetched":1,"created":24,"updated":0,"skipped":0,"alasan_skip":[],"berhasil":1,"gagal":0,"rincian":[{"id":"812-3","nama":"SISTEM OPERASI 25A","status":"success","pesan":null}]}}}
```

Hitungan: `created` (peserta ditambahkan) dan `skipped` (sudah ada di Feeder) dihitung **per peserta**; `berhasil`/`gagal` **per kelas**; `updated` selalu 0. `skipped` mencakup yang sudah ada di Feeder dan mahasiswa tanpa ID registrasi, masing-masing dengan alasan per kelas. `alasan_skip` dan `rincian` dibatasi 100.

| Field Feeder | Sumber |
|---|---|
| `id_kelas_kuliah` | `siakad_feeder_kelas.id_feeder` |
| `id_registrasi_mahasiswa` | `siakad_mahasiswa_registrasi` (prodi kelas, lalu utama), cadangan `id_feeder_riwayat` |

**Rombel baris KRS:** `master_kelas_id`, lalu rombel jadwalnya, lalu dicocokkan dengan kelas mahasiswa; tidak ditebak.

**Cari sebelum tulis:** `GetPesertaKelasKuliah` per kelas (`limit` 1000; respons penuh atau baris tanpa ID ditolak), lalu `InsertPesertaKelasKuliah` hanya untuk yang belum ada. **Tidak pernah menghapus** peserta di Feeder; yang keluar dari KRS muncul sebagai `berubah`, dilaporkan sekali di `pesan` dan hasil sync, lalu dilepas dari catatan lokal.

**Penyimpanan:** `siakad_feeder_kelas.peserta_feeder` dan `peserta_synced_at`, status di `siakad_feeder_mappings` (`peserta_kelas`), riwayat di `siakad_feeder_sync_logs`, audit log. Migrasi `2026_12_24_180000_add_peserta_to_siakad_feeder_kelas_table`.

**Saklar:** `NEO_FEEDER_PUSH_PESERTA_ENABLED` (bawaan `false`).

**Uji Koneksi** (integrasi `siakad_push_peserta_kelas`) hanya membaca satu baris `GetPesertaKelasKuliah`; sync dari Pengaturan API ditolak `400`.

Galat: `401` `{"message":"Unauthenticated."}`; `403` GET `{"message":"Anda tidak memiliki izin sinkronisasi Feeder."}`, POST `{"message":"This action is unauthorized."}`; `404` progres tidak ditemukan; `409` sync lain berjalan; `422` `{"status":"error","message":"Prasyarat belum terpenuhi: KRS disetujui semester 20262.","errors":{"prasyarat":["KRS disetujui semester 20262"]}}`; `503` queue tidak tersedia. Galat Feeder per peserta di `rincian[].pesan`, mis. `[B25001] Feeder menolak InsertPesertaKelasKuliah (kode 7). Periksa data; rinciannya ada di log server.` (`error_desc` hanya di log server).
