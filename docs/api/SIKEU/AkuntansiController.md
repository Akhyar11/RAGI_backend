# AkuntansiController

> **Modul**: SIKEU (Keuangan & Akuntansi)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-05  
> **Diperbarui**: 2026-11-09

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/akuntansi/coa` | Chart of Accounts (Daftar Akun Keuangan) | ✅ Staf Keuangan |
| POST | `/api/v1/sikeu/akuntansi/coa` | Tambah Akun Keuangan (COA) Baru | ✅ Staf Keuangan |
| GET | `/api/v1/sikeu/akuntansi/jurnal` | List Jurnal Umum (envelope `data` + `meta`) | ✅ Staf Keuangan |

> Filter pelacakan ref pengajuan: `?referensi_id={pengajuan_id}`, `?nomor_pengajuan={PO/OPR/RMB/CAIR-ST}` (ikut menarik jurnal anak reimbursement), `?jenis_sumber=reimbursement` (khusus `JRN-RMB`). Detail jurnal operasional menyertakan relasi `referensi` (pengajuan + induknya) di dalam `data`.
| POST | `/api/v1/sikeu/akuntansi/jurnal` | Buat Entri Jurnal Umum Manual | ✅ Staf Keuangan |
| GET | `/api/v1/sikeu/akuntansi/jurnal/{id}` | Detail jurnal + rincian akun | ✅ Staf Keuangan |
| PUT | `/api/v1/sikeu/akuntansi/jurnal/{id}` | Edit jurnal MANUAL (kunci: otomatis, penutup, periode tutup) | ✅ Staf Keuangan |
| DELETE | `/api/v1/sikeu/akuntansi/jurnal/{id}` | Hapus jurnal MANUAL (kunci sama) | ✅ Staf Keuangan |
| POST | `/api/v1/sikeu/akuntansi/jurnal/batch-delete` | Hapus banyak jurnal manual sekaligus (maks. 100 ID, atomik) | ✅ `sikeu.akuntansi.manage` |
| GET | `/api/v1/sikeu/akuntansi/buku-besar` | Laporan Buku Besar per Akun (envelope `data` + `meta`) | ✅ Staf Keuangan |
| GET | `/api/v1/sikeu/akuntansi/laporan?dari=&sampai=` | 4 laporan dari buku (neto, posted only) + rincian neraca & ekuitas | ✅ Staf Keuangan |
| GET | `/api/v1/sikeu/periode` | Daftar periode akuntansi | ✅ Staf Keuangan |
| POST | `/api/v1/sikeu/periode` | Buat periode (tolak rentang bertabrakan) | ✅ Staf Keuangan |
| POST | `/api/v1/sikeu/periode/{id}/tutup` | Tutup buku: kunci + jurnal `JRN-TUTUP` ke 301.02 | ✅ Staf Keuangan |
| GET | `/api/v1/sikeu/pengaturan-jurnal` | Daftar prefix nomor jurnal per jenis | ✅ Staf Keuangan |
| PUT | `/api/v1/sikeu/pengaturan-jurnal` | Simpan prefix (A-Z/0-9/-, maks 12) | ✅ Staf Keuangan |

> UI pengaturan: `/sikeu/akuntansi/pengaturan` (menu Pengaturan Akuntansi, grup AKUNTANSI & LAPORAN).

> UI: `/sikeu/akuntansi/pengaturan` (menu Pengaturan Akuntansi di grup AKUNTANSI & LAPORAN).

## Mode nama akun pelaporan pajak

Jika Auditor Keuangan mengaktifkan mode `publik` melalui `/sikeu/pajak/pelaporan-akun`, nama alias akan ditampilkan sebagai `nama_akun` pada respons COA, jurnal, dan buku besar. Mode `dev` mengembalikan nama COA asli. Alias hanya mengubah penyajian; data COA, detail jurnal, nominal, dan saldo tidak diubah.

---

## GET /api/v1/sikeu/akuntansi/jurnal

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari `nomor_jurnal`, `keterangan`, nama/NIM mahasiswa, nama/no pendaftaran calon mahasiswa, atau relasi pembayaran mahasiswa melalui tagihan (`referensi_id`) |
| `jenis_sumber` | string | ❌ | — | Filter sumber: `pembayaran_mahasiswa`, `pemasukan_hibah`, `pencairan_kas`, `pengeluaran_manual`, `penyesuaian`, `penutupan`, `reimbursement` |
| `referensi_id` | integer | ❌ | — | Filter jurnal by ID pengajuan operasional yang dirujuk |
| `nomor_pengajuan` | string | ❌ | — | Filter by nomor pengajuan (`PO-*`/`OPR-*`/`RMB-*`/`CAIR-ST-*`); ikut menarik jurnal anak reimbursement |
| `status_posting` | string | ❌ | — | `draft` / `posted` |
| `dari` | date | ❌ | — | Batas bawah `tanggal_jurnal` |
| `sampai` | date | ❌ | — | Batas atas `tanggal_jurnal` |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (maks. 100) |
| `page` | integer | ❌ | `1` | Halaman yang diminta |

> Detail jurnal operasional (`pencairan_kas`, `reimbursement`) menyertakan relasi `referensi` (pengajuan + induknya) di dalam `data`.

---

## Basis akrual & konvensi akun

> Penerbitan tagihan `Dr 103.01 / Cr 401.01 (UKT) atau 401.02 (SPMB)`; pembayaran `Dr Kas/Bank / Cr 103.01`; koreksi sebaliknya; hapus tagihan membalik penerbitan; potongan `Dr 504.01 / Cr 103.01` (+ sebaliknya saat batal); dispensasi ACC = memo `JRN-DSP` nol. Bucket laporan: pendapatan `401/402/403`, beban operasional `502.01+505.01`, pemeliharaan `502.02`, lab `502.03`, honorarium `501`, lainnya `503+504`; kas-bank `101+102`, piutang `103`, utang pajak `202`. Filter `dari/sampai` membatasi arus; posisi kumulatif.

### Field laporan keuangan (`GET /akuntansi/laporan`)

| Grup | Field | Keterangan |
|---|---|---|
| `laba_rugi` | `pendapatan.*`, `beban.*`, `surplus_defisit` | Laba rugi periode filter |
| `neraca.aset` | `kas_bank`, `piutang_mahasiswa`, `aset_tetap`, `aset_lainnya`, `total_aset` | Seluruh akun aset (`1xx`), termasuk aset tetap dan aset lainnya |
| `neraca.liabilitas` | `utang_pajak`, `utang_lainnya`, `total_liabilitas` | Seluruh akun liabilitas (`2xx`) |
| `neraca.ekuitas` | `ekuitas_awal`, `laba_ditahan_301`, `surplus_tahun_berjalan`, `total_ekuitas` | Akun ekuitas `301.01`/`301.02`/`301.03` + surplus kumulatif |
| `neraca.total_pasiva` | `total_liabilitas + total_ekuitas` | Harus sama dengan `total_aset` bila buku seimbang |
| `arus_kas` | `arus_kas_operasional`, `saldo_akhir_kas` | Basis kas dari mutasi `101`/`102` |
| `perubahan_ekuitas` | `saldo_awal`, `surplus_defisit`, `saldo_akhir` | Rekonsiliasi perubahan ekuitas |

> Saldo awal yang diposting lewat `SaldoAwalController` akan tampil pada `neraca.ekuitas.ekuitas_awal`
> (akun penyeimbang `301.03`) dan menambah aset/liabilitas terkait.

---

## POST `/api/v1/sikeu/akuntansi/jurnal/batch-delete`

> Menghapus banyak jurnal manual sekaligus (maks. 100 ID) beserta detailnya dalam satu transaksi. Memerlukan izin `sikeu.akuntansi.manage` (atau Admin/Super Admin).

### Request Body

```json
{
    "ids": [1, 2]
}
```

### Response Sukses

**200 OK**
```json
{
    "status": "success",
    "message": "2 jurnal manual berhasil dihapus.",
    "data": null
}
```

### Response Error

**400 Bad Request**
```json
{
    "status": "error",
    "message": "Terdapat 1 jurnal otomatis sistem yang tidak dapat dihapus langsung."
}
```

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
    "message": "Anda tidak memiliki izin menghapus jurnal."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi penghapusan jurnal gagal.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus jurnal terpilih."
}
```

### Catatan

- Ditolak `400` bila terdapat jurnal otomatis, jurnal penutup periode, atau jurnal pada periode tertutup.
- Snapshot `getOriginal()` header jurnal dan detail (`sikeu_detail_jurnal_umum`) dicatat di `core_audit_logs` (`module=SIKEU`, `action=delete`).
