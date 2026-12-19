# SpmbCbtBatchController

**Modul:** SPMB
**Base URL:** `/api/spmb/cbt`
**Autentikasi:** Bearer Token (Passport)
**Status:** Dibuat 2026-12-08

## Endpoint

| Method | Endpoint | Fungsi | Auth (permission) |
|---|---|---|---|
| GET | `/api/spmb/cbt/batch` | Daftar batch soal | `spmb.cbt.read` |
| GET | `/api/spmb/cbt/batch/{id}` | Detail batch beserta soal & opsi | `spmb.cbt.read` |
| POST | `/api/spmb/cbt/batch` | Buat batch beserta soalnya | `spmb.cbt.manage` |
| PUT | `/api/spmb/cbt/batch/{id}` | Simpan ulang seluruh isi batch | `spmb.cbt.manage` |
| DELETE | `/api/spmb/cbt/batch/{id}` | Hapus batch yang tidak dipakai periode | `spmb.cbt.manage` |
| PUT | `/api/spmb/cbt/ujian/{id}/batch` | Pilih batch untuk periode ujian | `spmb.cbt.manage` |

## Request Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer {token}` | Ya |
| `Accept` | `application/json` | Ya |
| `Content-Type` | `application/json` | Ya (POST/PUT) |

## GET /api/spmb/cbt/batch

| Query | Tipe | Default | Keterangan |
|---|---|---|---|
| `search` | string | - | Cari judul batch |
| `is_active` | boolean/string | - | `true` atau `false` |
| `sort_by` | string | `id` | `id`, `judul`, `is_active`, `created_at`, `soal_count` |
| `sort_order` | string | `desc` | `asc` atau `desc` |
| `per_page` | integer | `15` | Maksimal 100 |
| `page` | integer | `1` | Halaman |

**200**
```json
{
    "status": "success",
    "message": "Daftar batch soal CBT berhasil diambil.",
    "data": [
        {"id": 1, "judul": "TPA Gelombang 1", "deskripsi": null, "is_active": true, "soal_count": 1, "ujian_count": 0, "total_bobot": 10}
    ],
    "meta": {"current_page": 1, "per_page": 15, "total": 1, "last_page": 1, "from": 1, "to": 1}
}
```

## GET /api/spmb/cbt/batch/{id}

**200** (sama dengan respons `201` di bawah, pesan `Detail batch soal CBT berhasil diambil.`). `terkunci: true` berarti batch sudah dikerjakan peserta.

## POST /api/spmb/cbt/batch dan PUT /api/spmb/cbt/batch/{id}

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `judul` | string | Ya | Maks 255 |
| `deskripsi` | string | Tidak | Maks 2000 |
| `is_active` | boolean | Tidak | Default `true` |
| `soal` | array | Ya | 1–200 soal; urutan array menjadi urutan soal |
| `soal.*.id` | integer | Tidak | Diisi untuk soal yang sudah ada (PUT) |
| `soal.*.tipe_soal` | string | Ya | `pilihan_ganda`, `isian_singkat`, `uraian` |
| `soal.*.bobot` | number | Ya | 0–100 |
| `soal.*.pertanyaan` | string | Ya | Teks biasa atau HTML dari editor WYSIWYG. Disaring server ke daftar putih tag tanpa atribut: `p, div, br, b, strong, i, em, u, s, sub, sup, ul, ol, li, blockquote, span, code, pre`. `script`, `iframe`, `style`, gambar, tautan, dan semua atribut dibuang. Pertanyaan yang tidak bersisa teks (mis. `<p><br></p>`) ditolak 422. |
| `soal.*.kategori_id` | integer | Tidak | |
| `soal.*.tingkat_kesulitan` | string | Tidak | `mudah`, `sedang`, `sukar` |
| `soal.*.kunci_jawaban` | string | Tidak | Isian singkat / uraian |
| `soal.*.pembahasan` | string | Tidak | |
| `soal.*.gambar_path` | string | Tidak | Path hasil `POST /api/spmb/cbt/gambar` (wajib diawali `spmb/cbt/`; jalur lain atau `..` ditolak 422) |
| `soal.*.opsi` | array | PG | Minimal 2, maksimal 10, tepat 1 `is_benar` |
| `soal.*.opsi.*.teks` | string | Ya, kecuali ada `gambar_path` | Teks format huruf saja (tebal, miring, garis bawah, coret, sub/superskrip, baris baru); tag lain dan atribut dibuang server. Opsi tanpa teks nyata dan tanpa gambar ditolak 422 |
| `soal.*.opsi.*.gambar_path` | string | Tidak | Gambar opsi, aturan path sama dengan `soal.*.gambar_path` |

```json
{
    "judul": "TPA Gelombang 1",
    "soal": [
        {
            "tipe_soal": "pilihan_ganda",
            "bobot": 10,
            "pertanyaan": "Berapa 1 + 1?",
            "opsi": [{"teks": "2", "is_benar": true}, {"teks": "3", "is_benar": false}]
        }
    ]
}
```

**201** (POST) / **200** (PUT)
```json
{
    "status": "success",
    "message": "Batch soal CBT berhasil dibuat.",
    "data": {
        "id": 1,
        "judul": "TPA Gelombang 1",
        "deskripsi": null,
        "is_active": true,
        "terkunci": false,
        "soal": [
            {
                "id": 1, "batch_id": 1, "urutan": 1, "tipe_soal": "pilihan_ganda", "bobot": "10.00",
                "pertanyaan": "Berapa 1 + 1?", "kategori": null,
                "opsi": [{"id": 1, "teks": "2", "is_benar": true, "urutan": 1}, {"id": 2, "teks": "3", "is_benar": false, "urutan": 2}]
            }
        ]
    }
}
```

Penyimpanan bersifat atomik. Soal yang tidak dikirim pada PUT dihapus. Setelah dikerjakan peserta, soal tidak dapat ditambah atau dihapus, dan tipe, kunci, serta opsi tidak dapat diubah. Redaksi dan `bobot` tetap dapat diubah pada status apa pun; perubahan bobot menilai ulang sesi yang sudah selesai pada periode yang memakai bobot dasar soal (tanpa `bobot_override`). Perubahan isi batch disalin ke periode yang memakainya.

## DELETE /api/spmb/cbt/batch/{id}

**200**
```json
{"status": "success", "message": "Batch soal CBT berhasil dihapus.", "data": null}
```

Ditolak `422` bila batch dipakai periode ujian.

## PUT /api/spmb/cbt/ujian/{id}/batch

```json
{"batch_ids": [1, 2]}
```

**200**: `message` = `Batch soal periode ujian berhasil disimpan.`, `data` = detail periode ujian termasuk `batches: [{"id": 1, "judul": "TPA Gelombang 1"}]` dan `soal_count`. Ditolak `422` bila komposisi soal berubah pada periode yang sudah dikerjakan.

## Error

**401**
```json
{"status": "error", "message": "Token tidak valid atau sesi telah berakhir."}
```

**403**
```json
{"status": "error", "message": "Unauthorized access. Menu ini belum diaktifkan untuk role Anda di database."}
```

**404** (batch/periode tidak ditemukan; mode debug menambahkan detail exception)
```json
{"message": "No query results for model [App\\Models\\Spmb\\CbtBatch] 999"}
```

**422**
```json
{
    "status": "error",
    "message": "Soal 1: pilihan ganda butuh minimal 2 opsi dan tepat 1 kunci.",
    "errors": {"soal.0": ["Soal 1: pilihan ganda butuh minimal 2 opsi dan tepat 1 kunci."]}
}
```
