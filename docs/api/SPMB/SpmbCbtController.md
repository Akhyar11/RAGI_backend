# SpmbCbtAdminController & SpmbCbtPesertaController

> **Modul**: SPMB — Ujian CBT Seleksi & Pemetaan Calon Mahasiswa<br>
> **Base URL**: `/api/spmb/cbt`<br>
> **Autentikasi**: Bearer Token (`auth:api`)<br>
> **Dibuat**: 2026-12-04
> **Diperbarui**: 2026-12-05

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/spmb/cbt/kategori` | Daftar kategori bank soal CBT | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/kategori` | Tambah kategori soal CBT | ✅ `spmb.cbt.manage` |
| PUT | `/api/spmb/cbt/kategori/{id}` | Perbarui kategori soal CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/kategori/{id}` | Hapus kategori soal CBT | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/soal` | Daftar bank soal CBT (paginated & filter) | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/soal` | Buat soal CBT beserta opsi | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/soal/{id}` | Detail soal CBT | ✅ `spmb.cbt.read` |
| PUT | `/api/spmb/cbt/soal/{id}` | Perbarui soal CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/soal/{id}` | Hapus soal CBT | ✅ `spmb.cbt.manage` |
| POST | `/api/spmb/cbt/soal/{soalId}/opsi` | Tambah opsi soal CBT | ✅ `spmb.cbt.manage` |
| PUT | `/api/spmb/cbt/soal/{soalId}/opsi/{opsiId}` | Perbarui opsi soal CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/soal/{soalId}/opsi/{opsiId}` | Hapus opsi soal CBT | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/ujian` | Daftar periode ujian CBT (juga dipakai filter rekap) | ✅ `spmb.cbt.read` / `spmb.laporan.read` |
| POST | `/api/spmb/cbt/ujian` | Buat periode ujian CBT baru | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/ujian/{id}` | Detail periode ujian CBT | ✅ `spmb.cbt.read` |
| PUT | `/api/spmb/cbt/ujian/{id}` | Perbarui periode ujian CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/ujian/{id}` | Hapus periode ujian CBT | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/ujian/{id}/soal` | Daftar soal aktif periode CBT | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/ujian/{id}/soal/sync` | Sinkronisasi soal aktif periode CBT | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/ujian/{id}/peserta` | Daftar peserta undangan periode CBT | ✅ `spmb.cbt.read` |
| GET | `/api/spmb/cbt/ujian/{id}/calon-peserta` | Daftar pendaftar sesuai scope periode, status attempt lintas periode, dan status undangan | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/ujian/{id}/peserta` | Undang pendaftar ke periode CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/ujian/{id}/peserta/{pendaftaranId}` | Hapus undangan peserta | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/rekap` | Rekap hasil CBT per periode + statistik kategori & rekomendasi | ✅ `spmb.cbt.read` / `spmb.laporan.read` |
| GET | `/api/spmb/cbt/rekap/export` | Ekspor rekap hasil CBT (XLSX/CSV) + Audit Log | ✅ `spmb.cbt.read` / `spmb.laporan.read` |
| GET | `/api/spmb/cbt/attempt/{attemptId}/evaluasi` | Detail lembar jawaban peserta untuk evaluasi | ✅ `spmb.cbt.read` |
| PATCH | `/api/spmb/cbt/attempt/{attemptId}/evaluasi` | Simpan koreksi manual uraian & rekomendasi kelayakan | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/saya` | Daftar ujian CBT eligible bagi calon mahasiswa terautentikasi | ✅ Calon Mhs (`PendaftaranCalonMhs` milik user) |
| POST | `/api/spmb/cbt/saya/{ujianId}/mulai` | Mulai atau lanjutkan sesi ujian CBT | ✅ Calon Mhs |
| GET | `/api/spmb/cbt/attempt/{attemptId}/soal` | Ambil soal ujian tanpa `is_benar` / `kunci_jawaban` / `pembahasan` | ✅ Pemilik Attempt |
| PUT | `/api/spmb/cbt/attempt/{attemptId}/autosave` | Autosave jawaban sementara peserta | ✅ Pemilik Attempt |
| POST | `/api/spmb/cbt/attempt/{attemptId}/submit` | Kumpulkan ujian & hitung nilai otomatis per kategori | ✅ Pemilik Attempt |

---

## GET /api/spmb/cbt/soal

> Menampilkan bank soal dengan filter status bank, filter status keterkaitan pada periode CBT, dan pengurutan.

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari teks pertanyaan, kunci jawaban, atau opsi |
| `kategori_id` | integer | ❌ | — | Filter kategori soal |
| `tipe_soal` | string | ❌ | — | Filter tipe soal |
| `tingkat_kesulitan` | string | ❌ | — | Filter tingkat kesulitan |
| `is_active` | boolean | ❌ | — | Filter status aktif pada bank soal |
| `cbt_ujian_id` | integer | ❌ | — | ID periode yang valid untuk menilai status keterkaitan soal; wajib jika `status_periode` digunakan |
| `status_periode` | string | ❌ | — | `aktif`, `pause`, atau `belum_dipilih`; perlu dikirim bersama `cbt_ujian_id` |
| `sort_by` | string | ❌ | `id` | Kolom: `id`, `bobot`, `tipe_soal`, `tingkat_kesulitan`, `is_active`, `created_at` |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman, maksimum `100` |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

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
    "message": "Daftar bank soal CBT berhasil diambil.",
    "data": [
        {
            "id": 12,
            "kategori_id": 3,
            "tipe_soal": "pilihan_ganda",
            "tingkat_kesulitan": "mudah",
            "bobot": "10.00",
            "pertanyaan": "Berapakah hasil 2 + 3?",
            "gambar_path": null,
            "kunci_jawaban": null,
            "pembahasan": null,
            "is_active": true,
            "dibuat_oleh": 7,
            "created_at": "2026-12-05T04:00:00.000000Z",
            "updated_at": "2026-12-05T04:00:00.000000Z",
            "gambar_url": null,
            "kategori": {
                "id": 3,
                "kode": "TPA",
                "nama": "Tes Potensi Akademik"
            },
            "opsi": [],
            "pembuat": null,
            "ujian_soal_count": 1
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
        "kategori_id": null,
        "tipe_soal": null,
        "tingkat_kesulitan": null,
        "is_active": null,
        "cbt_ujian_id": 5,
        "status_periode": "aktif",
        "sort_by": "id",
        "sort_order": "desc"
    }
}
```

### Response Error

**401 Unauthorized** — token tidak valid atau sesi berakhir.
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden** — pengguna tidak memiliki permission `spmb.cbt.read`.
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

**422 Unprocessable Entity** — `cbt_ujian_id` tidak ditemukan, `status_periode` di luar nilai yang didukung, atau `status_periode` dikirim tanpa `cbt_ujian_id`.
```json
{
    "status": "error",
    "message": "The selected status periode is invalid.",
    "errors": {
        "status_periode": [
            "The selected status periode is invalid."
        ]
    }
}
```

**404 Not Found** tidak berlaku untuk endpoint daftar ini. Jika filter tidak menemukan soal, endpoint tetap mengembalikan `200 OK` dengan `data: []`.

---

## GET /api/spmb/cbt/ujian/{id}/calon-peserta

> Menampilkan daftar pendaftar SPMB yang sesuai scope gelombang, jalur masuk, dan program studi pada periode CBT. Status `has_attempt` memperhitungkan attempt dari seluruh periode CBT, sedangkan `is_invited` hanya menunjukkan undangan pada periode yang diminta.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari berdasarkan nama atau nomor pendaftaran |
| `has_attempt` | boolean | ❌ | — | `true`/`1` untuk pernah CBT, `false`/`0` untuk belum pernah CBT |
| `is_invited` | boolean | ❌ | — | `true`/`1` untuk sudah diundang pada periode ini, `false`/`0` untuk belum diundang |
| `status` | string | ❌ | — | Filter status pendaftaran: `draft`, `submitted`, `verified`, `lulus_administrasi`, `gagal_administrasi`, `mahasiswa_baru` |
| `gelombang_id` | integer | ❌ | — | Filter berdasarkan gelombang pendaftaran |
| `program_studi_id` | integer | ❌ | — | Filter berdasarkan pilihan program studi pertama atau kedua |
| `sort_by` | string | ❌ | `nama_lengkap` | Kolom: `no_pendaftaran`, `nama_lengkap`, `status`, `created_at` |
| `sort_order` | string | ❌ | `asc` | Arah urutan: `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman, maksimum `100` |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "Daftar calon peserta CBT berhasil diambil.",
    "data": [
        {
            "id": 1,
            "no_pendaftaran": "PMB-2026-0001",
            "nama_lengkap": "Andi Calon Mahasiswa",
            "status": "verified",
            "status_pembayaran": "lunas",
            "asal_sekolah": "SMAN 1 Jakarta",
            "gelombang_penerimaan": {
                "id": 1,
                "nama": "Gelombang 1 CBT"
            },
            "jalur_masuk": {
                "id": 1,
                "kode": "REG-CBT",
                "nama": "Jalur Reguler CBT"
            },
            "program_studi": {
                "id": 1,
                "kode_prodi": "TRPL-CBT",
                "nama": "Teknologi Rekayasa Perangkat Lunak"
            },
            "has_attempt": true,
            "is_invited": true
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
        "has_attempt": null,
        "gelombang_id": null,
        "program_studi_id": null,
        "sort_by": "nama_lengkap",
        "sort_order": "asc"
    }
}
```

### Catatan

- Daftar hanya memuat pendaftar dalam scope gelombang, jalur, dan prodi periode CBT.
- Pengiriman undangan juga memvalidasi ulang scope yang sama; ID pendaftar di luar scope ditolak dengan HTTP `422`.

---

## Batch Soal

Lihat [SpmbCbtBatchController](SpmbCbtBatchController.md).

---

## DELETE /api/spmb/cbt/kategori/{id}

Kategori yang masih dipakai soal ditolak dengan `422`; nonaktifkan atau pindahkan soalnya terlebih dahulu.

---

## Integritas Data Setelah Ujian Dikerjakan

Berlaku bila soal sudah dijawab atau menjadi soal aktif pada periode yang memiliki attempt.

| Endpoint | Ditolak (`422`) | Tetap diizinkan |
|---|---|---|
| `PUT /api/spmb/cbt/soal/{id}` | Ubah tipe, bobot, kunci jawaban, jumlah atau urutan opsi | Perbaikan redaksi soal, opsi, dan pembahasan |
| `POST` / `DELETE` opsi | Selalu | — |
| `PUT /api/spmb/cbt/soal/{soalId}/opsi/{opsiId}` | Ubah `is_benar` atau `urutan` | Perbaikan `teks` |
| `POST /api/spmb/cbt/ujian/{id}/soal/sync` | Ubah daftar soal aktif atau `bobot_override` | Ubah `urutan` |

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Periode ini sudah dikerjakan peserta, sehingga daftar soal aktif dan bobot tidak dapat diubah.",
    "errors": {
        "items": ["Periode ini sudah dikerjakan peserta, sehingga daftar soal aktif dan bobot tidak dapat diubah."]
    }
}
```

Opsi diperbarui di tempat (ID tetap). Sesi yang melewati batas waktu ditutup dan dinilai oleh `php artisan spmb:tutup-cbt-kadaluarsa`, dijadwalkan tiap 5 menit (memerlukan scheduler Laravel aktif).

---

## Catatan Keamanan & RBAC

- **Anti-Kebocoran Kunci Jawaban**: Endpoint `GET /api/spmb/cbt/attempt/{attemptId}/soal` hanya memilih kolom aman dan tidak pernah menyertakan `is_benar`, `kunci_jawaban`, atau `pembahasan`.
- **Isolasi Kepemilikan Data**: Endpoint `/saya` dan mulai attempt hanya tersedia bagi akun yang memiliki `PendaftaranCalonMhs` (HTTP `403` jika tidak ada). Endpoint soal, autosave, dan submit memverifikasi pemilik attempt serta pendaftaran terkait.
- **Status Pendaftaran**: `syarat_status_pendaftaran` hanya menerima `draft`, `submitted`, `verified`, `lulus_administrasi`, `gagal_administrasi`, atau `mahasiswa_baru`; nilai lain menghasilkan HTTP `422`.
- **URL Gambar**: Respons soal/opsi menyertakan `gambar_url` dari `FileStorageService`; file privat menggunakan signed URL sementara.
- **Pemisahan Peran**: Admin/Staff tanpa pendaftaran tidak pernah dibuatkan profil calon mahasiswa atau role akademik secara otomatis.
- **Laporan Read-Only**: `spmb.laporan.read` dapat membaca dan mengekspor rekap, tetapi tidak membuka bank soal atau detail lembar jawaban CBT.
- **Audit Log**: Perubahan data bank soal, periode ujian, peserta, evaluasi, dan aktivitas ekspor rekap (`action: export`) dicatat ke `audit_logs`.
