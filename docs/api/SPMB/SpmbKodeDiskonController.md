# SpmbKodeDiskonController

> **Modul**: SPMB / **Base URL**: `/api/spmb` / **Autentikasi**: Bearer Token (Sanctum) / **Dibuat/Diperbarui**: 2026-12-02

Admin mengelola kode melalui `/master/kode-diskon` dengan permission `spmb.manage`. Pendaftar mengakses pratinjau melalui `/kode-diskon/validate` dengan permission `spmb.manage`, `spmb.pendaftaran.create`, atau role calon mahasiswa. Preview tidak mengklaim kuota; klaim terjadi saat invoice pendaftaran diterbitkan atau saat input manual disimpan.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/spmb/master/kode-diskon` | Mengambil daftar kode diskon (paginasi) | Bearer Token (`spmb.manage`) |
| POST | `/api/spmb/master/kode-diskon` | Membuat kode diskon baru | Bearer Token (`spmb.manage`) |
| GET | `/api/spmb/master/kode-diskon/{id}` | Detail informasi kode diskon | Bearer Token (`spmb.manage`) |
| PUT | `/api/spmb/master/kode-diskon/{id}` | Memperbarui data kode diskon | Bearer Token (`spmb.manage`) |
| DELETE | `/api/spmb/master/kode-diskon/{id}` | Menghapus (soft delete) kode diskon | Bearer Token (`spmb.manage`) |
| POST | `/api/spmb/kode-diskon/validate` | Validasi dan pratinjau kode diskon calon mahasiswa | Bearer Token (lihat di atas) |

## Headers

Semua endpoint memerlukan header berikut:

| Header | Nilai | Wajib |
|---|---|---|
| Authorization | Bearer {token} | Ya |
| Accept | application/json | Ya |
| Content-Type | application/json | Untuk POST dan PUT |

## [GET] /api/spmb/master/kode-diskon

| Query | Tipe | Default | Keterangan |
|---|---|---:|---|
| search | string | - | Kode atau nama |
| kode, nama | string | - | Filter sebagian |
| is_active | boolean | - | Status aktif |
| tipe_diskon | string | - | `persen`, `nominal`, `total_tetap` (dicocokkan pada aturan komponen) |
| komponen_biaya_id | integer | - | Kode yang punya aturan untuk komponen ini |
| kuota_status | string | - | `tersedia`, `penuh`, `tanpa_batas` |
| berlaku_mulai, berlaku_sampai | date | - | Tanggal sama persis |
| sort_by | string | created_at | kode, nama, batas_penggunaan, berlaku_mulai, berlaku_sampai, is_active, created_at, updated_at |
| sort_order | string | desc | asc atau desc |
| per_page | integer | 15 | 1–100 |
| page | integer | 1 | Nomor halaman |

```json
{"status":"success","message":"Daftar kode diskon berhasil dimuat.",
  "data": [{
    "id": 12,
    "kode": "HEMAT",
    "nama": "Diskon Hemat",
    "batas_penggunaan": 10,
    "berlaku_mulai": "2026-12-01",
    "berlaku_sampai": "2026-12-31",
    "is_active": true,
    "penggunaan_count": 0,
    "jalur_masuk": [{"id": 1, "kode": "REG", "nama": "Reguler"}],
    "program_studi": [{"id": 3, "nama": "Informatika", "jenjang": "S1"}],
    "items": [
      {"id": 1, "komponen_biaya_id": 5, "tipe_diskon": "persen", "nilai": "50.00", "maksimum_potongan": null,
       "komponen_biaya": {"id": 5, "kode": "DAFTAR", "nama": "Pendaftaran", "kategori": "pendaftaran"}}
    ]
  }],
  "meta": {"current_page":1,"per_page":15,"total":1,"last_page":1,"from":1,"to":1,"filters":{}}}
```

## [GET] /api/spmb/master/kode-diskon/{id}

```json
{"status":"success","message":"Detail kode diskon berhasil dimuat.","data": {
    "id": 12,
    "kode": "HEMAT",
    "nama": "Diskon Hemat",
    "batas_penggunaan": 10,
    "berlaku_mulai": "2026-12-01",
    "berlaku_sampai": "2026-12-31",
    "is_active": true,
    "penggunaan_count": 0,
    "jalur_masuk": [{"id": 1, "kode": "REG", "nama": "Reguler"}],
    "program_studi": [{"id": 3, "nama": "Informatika", "jenjang": "S1"}],
    "items": [
      {"id": 1, "komponen_biaya_id": 5, "tipe_diskon": "persen", "nilai": "50.00", "maksimum_potongan": null,
       "komponen_biaya": {"id": 5, "kode": "DAFTAR", "nama": "Pendaftaran", "kategori": "pendaftaran"}}
    ]
  }}
```

## [POST] /api/spmb/master/kode-diskon dan [PUT] /api/spmb/master/kode-diskon/{id}

| Field | Tipe | Wajib | Aturan |
|---|---|---:|---|
| kode | string | Ya | Maks. 50, huruf/angka/-/_, unik; disimpan kapital |
| nama | string | Ya | Maks. 150 |
| items | array | Ya | Minimal satu aturan komponen |
| items.*.komponen_biaya_id | integer | Ya | Unik dalam satu kode |
| items.*.tipe_diskon | string | Ya | `persen`, `nominal`, `total_tetap` |
| items.*.nilai | numeric | Ya | > 0 (boleh 0 untuk `total_tetap`); persen maks. 100 |
| items.*.maksimum_potongan | numeric/null | Tidak | Harus kosong untuk `total_tetap` |
| jalur_masuk_ids | integer[] | Tidak | Kosong = semua jalur |
| program_studi_ids | integer[] | Tidak | Kosong = semua prodi; dicek terhadap prodi pilihan 1 |
| batas_penggunaan | integer/null | Tidak | Kuota total klaim |
| berlaku_mulai, berlaku_sampai | date/null | Tidak | YYYY-MM-DD |
| is_active | boolean | Ya | Status aktif |

```json
{"kode":"HEMAT","nama":"Diskon Hemat","is_active":true,"program_studi_ids":[3],
  "items":[{"komponen_biaya_id":5,"tipe_diskon":"persen","nilai":50}]}
```

POST merespons 201 `Kode diskon berhasil dibuat.`, PUT merespons 200 `Kode diskon berhasil diperbarui.`; `data` seperti detail.

## [DELETE] /api/spmb/master/kode-diskon/{id}

Menonaktifkan kode dengan soft delete. Catatan klaim tetap tersedia untuk audit. Permission: spmb.manage. Path parameter id bertipe integer.

### Response Sukses

**200 OK**

~~~json
{
  "status": "success",
  "message": "Kode diskon berhasil dinonaktifkan dengan soft delete.",
  "data": null
}
~~~

## [POST] /api/spmb/kode-diskon/validate

Body: `kode`, `jalur_masuk_id`, `program_studi_id`, `gelombang_id` (semua wajib). Kode harus memenuhi jalur dan prodi sekaligus.

`nominal_diskon_daftar_ulang` dihitung dengan urutan yang sama dengan tagihan daftar ulang: potongan gelombang (dan potongan kustom calon) lebih dulu, lalu kode diskon. Kode yang sudah diklaim (`already_applied: true`) juga mengembalikan nilai ini beserta `rincian` bertahap `daftar_ulang`.

```json
{"kode":"HEMAT","jalur_masuk_id":1,"program_studi_id":3,"gelombang_id":2}
```

```json
{
  "status": "success",
  "message": "Kode diskon valid.",
  "data": {
    "kode": "HEMAT",
    "subtotal_komponen": 300000,
    "nominal_diskon": 150000,
    "total_setelah_diskon": 150000,
    "nominal_diskon_daftar_ulang": 1000000,
    "rincian": [{"komponen_biaya_id": 5, "nama": "Pendaftaran", "nominal_biaya": 300000, "nominal_diskon": 150000, "tahap": "pendaftaran"}],
    "already_applied": false
  }
}
```

Error: 401, 403, dan 422:

```json
{"status":"error","message":"Data yang diberikan tidak valid.","errors":{"kode_diskon":["Kode diskon tidak berlaku untuk program studi yang dipilih."]}}
```

## Aturan Klaim, Masa Berlaku, dan Kuota

Tanggal mulai dan akhir inklusif mengikuti `SPMB_TIMEZONE` (default `Asia/Jakarta`). Kuota dikunci dan diperiksa transaksional saat klaim, dan klaim dicatat di audit log. Aturan komponen dibekukan pada saat klaim. Potongan berlaku untuk komponen pendaftaran maupun daftar ulang dan tidak melebihi sisa nominal komponen setelah potongan lain.
