# SpmbCbtAdminController & SpmbCbtPesertaController

> **Modul**: SPMB — Ujian CBT Seleksi & Pemetaan Calon Mahasiswa<br>
> **Base URL**: `/api/spmb/cbt`<br>
> **Autentikasi**: Bearer Token (`auth:api`)<br>
> **Dibuat**: 2026-12-04
> **Diperbarui**: 2026-12-18

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/spmb/cbt/kategori` | Daftar kategori bank soal CBT | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/kategori` | Tambah kategori soal CBT | ✅ `spmb.cbt.manage` |
| PUT | `/api/spmb/cbt/kategori/{id}` | Perbarui kategori soal CBT | ✅ `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/kategori/{id}` | Hapus kategori soal CBT | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/soal` | Daftar bank soal CBT (paginated & filter) | ✅ `spmb.cbt.read` |
| POST | `/api/spmb/cbt/soal` | Buat soal CBT beserta opsi | ✅ `spmb.cbt.manage` |
| POST | `/api/spmb/cbt/gambar` | Unggah gambar soal/opsi (JPG/PNG/WebP, maks. 2 MB) | ✅ `spmb.cbt.manage` |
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
| POST | `/api/spmb/cbt/ujian/{id}/soal/{ujianSoalId}/anulir` | Anulir soal (`alasan` wajib) dan nilai ulang | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/ujian/{id}/peserta` | Daftar peserta yang sudah memasukkan kode periode ini | ✅ `spmb.cbt.read` |
| GET | `/api/spmb/cbt/rekap` | Rekap hasil CBT per periode + statistik kategori & rekomendasi | ✅ `spmb.cbt.read` / `spmb.laporan.read` |
| GET | `/api/spmb/cbt/rekap/export` | Ekspor rekap hasil CBT (XLSX/CSV) + Audit Log | ✅ `spmb.cbt.read` / `spmb.laporan.read` |
| GET | `/api/spmb/cbt/attempt/{attemptId}/evaluasi` | Detail lembar jawaban peserta untuk evaluasi | ✅ `spmb.cbt.read` |
| PATCH | `/api/spmb/cbt/attempt/{attemptId}/evaluasi` | Simpan koreksi manual uraian & rekomendasi kelayakan | ✅ `spmb.cbt.manage` |
| GET | `/api/spmb/cbt/saya` | Daftar ujian yang kodenya sudah dimasukkan atau pernah dikerjakan | ✅ Calon Mhs (`PendaftaranCalonMhs` milik user) |
| POST | `/api/spmb/cbt/saya/gabung` | Gabung ujian dengan `kode_akses` (maks. 10x/menit) | ✅ Calon Mhs |
| POST | `/api/spmb/cbt/saya/{ujianId}/mulai` | Mulai atau lanjutkan sesi ujian CBT | ✅ Calon Mhs |
| GET | `/api/spmb/cbt/attempt/{attemptId}/soal` | Ambil soal ujian tanpa `is_benar` / `kunci_jawaban` / `pembahasan` | ✅ Pemilik Attempt |
| PUT | `/api/spmb/cbt/attempt/{attemptId}/autosave` | Autosave jawaban sementara peserta | ✅ Pemilik Attempt |
| POST | `/api/spmb/cbt/attempt/{attemptId}/submit` | Kumpulkan ujian & hitung nilai otomatis per kategori | ✅ Pemilik Attempt |

**Anulir soal:** berlaku per periode dan tidak dapat dibatalkan. Semua peserta mendapat bobot penuh, sesi yang sudah selesai dinilai ulang, dan sesi yang berlangsung ikut aturan ini saat dikumpulkan. Nilai uraian dan rekomendasi yang diubah panitia dipertahankan. Respons: `data.dinilai_ulang`.

**Satu sesi aktif:** permintaan mulai yang bersamaan dikunci per pendaftar; `(cbt_ujian_id, pendaftaran_id, attempt_ke)` unik.

**Jalur penerimaan pada rekap:** setiap baris `GET /api/spmb/cbt/rekap` dan detail `GET /api/spmb/cbt/attempt/{id}/evaluasi` memuat `pendaftaran.jalur_masuk` (`id`, `kode`, `nama`). Jalur diambil dari `jalur_masuk_id` pendaftar; bila kosong (data lama) dipakai jalur tunggal dari gelombangnya, dan `null` bila gelombang memetakan beberapa jalur. Ekspor `rekap/export` menamai kolomnya **Jalur Penerimaan** dengan aturan yang sama. Filter `jalur_masuk_id` tidak berubah.

**Kode akses:** setiap periode mendapat `kode_akses` unik 6 karakter saat dibuat dan tidak dapat diubah. Peserta mengirim `{ "kode_akses": "AB23CD" }` ke `/saya/gabung`; kode salah atau periode belum aktif menghasilkan HTTP `422`. Tidak ada lagi penargetan gelombang/jalur/prodi maupun undangan (`gelombang_id`, `jalur_masuk_id`, `program_studi_id`, `mode_peserta` tidak lagi diterima).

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

## Format Pertanyaan (WYSIWYG)

`pertanyaan` pada `POST /api/spmb/cbt/soal`, `PUT /api/spmb/cbt/soal/{id}`, dan simpan batch berupa teks biasa atau HTML dari editor WYSIWYG. Server menyaringnya ke daftar putih tag tanpa atribut (`p, div, br, b, strong, i, em, u, s, sub, sup, ul, ol, li, blockquote, span, code, pre`); `script`, `iframe`, `style`, gambar, tautan, dan semua atribut dibuang sebelum disimpan. Respons dan layar ujian mengembalikan HTML yang sudah bersih, dirender frontend persis seperti di editor. Pertanyaan tanpa teks nyata (mis. `<p><br></p>`) ditolak 422. Data lama berupa teks biasa tetap tampil dengan baris barunya.

## [POST] /api/spmb/cbt/gambar

> Gambar disimpan di penyimpanan privat (materi ujian rahasia); `url` berupa Signed URL sementara (bukan URL publik), dibuat ulang setiap soal dimuat. Unggahan dicatat di audit log. Mengunggah satu gambar untuk soal atau opsi. `path` yang dikembalikan dikirim kembali sebagai `gambar_path` pada soal/opsi/batch. Dibatasi 60 permintaan per menit. SVG tidak diterima (dapat memuat skrip).

### Request Body (multipart/form-data)

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `gambar` | file | ✅ | JPG, PNG, atau WebP, maksimal 2 MB |

### Response Sukses

**201 Created**
```json
{
    "status": "success",
    "message": "Gambar berhasil diunggah.",
    "data": { "path": "spmb/cbt/2026/12/3f2b8c1e-9d4a-4c8e-b1a7-0f5d6e7a8b9c.png", "url": "https://spmb-new.example.test/api/files/view?path=spmb/cbt/2026/12/3f2b8c1e-9d4a-4c8e-b1a7-0f5d6e7a8b9c.png&expires=1766000000&signature=abc123" }
}
```

### Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```

**403 Forbidden**
```json
{ "status": "error", "message": "This action is unauthorized." }
```

**422 Unprocessable Entity**
```json
{ "status": "error", "message": "Gambar harus berformat JPG, PNG, atau WebP.", "errors": { "gambar": ["Gambar harus berformat JPG, PNG, atau WebP."] } }
```

---

## Format Opsi Jawaban

`opsi.*.teks` berupa teks dengan format huruf saja (`b, strong, i, em, u, s, sub, sup, br`); tag lain, atribut, dan skrip dibuang server sebelum disimpan. Opsi boleh hanya berisi gambar (`gambar_path`) dengan teks kosong; opsi tanpa teks nyata dan tanpa gambar ditolak 422. `gambar_path` pada soal dan opsi wajib berupa hasil unggah CBT (diawali `spmb/cbt/`), sehingga tidak dapat merujuk berkas fitur lain.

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

**Masa tenggang:** autosave dan submit masih diterima sampai `SPMB_CBT_TENGGANG_DETIK` (default 60) detik setelah `deadline_at`. `sisa_detik` tetap 0 setelah `deadline_at`, dan waktu selesai tidak dicatat melewati `deadline_at`. Setelah tenggang, autosave menghasilkan HTTP `422` dengan `errors.attempt`.

---

## POST /api/spmb/cbt/ujian/{id}/soal/{ujianSoalId}/anulir

> Menganulir soal pada satu periode dan menilai ulang sesi yang sudah selesai. Permission `spmb.cbt.manage`. `alasan` wajib, maks. 500 karakter.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Request Body

```json
{ "alasan": "Kunci jawaban salah" }
```

### Response Sukses

**200 OK**
```json
{ "status": "success", "message": "Soal dianulir. 1 hasil ujian dinilai ulang.", "data": { "dinilai_ulang": 1 } }
```

### Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Token tidak valid atau sesi telah berakhir." }
```

**403 Forbidden**
```json
{ "status": "error", "message": "Anda tidak memiliki izin untuk melakukan aksi ini." }
```

**404 Not Found**
```json
{ "status": "error", "message": "CbtUjianSoal tidak ditemukan." }
```

**422 Unprocessable Entity**
```json
{ "status": "error", "message": "Soal ini sudah dianulir.", "errors": { "soal": ["Soal ini sudah dianulir."] } }
```

---

## POST /api/spmb/cbt/saya/gabung

> Calon mahasiswa menambahkan ujian dengan kode dari panitia. `kode_akses` wajib, maks. 12 karakter, tidak peka huruf besar/kecil.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Request Body

```json
{ "kode_akses": "AB23CD" }
```

### Response Sukses

**200 OK**
```json
{ "status": "success", "message": "Ujian \"CBT Gelombang 1\" berhasil ditambahkan.", "data": { "id": 1, "judul": "CBT Gelombang 1" } }
```

### Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Token tidak valid atau sesi telah berakhir." }
```

**403 Forbidden**
```json
{ "status": "error", "message": "Anda tidak memiliki izin untuk melakukan aksi ini." }
```

**422 Unprocessable Entity**
```json
{ "status": "error", "message": "Kode ujian tidak ditemukan atau ujian belum aktif.", "errors": { "kode_akses": ["Kode ujian tidak ditemukan atau ujian belum aktif."] } }
```

**429 Too Many Requests**
```json
{ "status": "error", "message": "Terlalu banyak percobaan. Silakan coba lagi dalam beberapa saat.", "retry_after": 60 }
```

---

## Catatan Keamanan & RBAC

- **Anti-Kebocoran Kunci Jawaban**: Endpoint `GET /api/spmb/cbt/attempt/{attemptId}/soal` hanya memilih kolom aman dan tidak pernah menyertakan `is_benar`, `kunci_jawaban`, atau `pembahasan`.
- **Isolasi Kepemilikan Data**: Endpoint `/saya` dan mulai attempt hanya tersedia bagi akun yang memiliki `PendaftaranCalonMhs` (HTTP `403` jika tidak ada). Endpoint soal, autosave, dan submit memverifikasi pemilik attempt serta pendaftaran terkait.
- **Status Pendaftaran**: `syarat_status_pendaftaran` hanya menerima `draft`, `submitted`, `verified`, `lulus_administrasi`, `gagal_administrasi`, atau `mahasiswa_baru`; nilai lain menghasilkan HTTP `422`.
- **URL Gambar**: Respons soal/opsi menyertakan `gambar_url` dari `FileStorageService`; file privat menggunakan signed URL sementara.
- **Pemisahan Peran**: Admin/Staff tanpa pendaftaran tidak pernah dibuatkan profil calon mahasiswa atau role akademik secara otomatis.
- **Laporan Read-Only**: `spmb.laporan.read` dapat membaca dan mengekspor rekap, tetapi tidak membuka bank soal atau detail lembar jawaban CBT.
- **Audit Log**: Perubahan data bank soal, periode ujian, peserta, evaluasi, dan aktivitas ekspor rekap (`action: export`) dicatat ke `audit_logs`.
