# CalonMahasiswaController

> **Modul**: SPMB / **Base URL**: `/api/spmb/pendaftaran` / **Autentikasi**: Bearer Token (Sanctum) / **Dibuat/Diperbarui**: 2026-12-28

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/spmb/pendaftaran/my` | Mendapatkan data pendaftaran calon mahasiswa yang sedang login beserta status tagihan | ✅ Calon Mhs |
| POST | `/api/spmb/pendaftaran/biodata` | Menyimpan / auto-save draft biodata pendaftaran calon mahasiswa | ✅ Calon Mhs |
| POST | `/api/spmb/pendaftaran/terbitkan-tagihan` | Menerbitkan satu invoice pendaftaran, mengklaim kode diskon, dan memproses checkout | ✅ Calon Mhs |
| POST | `/api/spmb/pendaftaran/finalize` | Finalisasi pendaftaran (kunci formulir dan ubah status draft menjadi submitted) | ✅ Calon Mhs |
| POST | `/api/spmb/pendaftaran/batalkan-tagihan` | Membatalkan tagihan pendaftaran sendiri yang belum dibayar | ✅ Calon Mhs |

---

## [GET] /api/spmb/pendaftaran/my

> Mengambil data pendaftaran aktif dan tagihan virtual account calon mahasiswa yang sedang login.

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
    "data": {
        "pendaftaran": {
            "id": 1,
            "user_id": 10,
            "gelombang_id": 1,
            "program_studi_id": 1,
            "master_tipe_jalur_id": 1,
            "no_pendaftaran": "REG-20260910-1234",
            "nama_lengkap": "Ahmad",
            "nik": "3201234567890001",
            "kewarganegaraan_id": 1,
            "nomor_paspor": null,
            "negara_penerbit_paspor": null,
            "negara_domisili": "Indonesia",
            "status": "draft",
            "status_pembayaran": "belum_bayar"
        },
        "tagihan": {
            "tagihan": {},
            "virtual_account": {}
        }
    }
}
```

### Field `biaya_admin_termasuk` (Diperbarui 2026-12-24)

Setiap item `tagihan_list` memuat `biaya_admin_termasuk` (number): biaya payment gateway (Midtrans/Xendit) yang **sudah termasuk** dalam `total_tagihan`, jadi jangan dijumlahkan lagi. Nilainya `0` bila tidak ada rincian biaya gateway (termasuk H2H, yang biayanya ada di `tagihan.h2h_admin_fee`). Berlaku untuk `GET /pendaftaran/my` dan `POST /pendaftaran/terbitkan-tagihan`; pada yang kedua, item pertama juga tersalin ke level atas `data`.

```json
{
    "tagihan_list": [
        { "tagihan": { "total_tagihan": 304440 }, "virtual_account": null, "biaya_admin_termasuk": 4440 }
    ]
}
```

---

## [POST] /api/spmb/pendaftaran/biodata

> Menyimpan atau memperbarui draft pendaftaran per langkah. Endpoint ini tidak menerbitkan invoice dan tidak mengklaim kuota diskon. `kode_diskon` disimpan sebagai pilihan draft; kosong/null menghapus pilihan selama invoice belum ada. Setelah invoice terbit, pilihan jalur, prodi, jenis pendaftaran, dan kode diskon dikunci. Pilihan jalur baru harus mengarah ke gelombang aktif yang dibuka.

Rincian biaya hanya berasal dari komponen Master Biaya yang ditandai `dibebankan_saat_pendaftaran`. Tarif SIKEU dan `biaya_pendaftaran` gelombang bukan fallback. Jika komponen belum dikonfigurasi, endpoint invoice mengembalikan 422. Kolom `tahun_akademik_id` tidak dikirim dari browser.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Content-Type` | `application/json` | ✅ |
| `Accept` | `application/json` | ✅ |

Saat menyimpan draf, pemeriksaan identitas (NIK, paspor, alamat, wilayah) hanya berlaku untuk field yang diisi; kelengkapannya diperiksa saat finalisasi.

### Body Parameters (Draft Mode - Bertahap)

| Parameter | Type | Required | Deskripsi |
|---|---|---|---|
| `jalur_masuk_id` | integer | ❌ | Jalur pendaftaran pilihan; disimpan pada pendaftaran. Bila `gelombang_id` kosong, gelombang ditentukan otomatis jika hanya ada satu gelombang aktif (dalam periode buka) yang cocok untuk jalur (lihat `GET /api/spmb/gelombang/resolve`) |
| `gelombang_id` | integer | ❌ | ID Gelombang penerimaan; harus gelombang umum atau memetakan `jalur_masuk_id` yang sama, selain itu 422 pada `jalur_masuk_id` |
| `program_studi_id` | integer | ❌ | ID Program studi pilihan 1 |
| `program_studi_pilihan2_id` | integer | ❌ | ID Program studi pilihan 2 |
| `master_tipe_jalur_id` | integer | ❌ | Referensi master tipe jalur |
| `kode_diskon` | string/null | ❌ | Pilihan kode diskon draft. Tidak memakai kuota sebelum invoice dibuat. |
| `nama_lengkap` | string | ❌ | Nama lengkap calon mahasiswa |
| `nik` | string | ❌ | NIK KTP / Kartu Identitas |
| `kewarganegaraan_id` | integer | ❌ | ID item aktif `spmb_master_referensi` dengan tipe `kewarganegaraan` |
| `nomor_paspor` | string | ❌ | Nomor paspor; wajib saat finalisasi WNA dan harus unik |
| `negara_penerbit_paspor` | string | ❌ | Negara penerbit paspor; wajib saat finalisasi WNA |
| `negara_kewarganegaraan` | string | ❌ | Negara kewarganegaraan; wajib saat finalisasi WNA |
| `kode_negara_kewarganegaraan` | string | ❌ | Kode ISO 3166-1 alpha-2; wajib saat finalisasi WNA, dipakai untuk sinkronisasi PDDIKTI |
| `negara_domisili` | string | ❌ | Negara domisili; jika Indonesia, provinsi, kota/kabupaten, dan kecamatan wajib |
| `no_hp` | string | ❌ | Nomor HP / WhatsApp |
| `provinsi` | string | ❌ | Provinsi/state; wajib saat domisili Indonesia |
| `kota_kabupaten` | string | ❌ | Kota/kabupaten/city; wajib saat domisili Indonesia |
| `kecamatan` | string | ❌ | Kecamatan/distrik; wajib saat domisili Indonesia |
| `kode_pos` | string | ❌ | Kode Pos |
| `alamat` | string | ❌ | Alamat lengkap domisili |
| `asal_sekolah` | string | ❌ | Nama sekolah asal |
| `jurusan_sekolah` | string | ❌ | Jurusan saat sekolah |
| `tahun_lulus` | string | ❌ | Tahun kelulusan |
| `nilai_rata_rapor` | numeric | ❌ | Nilai rata-rata rapor |
| `nama_ayah` | string | ❌ | Nama lengkap Ayah |
| `pekerjaan_ayah` | string | ❌ | Pekerjaan Ayah |
| `nama_ibu` | string | ❌ | Nama lengkap Ibu |
| `pekerjaan_ibu` | string | ❌ | Pekerjaan Ibu |
| `penghasilan_ortu` | string | ❌ | Rentang penghasilan orang tua |

### Response Sukses

**200 OK**
```json
{
    "status": "success",
        "message": "Draft biodata berhasil disimpan.",
    "data": {
        "pendaftaran": {
            "id": 1,
            "no_pendaftaran": "REG-20260910-1234",
                        "kode_diskon": "SPMBHEMAT",
            "status": "draft"
        },
                "tagihan": null
    }
}
```

## [POST] /api/spmb/pendaftaran/terbitkan-tagihan

> Memvalidasi kode draft/payload, membekukan kuota, menghitung potongan, dan menerbitkan invoice. Operasi klaim serta pencatatan invoice berada dalam transaksi; retry mengembalikan invoice lama dengan 200 tanpa klaim kuota kedua. Request opsional menerima `kode_diskon`; bila field tidak dikirim server menggunakan pilihan draft.

### Headers

| Header | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `Authorization` | string | Ya | `Bearer {token_calon_mahasiswa}` |
| `Accept` | string | Ya | `application/json` |
| `Content-Type` | string | Ya | `application/json` |

### Body Parameters

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `kode_diskon` | string/null | Tidak | Jika dikirim, harus sama dengan pilihan draft sebelum invoice ada. Jika tidak dikirim, gunakan kode yang tersimpan pada draft. Maksimum 50 karakter. |

### Request Body

```json
{
    "kode_diskon": "SPMBHEMAT"
}
```

### Response Sukses

Invoice baru: `201 Created`. Retry: `200 OK`.

```json
{
    "status": "success",
    "message": "Invoice pendaftaran berhasil diterbitkan dan menunggu pembayaran.",
    "data": {
        "tagihan": { "id": 1, "total_tagihan": 250000, "total_potongan": 233000 },
        "virtual_account": null,
        "tagihan_list": [{ "tagihan": { "id": 1 }, "virtual_account": null }]
    }
}
```

Jika validasi kode, scope jalur/jenis, kuota, atau Master Biaya gagal, endpoint mengembalikan 422 dan klaim tidak tersimpan.

### Response Error

**401 Unauthorized**

```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```

**404 Not Found**

```json
{
    "status": "error",
    "message": "Pendaftaran tidak ditemukan."
}
```

**422 Unprocessable Entity**

```json
{
    "status": "error",
    "message": "Data yang diberikan tidak valid.",
    "errors": {
        "kode_diskon": ["Kode diskon tidak berlaku untuk jalur masuk yang dipilih."]
    }
}
```

## Tagihan beberapa kanal (2026-11-11)

Penerbitan invoice membuat beban per kanal yang ditetapkan pada komponen biaya. Respons `data.tagihan` mempertahankan `tagihan/virtual_account` pertama dan menambahkan `tagihan_list[]` (masing-masing berisi `tagihan` dan `virtual_account`). `GET /api/spmb/pendaftaran/me` menambahkan `data.tagihan_list[]` berisi seluruh tagihan SPMB calon dan `data.kode_diskon_usage` (snapshot klaim/nominal/tagihan_id, ditambah `rincian_daftar_ulang` { nominal_diskon, rincian[] } berisi estimasi potongan kode pada tahap daftar ulang, karena kode bisa hanya mencakup komponen daftar ulang sehingga potongan pendaftaran tetap Rp 0; ditambahkan 2026-12-21). Nominal total tahap harus dihitung dari semua tagihan, bukan hanya item pertama.

## Identitas WNI dan WNA

- Referensi `kewarganegaraan_id` harus mengarah ke item aktif dengan tipe `kewarganegaraan`. Kode WNI mewajibkan NIK 16 digit saat finalisasi. Kode WNA melarang NIK dan mewajibkan `nomor_paspor`, `negara_penerbit_paspor`, `negara_kewarganegaraan`, serta `kode_negara_kewarganegaraan` ISO 3166-1 alpha-2.
- Draft tetap dapat disimpan bertahap sebelum identitas lengkap. `POST /api/spmb/pendaftaran/finalize` menjalankan ulang aturan identitas dan alamat.
- Unggah berkas bersifat opsional (Diperbarui 2026-12-24): `finalize` tidak lagi menolak pendaftaran karena berkas belum diunggah, termasuk requirement bertanda `wajib`.
- `alamat` wajib untuk semua pendaftar. Jika `negara_domisili` adalah Indonesia (atau kosong pada data lama), `provinsi`, `kota_kabupaten`, dan `kecamatan` harus terisi. Untuk negara lain ketiga field administratif tersebut opsional.
- WNA perlu memilih dokumen paspor melalui Master Syarat Berkas untuk jalur masuk yang sesuai. Dokumen tetap divalidasi menggunakan `jenis_dokumen` dan requirement aktif jalur tersebut.
- Referensi `WNI` dan `WNA` dibuat/diaktifkan oleh migrasi identitas WNA. Dropdown mengambil label/kode master; server menggunakan kode master sebagai sumber aturan.

Tagihan menyimpan `payment_gateway_config_id/payment_gateway_name/payment_gateway_environment`. VA dapat null sebelum checkout; jangan membuat VA lokal pengganti pada browser. Registrasi membuka `/spmb/pembayaran?tahap=pendaftaran`. Reissue VA tidak mengubah tagihan dengan kanal eksplisit atau pembayaran tercatat (422). Reset pendaftaran dengan tagihan kanal eksplisit atau pembayaran juga ditolak (422) agar riwayat/order provider tidak terhapus. Kesalahan mapping komponen diteruskan sebagai validasi 422.

---

## [POST] /api/spmb/pendaftaran/batalkan-tagihan

> Calon mahasiswa membatalkan seluruh tagihan pendaftarannya sendiri yang belum dibayar. Tagihan dan VA lokal dihapus dan klaim kode diskon dikembalikan.

**Autentikasi:** ✅ Calon Mhs (hanya pendaftaran miliknya)

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

Tidak ada.

### Request Body

Tidak ada.

### Response Sukses

**200 OK**
```json
{
  "status": "success",
  "message": "Tagihan pendaftaran dibatalkan. Anda dapat memperbarui data lalu membuat tagihan baru.",
  "data": null
}
```

### Response Error

**400** — Syarat tidak terpenuhi. Pesan lain: tidak ada tagihan, sudah ada bukti transfer, link pembayaran masih aktif, VA Xendit/billing H2H sudah terbit, gelombang ditutup, periode akuntansi ditutup.
```json
{ "status": "error", "message": "Hanya tagihan yang belum dibayar yang dapat diubah atau dibatalkan." }
```

**401** — Token tidak ada/tidak valid
```json
{ "message": "Unauthenticated." }
```

**403** — Pengguna tidak punya pendaftaran
```json
{ "status": "error", "message": "This action is unauthorized." }
```
