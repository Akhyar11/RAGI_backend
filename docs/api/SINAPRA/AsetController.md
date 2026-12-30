# AsetController

> **Modul**: SINAPRA (Sarana, Prasarana, & Aset)  
> **Base URL**: `/api/sinapra`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-19  
> **Diperbarui**: 2026-12-30  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/sinapra/kategori-aset` | Listing kategori aset (termasuk parent/child) | ✅ |
| POST | `/api/sinapra/kategori-aset` | Tambah kategori aset | ✅ |
| GET | `/api/sinapra/kategori-aset/{id}` | Detail kategori aset | ✅ |
| PUT | `/api/sinapra/kategori-aset/{id}` | Update kategori aset | ✅ |
| DELETE | `/api/sinapra/kategori-aset/{id}` | Hapus kategori aset | ✅ |
| GET | `/api/sinapra/aset` | Listing inventaris barang/aset | ✅ |
| POST | `/api/sinapra/aset` | Tambah aset baru (satuan atau bulk masal) | ✅ |
| GET | `/api/sinapra/aset/preview-nomor` | Preview kalkulasi format nomor inventaris | ✅ |
| GET | `/api/sinapra/aset/{id}` | Detail aset & riwayat perbaikan/peminjaman | ✅ |
| GET | `/api/sinapra/aset/{id}/label` | Generate label fisik barcode & QR Code aset | ✅ |
| POST | `/api/sinapra/aset/labels/batch` | Generate batch label fisik barcode & QR Code | ✅ |
| GET | `/api/sinapra/aset/{id}/hitung-penyusutan` | Kalkulasi nilai buku & penyusutan aset | ✅ |
| PUT | `/api/sinapra/aset/{id}` | Update data aset | ✅ |
| DELETE | `/api/sinapra/aset/{id}` | Soft delete aset | ✅ |
| POST | `/api/sinapra/aset/{id}/post-jurnal-penyusutan` | Posting beban penyusutan aset ke jurnal umum SIKEU | ✅ |
| GET | `/api/sinapra/aset/{id}/riwayat-penyusutan` | Listing riwayat posting jurnal penyusutan aset | ✅ |

---

## Headers Standar
- `Authorization: Bearer {token}`
- `Accept: application/json`
- `Content-Type: application/json`

---

## GET /api/sinapra/kategori-aset

Deskripsi: Mengambil daftar master kategori aset beserta relasi induk, sub-kategori, dan jumlah aset.

### Query Parameters
- `search` (string, optional) - Pencarian kode atau nama kategori aset.
- `induk_id` (integer, optional) - Filter ID kategori induk (alias kompatibilitas `parent_id` juga didukung dan diarahkan ke kolom `induk_id`).
- `masa_manfaat_tahun` (integer, optional) - Filter masa manfaat dalam tahun.
- `tarif_penyusutan_persen` (number, optional) - Filter tarif penyusutan per tahun (%).
- `sort_by` (string, default: `created_at`) - Whitelist: `created_at`, `kode`, `nama`, `masa_manfaat_tahun`, `tarif_penyusutan_persen`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `desc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.
- `page` (integer, default: 1) - Halaman data yang diambil.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar kategori aset berhasil diambil",
    "data": [
        {
            "id": 2,
            "parent_id": null,
            "kode": "LAB",
            "nama": "Peralatan Laboratorium",
            "masa_manfaat_tahun": 5,
            "tarif_penyusutan_persen": 20,
            "aset_count": 12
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

## GET /api/sinapra/aset

Deskripsi: Mengambil daftar inventaris barang/aset dengan filter kategori, ruangan, status, ketersediaan pinjam, aset laboratorium, serta otomatis scoped ke lab binaan jika user adalah Admin Laboratorium.

### Query Parameters
- `search` (string, optional) - Pencarian nama, kode aset, merk, serial number.
- `kategori_id` (integer, optional) - Filter kategori aset.
- `ruangan_id` (integer, optional) - Filter ruangan/lokasi penempatan aset.
- `kondisi` (enum: `baik`, `rusak_ringan`, `rusak_berat`, optional) - Kondisi fisik.
- `status` (enum: `tersedia`, `dipinjam`, `maintenance`, `dihapuskan`, optional) - Status aset.
- `is_borrowable` (boolean, optional) - Filter apakah aset dapat dipinjam.
- `is_lab_asset` (boolean, optional) - Filter aset laboratorium.
- `penanggung_jawab_pegawai_id` (integer, optional) - Filter aset berdasarkan PIC pegawai SIMPEG penanggung jawab.
- `vendor_id` (integer, optional) - Filter aset berdasarkan ID Supplier / Vendor (`sinapra_master_vendor`).
- `asal_pengadaan_id` (integer, optional) - Filter aset berdasarkan ID Master Asal Pengadaan (`sinapra_master_asal_pengadaan`).
- `asal_pengadaan` (string, optional) - Filter asal/sumber pengadaan aset.
- `program_studi_id` (integer|string, optional) - Filter aset berdasarkan Program Studi SIAKAD (`null` atau `umum` untuk aset umum kampus).
- `sort_by` (string, default: `created_at`) - Whitelist: `created_at`, `kode_aset`, `nama`, `harga_perolehan`, `nilai_buku`, `tanggal_perolehan`, `tanggal_pengadaan`, `jumlah`.
- `sort_order` / `sort_dir` (enum: `asc`, `desc`, default: `desc`) - Urutan data.
- `per_page` / `limit` (integer, default: 15, max: 100) - Jumlah data per halaman.
- `page` (integer, default: 1) - Halaman data yang diambil.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Daftar aset berhasil diambil",
    "data": [
        {
            "id": 1,
            "kategori_id": 2,
            "ruangan_id": 5,
            "program_studi_id": 1,
            "kode_aset": "AST-LAB-001",
            "nama": "Mikroskop Binokuler Digital",
            "merk": "Olympus",
            "model": "CX23",
            "serial_number": "OLY-2026-991",
            "tanggal_perolehan": "2026-01-15",
            "harga_perolehan": 15000000.0,
            "nilai_buku": 12000000.0,
            "kondisi": "baik",
            "status": "tersedia",
            "is_borrowable": true,
            "is_lab_asset": true,
            "program_studi": {
                "id": 1,
                "kode_prodi": "TI-S1",
                "nama": "S1 Teknik Informatika",
                "jenjang": "S1"
            },
            "created_at": "2026-01-15T08:00:00.000000Z"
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

## POST /api/sinapra/aset

Deskripsi: Menambahkan unit inventaris barang/aset baru ke dalam sistem, baik secara Satuan (1 unit) maupun Masal / Bulk (banyak barang sejenis di ruangan yang sama) dengan penomoran baku otomatis: `{nomor_urut}/{kode_ruangan}/{kode_kategori}/INDO/{tahun}`.

### Headers
- `Authorization: Bearer {token}`
- `Accept: application/json`
- `Content-Type: application/json`

### Request Body
```json
{
    "mode": "bulk",
    "jumlah_barang": 5,
    "kategori_id": 2,
    "ruangan_id": 75,
    "program_studi_id": 1,
    "nama": "Monitor LED Samsung 24 Inch",
    "merk": "Samsung",
    "model": "S24R350",
    "serial_number": null,
    "tanggal_perolehan": "2023-08-15",
    "harga_perolehan": 1850000,
    "nomor_urut": 4523,
    "kondisi": "baik",
    "status": "tersedia",
    "is_borrowable": true,
    "is_lab_asset": true,
    "spesifikasi": "IPS Panel 75Hz Full HD",
    "keterangan": "Pengadaan lab komputer semester ganjil"
}
```

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `mode` | string | ❌ | `satuan` (default) atau `bulk` |
| `jumlah_barang` | integer | ❌ | Jumlah unit jika mode bulk (min: 1, max: 100) |
| `jumlah` | integer | ❌ | Jumlah kuantitas inventaris untuk mode satuan (min: 1, max: 10000, default: 1) |
| `kategori_id` | integer | ✅ | ID kategori aset (`sinapra_kategori_aset`) |
| `ruangan_id` | integer | ❌ | ID ruangan penempatan aset (`sinapra_ruangan`) |
| `program_studi_id` | integer | ❌ | ID program studi pemilik aset |
| `penanggung_jawab_pegawai_id` | integer | ❌ | ID pegawai PIC aset |
| `vendor_id` | integer | ❌ | ID Supplier / Vendor (`sinapra_master_vendor`) |
| `kode_aset` | string | ❌ | Nomor inventaris (otomatis digenerate jika kosong) |
| `nomor_urut` | integer | ❌ | Titik awal nomor urut inventaris (opsional) |
| `nama` | string | ✅ | Nama barang / inventaris |
| `merk` | string | ❌ | Merk barang |
| `model` | string | ❌ | Tipe / model barang |
| `serial_number` | string | ❌ | Nomor seri pabrikan (untuk mode satuan) |
| `tanggal_perolehan` | string (date) | ❌ | Format YYYY-MM-DD |
| `tanggal_pengadaan` | string (date) | ❌ | Tanggal pengadaan barang (format YYYY-MM-DD) |
| `asal_pengadaan_id` | integer | ❌ | ID Master Asal Pengadaan (`sinapra_master_asal_pengadaan`) |
| `asal_pengadaan` | string | ❌ | Nama asal / sumber pengadaan (tersinkron otomatis bila `asal_pengadaan_id` diisi) |
| `harga_perolehan` | numeric | ❌ | Harga beli satuan (Rp) |
| `kondisi` | string | ✅ | `baik`, `rusak_ringan`, `rusak_berat` |
| `status` | string | ✅ | `tersedia`, `dipinjam`, `maintenance`, `disetujui_diapkir`, `dihapuskan` |
| `is_borrowable` | boolean | ❌ | Apakah barang dapat dipinjam |
| `is_lab_asset` | boolean | ❌ | Apakah aset laboratorium |
| `spesifikasi` | string | ❌ | Rincian spesifikasi teknis barang |
| `keterangan` | string | ❌ | Catatan perolehan / garansi |

### Response Sukses (201 Created - Satuan)
```json
{
    "status": "success",
    "message": "Data aset berhasil ditambahkan",
    "data": {
        "id": 101,
        "kode_aset": "4523/RF075/KUR/INDO/2023",
        "nomor_urut": 4523,
        "nama": "Kursi Kuliah Ergonomis",
        "kategori_id": 2,
        "ruangan_id": 75,
        "kondisi": "baik",
        "status": "tersedia",
        "created_at": "2026-11-18T13:30:00.000000Z"
    }
}
```

### Response Sukses (201 Created - Masal / Bulk)
```json
{
    "status": "success",
    "message": "Berhasil menambahkan 5 unit barang inventaris aset sekaligus",
    "data": [
        {
            "id": 102,
            "kode_aset": "4523/RF075/KUR/INDO/2023",
            "nomor_urut": 4523,
            "nama": "Monitor LED Samsung 24 Inch"
        },
        {
            "id": 103,
            "kode_aset": "4524/RF075/KUR/INDO/2023",
            "nomor_urut": 4524,
            "nama": "Monitor LED Samsung 24 Inch"
        }
    ]
}
```

### Response Error (422 Unprocessable Entity)
```json
{
    "status": "error",
    "message": "Validasi data gagal.",
    "errors": {
        "nama": [
            "Nama barang / inventaris wajib diisi."
        ],
        "kategori_id": [
            "Kategori aset yang dipilih tidak valid."
        ],
        "jumlah_barang": [
            "Jumlah unit barang maksimal 100 unit."
        ]
    }
}
```

---

## GET /api/sinapra/aset/preview-nomor

Deskripsi: Menghitung simulasi penomoran inventaris secara real-time berdasarkan input ruangan, kategori aset, tahun perolehan, nomor urut awal, dan jumlah barang.

### Headers
- `Authorization: Bearer {token}`
- `Accept: application/json`

### Query Parameters
- `ruangan_id` (integer, optional) - ID lokasi penempatan ruangan.
- `kategori_id` (integer, optional) - ID master kategori aset.
- `tahun` (integer, optional) - Tahun perolehan (default: tahun berjalan).
- `nomor_urut` (integer, optional) - Custom titik awal nomor urut.
- `jumlah` (integer, default: 1, max: 100) - Jumlah barang (mode bulk).

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Preview format nomor inventaris berhasil dihitung",
    "data": {
        "nomor_urut_mulai": 4523,
        "nomor_urut_selesai": 4527,
        "jumlah": 5,
        "kode_ruangan": "RF023",
        "kode_kategori": "KUR",
        "default_institusi": "INDO",
        "tahun": 2023,
        "preview_nomor": "4523/RF023/KUR/INDO/2023",
        "preview_rentang": "4523/RF023/KUR/INDO/2023 s/d 4527/RF023/KUR/INDO/2023",
        "formula": "{nomor_urut}/{kode_ruangan}/{kode_kategori}/INDO/{tahun}"
    }
}
```

### Response Error (401 Unauthorized)
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```

### Response Error (403 Forbidden)
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```

### Response Error (422 Unprocessable Entity)
```json
{
    "status": "error",
    "message": "Validasi query gagal.",
    "errors": {
        "jumlah": [
            "Jumlah unit tidak boleh melebihi 100."
        ]
    }
}
```

---

## GET /api/sinapra/aset/{id}/hitung-penyusutan

Deskripsi: Menghitung estimasi sisa nilai buku aset berdasarkan umur perolehan barang dan persentase penyusutan kategori.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Estimasi penyusutan nilai buku aset berhasil dihitung",
    "data": {
        "aset_id": 1,
        "kode_aset": "AST-IT-001",
        "nama": "PC Workstation Server",
        "harga_perolehan": 20000000.0,
        "nilai_buku_saat_ini": 10000000.0
    }
}
```

---

## DELETE /api/sinapra/aset/{id}

Deskripsi: Menghapus data inventaris aset secara soft delete.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Aset berhasil dihapus",
    "data": null
}
```

---

## Response Error Standar

### 401 Unauthorized
```json
{
    "status": "error",
    "message": "Unauthenticated."
}
```

### 403 Forbidden
```json
{
    "status": "error",
    "message": "Anda tidak memiliki kewenangan untuk mengakses sumber daya ini."
}
```

### 404 Not Found
```json
{
    "status": "error",
    "message": "Aset tidak ditemukan."
}
```

### 422 Unprocessable Entity
```json
{
    "status": "error",
    "message": "Validasi gagal.",
    "errors": {
        "nama": [
            "Nama aset wajib diisi."
        ],
        "kategori_id": [
            "Kategori aset yang dipilih tidak valid."
        ]
    }
}
```

---

## GET /api/sinapra/aset/{id}/label

Deskripsi: Mengambil metadata lengkap stiker label inventaris fisik untuk satu aset, termasuk QR Code dalam format SVG resolusi tinggi dan payload verifikasi aset.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Data label barcode & QR code aset berhasil diambil",
    "data": {
        "id": 1,
        "kode_aset": "AST-LAB-001",
        "nama": "Mikroskop Binokuler Digital",
        "merk": "Olympus",
        "model": "CX23",
        "serial_number": "OLY-2026-991",
        "kategori": "Peralatan Laboratorium Biologi",
        "ruangan_id": 5,
        "lokasi_ruangan": "Laboratorium Biologi Terpadu",
        "lokasi_gedung": "Gedung Saintek Lt. 3",
        "tanggal_perolehan": "2026-01-15",
        "kondisi": "baik",
        "status": "tersedia",
        "qr_content": "http://localhost:8000/sinapra/aset/1",
        "qr_code_svg": "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<svg ...>...</svg>",
        "instansi": "SISTEM SARANA & PRASARANA KAMPUS"
    }
}
```

---

## POST /api/sinapra/aset/labels/batch

Deskripsi: Mengambil sekumpulan metadata label stiker barcode & QR Code sekaligus untuk pencetakan massal (lembar cetak A4 / kertas stiker berkelanjutan).

### Request Body
```json
{
    "aset_ids": [1, 2, 3]
}
```

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `aset_ids` | array | ✅ | Array ID aset yang valid pada database. Min: 1, Max: 100. |
| `aset_ids.*` | integer | ✅ | ID aset fisik `sinapra_aset`. |

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Data label barcode & QR code batch aset berhasil diambil",
    "data": [
        {
            "id": 1,
            "kode_aset": "AST-LAB-001",
            "nama": "Mikroskop Binokuler Digital",
            "qr_code_svg": "<svg ...>...</svg>",
            "lokasi_ruangan": "Laboratorium Biologi Terpadu"
        },
        {
            "id": 2,
            "kode_aset": "AST-LAB-002",
            "nama": "Centrifuge Refrigerated 15000 RPM",
            "qr_code_svg": "<svg ...>...</svg>",
            "lokasi_ruangan": "Laboratorium Kimia Analitik"
        }
    ]
}
```

---

## POST /api/sinapra/aset/{id}/post-jurnal-penyusutan

Deskripsi: Memposting beban penyusutan tahunan aset fisik ke Jurnal Umum SIKEU (double-entry: Dr. 505.01 Beban Penyusutan Aset Tetap / Cr. 105.01 Akumulasi Penyusutan Aset Tetap), sekaligus memperbarui nilai buku aset pada SINAPRA dan mencatat riwayat penyusutan agar tidak terjadi duplikasi periode tahun yang sama.

### Request Body
```json
{
    "tahun": 2026,
    "catatan": "Penyusutan akhir tahun buku peralatan lab"
}
```

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `tahun` | integer | ❌ | Tahun periode penyusutan (default: tahun berjalan saat ini). Min: 2000, Max: tahun berjalan + 1. |
| `catatan` | string | ❌ | Catatan keterangan tambahan penyusutan (maks. 500 karakter). |

### Response Sukses (201 Created)
```json
{
    "status": "success",
    "message": "Jurnal penyusutan aset periode tahun 2026 berhasil diposting ke SIKEU",
    "data": {
        "id": 1,
        "aset_id": 5,
        "tahun": 2026,
        "nominal_penyusutan": 25000000,
        "nilai_buku_sesudah": 75000000,
        "sikeu_jurnal_id": 12,
        "posted_by": 1,
        "catatan": "Penyusutan akhir tahun buku peralatan lab",
        "created_at": "2026-09-30T10:00:00.000000Z",
        "jurnal": {
            "id": 12,
            "nomor_jurnal": "JRN-DEP-20260930-A1B2",
            "tanggal_jurnal": "2026-09-30",
            "total_debet": 25000000,
            "total_kredit": 25000000,
            "status_posting": "posted"
        }
    }
}
```

### Response Gagal (422 Unprocessable Content)
```json
{
    "status": "error",
    "message": "Penyusutan aset untuk periode tahun 2026 sudah pernah diposting ke SIKEU."
}
```

---

## GET /api/sinapra/aset/{id}/riwayat-penyusutan

Deskripsi: Mengambil riwayat posting jurnal penyusutan aset fisik beserta relasi entitas pencatat dan jurnal umum SIKEU.

### Response Sukses (200 OK)
```json
{
    "status": "success",
    "message": "Riwayat penyusutan aset berhasil diambil",
    "data": [
        {
            "id": 1,
            "aset_id": 5,
            "tahun": 2026,
            "nominal_penyusutan": 25000000,
            "nilai_buku_sesudah": 75000000,
            "sikeu_jurnal_id": 12,
            "posted_by": 1,
            "catatan": "Penyusutan akhir tahun buku peralatan lab",
            "created_at": "2026-09-30T10:00:00.000000Z",
            "poster": {
                "id": 1,
                "name": "Super Administrator"
            },
            "jurnal": {
                "id": 12,
                "nomor_jurnal": "JRN-DEP-20260930-A1B2",
                "tanggal_jurnal": "2026-09-30",
                "total_debet": 25000000,
                "total_kredit": 25000000,
                "status_posting": "posted"
            }
        }
    ]
}
```

---

## Catatan
- Penghapusan data aset dan kategori menggunakan mekanisme soft-delete.
- Data kredensial dan password tidak dikembalikan dalam response API.

