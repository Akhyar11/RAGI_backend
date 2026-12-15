# NilaiDosenController

> **Modul**: SIAKAD / **Base URL**: `/api/v1/siakad/obe/nilai-dosen/{distribusiId}` / **Autentikasi**: Bearer Token / **Dibuat/Diperbarui**: 2026-12-15

Input nilai per distribusi mengajar dan kelas. Kolom nilai mengikuti aktivitas mingguan RPS. Semua endpoint memerlukan `siakad.nilai.read`; selain pemegang `siakad.nilai.manage`, akses dibatasi pada kelas yang diampu (koordinator dan anggota tim RPS boleh semua kelas). Menulis ditolak setelah batas input nilai (kecuali admin). Simpan, upload, publikasi, kosongkan, dan export dicatat di audit log.

## Headers

| Header | Nilai | Wajib |
|---|---|---|
| `Authorization` | `Bearer <access_token>` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` (PUT), `multipart/form-data` (upload) | ✅ untuk PUT/POST |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/kelas` | Daftar kelas yang boleh dinilai | ✅ |
| GET | `/kelas/{kelasId}` | Komponen, peserta, dan nilai | ✅ |
| PUT | `/kelas/{kelasId}` | Simpan atau publikasikan nilai | ✅ |
| DELETE | `/kelas/{kelasId}` | Kosongkan nilai yang belum final | ✅ |
| GET | `/kelas/{kelasId}/template` | Unduh template xlsx | ✅ |
| POST | `/kelas/{kelasId}/upload` | Upload nilai dari template | ✅ |
| GET | `/kelas/{kelasId}/export` | Unduh nilai akhir (DAAK) | ✅ |

## Parameters

| Parameter | Lokasi | Type | Required | Deskripsi |
|---|---|---|---|---|
| `distribusiId` | path | integer | ✅ | Distribusi mengajar |
| `kelasId` | path | integer | ✅ (kecuali daftar kelas) | Rombel (`siakad_master_kelas`) |

## [GET] /kelas

**200 OK**
```json
{ "status": "success", "message": "Daftar kelas berhasil diambil.", "data": [ { "id": 212, "nama_kelas": "26A", "jumlah_peserta": 30 } ] }
```

## [GET] /kelas/{kelasId}

**200 OK**
```json
{
    "status": "success",
    "message": "Data nilai berhasil diambil.",
    "data": {
        "mata_kuliah": { "kode_mk": "MIK34203", "nama": "Keamanan Data", "kategori": null, "kelas": "26A", "sks": 2, "sks_teori": 1, "sks_praktik": 1, "semester": 1, "tahun_akademik": "2026/2027 Ganjil" },
        "ada_rps": true,
        "total_bobot": 100,
        "bobot_lengkap": true,
        "komponen": [ { "id": 1, "cpmk_id": 5, "kode_cpmk": "CPMK042", "kode_cpl": "CPL04", "nama_komponen": "-", "uraian": "Tes Tulis", "bobot": 40, "minggu_ke": 1 } ],
        "peserta": [ { "krs_detail_id": 10, "nim": "M001", "nama": "Mahasiswa Contoh", "skor": { "1": 80 }, "rekap": { "5": { "total": 32, "persen": 80, "keterangan": "lulus" } }, "nilai_angka": 32, "nilai_huruf": "E", "is_final": false } ]
    }
}
```

## [PUT] /kelas/{kelasId}

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `is_final` | boolean | ❌ | `true` mempublikasikan seluruh peserta yang sudah punya nilai |
| `grades` | array | ✅ (boleh kosong) | Baris yang diubah |
| `grades.*.krs_detail_id` | integer | ✅ | Peserta |
| `grades.*.scores` | object | ✅ | `{komponen_id: 0-100 atau null}` |

```json
{ "is_final": false, "grades": [ { "krs_detail_id": 10, "scores": { "1": 80, "2": null } } ] }
```
**200 OK**
```json
{ "status": "success", "message": "Nilai 1 mahasiswa disimpan.", "data": { "disimpan": 1, "terkunci": 0 } }
```

## [DELETE] /kelas/{kelasId}

**200 OK**
```json
{ "status": "success", "message": "Nilai 30 mahasiswa dikosongkan.", "data": null }
```

## [GET] /kelas/{kelasId}/template dan /export

**200 OK**: berkas `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` (`Content-Disposition: attachment`). Template ditolak `422` bila total bobot belum 100%.

## [POST] /kelas/{kelasId}/upload

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `file` | file xlsx, maks. 5 MB | ✅ | Template yang sudah diisi |

**200 OK**
```json
{ "status": "success", "message": "Nilai telah diupload untuk 30 mahasiswa.", "data": { "disimpan": 30, "terkunci": 0 } }
```

## Response Error

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```
**403 Forbidden**
```json
{ "status": "error", "message": "Anda hanya dapat membuka kelas yang Anda ampu." }
```
**404 Not Found**
```json
{ "status": "error", "message": "Data tidak ditemukan." }
```
**422 Unprocessable Entity**
```json
{ "status": "error", "message": "Total bobot RPS belum 100% (saat ini: 60%). Sesuaikan RPS terlebih dahulu." }
```

Galat isi berkas upload:
```json
{ "status": "error", "message": "Baris 11: nilai harus angka 0 sampai 100.", "errors": { "file": ["Baris 11: nilai harus angka 0 sampai 100."] } }
```
