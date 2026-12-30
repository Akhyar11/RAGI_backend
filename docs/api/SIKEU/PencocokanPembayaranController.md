# PencocokanPembayaranController

> **Modul**: SIKEU  
> **Base URL**: `/api/v1/sikeu/payment-matches`  
> **Autentikasi**: Bearer Token (Passport) ✅  
> **Dibuat**: 2026-12-14  
> **Diperbarui**: 2026-12-30

Antrean verifikasi usulan pencocokan transaksi migrasi. Akses hanya diberikan melalui permission `sikeu.pembayaran.reconcile` (role Admin Keuangan Pembayaran Mahasiswa).

## Matriks Akses

| Kapabilitas | Mahasiswa | Admin Keuangan Pembayaran | Role lain |
|---|---|---|---|
| Melihat transaksi migrasi | Hanya transaksi pada profil sendiri | Antrean semua usulan | ❌ |
| Mengirim usulan | Untuk pembayaran dan tagihan milik sendiri | ❌ | ❌ |
| Menyetujui / menolak | ❌ | Ya, termasuk batch | ❌ |
| Mengubah identitas/profil mahasiswa | ❌ | ❌ | ❌ |

Super Admin mengikuti bypass permission sistem yang sudah ada untuk oversight, tanpa dibuatkan role atau profil akademik.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/payment-matches` | Daftar/pencarian/filter usulan dengan pagination | ✅ `sikeu.pembayaran.reconcile` |
| POST | `/api/v1/sikeu/payment-matches/batch-approve` | Menyetujui pilihan usulan secara batch | ✅ `sikeu.pembayaran.reconcile` |
| POST | `/api/v1/sikeu/payment-matches/batch-reject` | Menolak pilihan usulan secara batch | ✅ `sikeu.pembayaran.reconcile` |

## Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {access_token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ untuk POST |

## GET `/api/v1/sikeu/payment-matches`

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari kode transaksi, nomor tagihan, serta NIM/nama mahasiswa maupun calon mahasiswa |
| `status` | string | ❌ | — | `pending`, `approved`, atau `rejected` |
| `sort_by` | string | ❌ | `created_at` | Kolom whitelist: `created_at`, `status`, `diputuskan_pada` |
| `sort_order` | string | ❌ | `desc` | `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah per halaman, maksimum `100` |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

### Data Calon Mahasiswa

Untuk calon mahasiswa, `mahasiswa_id` bernilai `null` dan `calon_mahasiswa_id` terisi. Objek `mahasiswa` diisi data calon agar antrean punya satu kolom identitas, sehingga `mahasiswa.id` adalah ID `spmb_pendaftaran_calon_mhs`, **bukan** ID `siakad_mahasiswa`.

```json
{
    "mahasiswa_id": null,
    "calon_mahasiswa_id": 12,
    "mahasiswa": { "id": 12, "nim": "20240012", "nama_lengkap": "Nama Calon" },
    "calon_mahasiswa": { "id": 12, "nim": "20240012", "nama_lengkap": "Nama Calon" }
}
```

Untuk mahasiswa biasa, `calon_mahasiswa_id` dan `calon_mahasiswa` bernilai `null`.

### Response Sukses

```json
{
    "status": "success",
    "message": "Daftar usulan pencocokan pembayaran berhasil dimuat.",
    "data": [
        {
            "id": 4,
            "pembayaran_id": 31,
            "mahasiswa_id": 12,
            "from_tagihan_id": 81,
            "to_tagihan_id": 92,
            "to_detail_tagihan_id": 146,
            "alasan": "Pembayaran ini untuk UKT semester 1, bukan tagihan sementara migrasi.",
            "status": "pending",
            "pembayaran": {
                "id": 31,
                "tagihan_id": 81,
                "kode_transaksi": "LEG-2024-0031",
                "jumlah_bayar": "1500000.00",
                "waktu_bayar": "2024-08-12T10:00:00.000000Z",
                "status": "success",
                "catatan": "NIM: 20240012 | #Daftar Ulang"
            },
            "mahasiswa": {
                "id": 12,
                "nim": "20240012",
                "nama_lengkap": "Nama Mahasiswa"
            },
            "tagihan_asal": {
                "id": 81,
                "nomor_tagihan": "INV-MIG-0081",
                "catatan_approval": "Biaya Daftar Ulang",
                "source_system": "LEGACY_MIGRATOR",
                "details": [
                    {
                        "id": 101,
                        "master_biaya_id": 6,
                        "keterangan": "Biaya Daftar Ulang",
                        "terbayar": "1500000.00",
                        "master_biaya": {
                            "id": 6,
                            "nama": "Biaya Daftar Ulang"
                        }
                    }
                ]
            },
            "tagihan_tujuan": {
                "id": 92,
                "nomor_tagihan": "INV-2024-0092"
            },
            "detail_tagihan_tujuan": {
                "id": 146,
                "master_biaya": {
                    "id": 6,
                    "nama": "UKT Semester 1"
                }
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
        "search": null,
        "status": "pending",
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

## POST `/api/v1/sikeu/payment-matches/batch-approve`

Setiap ID diproses dalam transaksi terpisah. Validasi kepemilikan, sumber migrasi, periode akuntansi, saldo tagihan, serta komponen diulang saat keputusan diterapkan. Kegagalan pada satu ID tidak membatalkan ID lain.

### Request Body

```json
{
    "request_ids": [4, 5],
    "catatan_keputusan": "Data sesuai bukti pembayaran migrasi."
}
```

`request_ids` wajib unik dan berisi 1–100 ID.

### Response Sukses / Parsial

```json
{
    "status": "success",
    "message": "Proses persetujuan batch selesai.",
    "data": {
        "results": [
            {
                "request_id": 4,
                "status": "success",
                "decision": "approved"
            },
            {
                "request_id": 5,
                "status": "error",
                "message": "Pembayaran berada pada periode akuntansi yang sudah ditutup."
            }
        ],
        "succeeded": 1,
        "failed": 1
    }
}
```

## POST `/api/v1/sikeu/payment-matches/batch-reject`

Menolak pengajuan pending pilihan. Catatan penolakan wajib diisi minimal 5 karakter.

### Request Body

```json
{
    "request_ids": [4, 5],
    "catatan_keputusan": "Nomor tagihan tujuan tidak sesuai bukti."
}
```

Response menggunakan struktur hasil batch yang sama, dengan `decision: "rejected"` untuk item yang berhasil.

## Dampak Persetujuan dan Audit

- Persetujuan memindahkan pembayaran asli ke tagihan tujuan dan menambah alokasi komponen tujuan. Jika importer sebelumnya sudah mengalokasikan pembayaran pada tagihan sumber, alokasi itu dikurangi dan status tagihan sumber dihitung ulang; jika importer hanya mencatat transaksi tanpa mengubah total/alokasi tagihan, total sumber dibiarkan tidak berubah.
- Kas dan jurnal pembayaran tidak dibuat ulang karena tidak ada dana baru yang diterima; riwayat transaksi dan kode pembayaran asli tetap dipertahankan.
- Data pengajuan, keputusan, pembayaran, tagihan, dan rincian komponen dicatat ke `audit_logs`.
- Usulan yang ditolak atau gagal validasi tidak mengubah alokasi pembayaran.

## Catatan Field Rincian pada `studentOptions()` (`GET /api/v1/mobile/mahasiswa/sikeu/payment-matches` & opsi admin)

Setiap item di `data.pembayaran` juga mengembalikan informasi asal transaksi untuk validasi sebelum pencocokan:

```json
{
    "id": 31,
    "kode_transaksi": "LEG-2024-0031",
    "jumlah_bayar": 1500000,
    "waktu_bayar": "2024-08-12T10:00:00.000000Z",
    "channel_bayar": "NONTUNAI",
    "catatan": "NIM: 20240012 | #Daftar Ulang",
    "catatan_bersih": "#Daftar Ulang",
    "rincian_pembayaran": "Biaya Daftar Ulang",
    "has_detail_rincian": true,
    "tagihan_asal": {
        "id": 81,
        "nomor_tagihan": "INV-MIG-0081",
        "catatan_approval": "Biaya Daftar Ulang",
        "source_system": "LEGACY_MIGRATOR",
        "details": [
            {
                "id": 101,
                "nama_biaya": "Biaya Daftar Ulang",
                "keterangan": "Biaya Daftar Ulang",
                "terbayar": 1500000
            }
        ]
    }
}
```

- `catatan_bersih`: isi `catatan` tanpa prefix teknis `NIM: ... | `.
- `rincian_pembayaran`: ringkasan dengan prioritas `sikeu_detail_tagihan` → `catatan_approval` → `catatan_bersih` → `"Pembayaran Migrasi (belum dirinci)"`.
- `has_detail_rincian`: `true` apabila tagihan asal sudah memiliki baris di `sikeu_detail_tagihan`.

---

## POST `/api/v1/sikeu/payment-matches/direct`

> Koreksi pencocokan pembayaran langsung oleh Admin Keuangan (`sikeu.pembayaran.reconcile`). Mendukung pencocokan satu (`pembayaran_id`) atau banyak transaksi (`pembayaran_ids`) ke satu tagihan tujuan (`tagihan_id`). Setiap transaksi diproses melalui `submit()` lalu `approve()` dalam satu `DB::transaction()` dan dicatat ke `audit_logs` per record menggunakan `getOriginal()` / `getChanges()`.
>
> Untuk calon mahasiswa kirim `is_calon: true`; `mahasiswa_id` lalu berisi ID `spmb_pendaftaran_calon_mhs` dan disimpan di kolom `calon_mahasiswa_id`.

### Request Body

| Field | Tipe | Wajib | Default | Keterangan |
|---|---|---|---|---|
| `mahasiswa_id` | integer | Ya | — | ID `siakad_mahasiswa`, atau ID `spmb_pendaftaran_calon_mhs` jika `is_calon` |
| `is_calon` | boolean | Tidak | `false` | `true` untuk calon mahasiswa |
| `tagihan_id` | integer | Ya | — | Tagihan tujuan |
| `pembayaran_ids` | integer[] | Salah satu | — | 1–50 ID unik, beberapa transaksi sekaligus |
| `pembayaran_id` | integer | Salah satu | — | Satu transaksi |
| `catatan_keputusan` | string | Tidak | — | Catatan keputusan, maksimum 500 karakter |

```json
{
    "mahasiswa_id": 12,
    "is_calon": false,
    "tagihan_id": 92,
    "pembayaran_ids": [31, 32],
    "pembayaran_id": null,
    "catatan_keputusan": "Koreksi langsung oleh Admin Keuangan"
}
```

### Response Sukses (201 Created)

```json
{
    "status": "success",
    "message": "Koreksi pencocokan pembayaran berhasil diterapkan langsung.",
    "data": {
        "id": 14,
        "status": "approved",
        "count": 2,
        "request_ids": [14, 15]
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
    "message": "This action is unauthorized."
}
```

**404 Not Found**
```json
{
    "status": "error",
    "message": "Resource tidak ditemukan."
}
```

**422 Unprocessable Entity (tagihan tujuan belum memiliki detail)**
```json
{
    "status": "error",
    "message": "Tagihan tujuan belum memiliki rincian komponen biaya sehingga tidak dapat dicocokkan.",
    "errors": {
        "tagihan_id": ["Tagihan tujuan belum memiliki rincian komponen biaya sehingga tidak dapat dicocokkan."]
    }
}
```

**422 Unprocessable Entity (aturan bisnis pembayaran tidak terpenuhi)**
```json
{
    "status": "error",
    "message": "Total sisa komponen tagihan yang dipilih belum mencukupi nominal pembayaran.",
    "errors": {
        "pembayaran_id": ["Total sisa komponen tagihan yang dipilih belum mencukupi nominal pembayaran."]
    }
}
```
