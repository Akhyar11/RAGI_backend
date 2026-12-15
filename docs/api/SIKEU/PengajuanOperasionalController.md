# PengajuanOperasionalController

> **Modul**: SIKEU (Sistem Informasi Keuangan)  
> **Base URL**: `/api/v1/sikeu/pengajuan-operasional`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-09-25  
> **Diperbarui**: 2026-12-14 (daftar dan detail pegawai dibatasi ke pengajuan sendiri; akses lintas pemohon mensyaratkan `sikeu.pengajuan.finance.read`)
>
> **Otorisasi RBAC**:
> - `GET index` / `show`: `sikeu.pengajuan.read`, `sikeu.pengajuan.create`, `sikeu.pengajuan.approve`, `sikeu.kas.manage`, atau `sikeu.pengajuan.finance.read` (atau Super Admin / role `admin`). Hanya pemegang `sikeu.pengajuan.finance.read`, Super Admin, dan role `admin` yang dapat melihat semua pemohon; pengguna lain hanya melihat pengajuan sendiri.
> - Detail pengajuan milik pengguna lain mengembalikan `404`.
> - Permission `sikeu.pengajuan.approve` atau `sikeu.kas.manage` saja tidak memberikan akses lintas pemohon.
> - Dosen, Tendik, dan Admin LPPM menerima `sikeu.pengajuan.read` / `sikeu.pengajuan.create` untuk mengelola pengajuan sendiri.
> - Permission `sikeu.pengajuan.finance.read` diberikan kepada Operator SIKEU, Kabag Keuangan, dan Admin Keuangan Akuntansi.
> - `POST store`: `sikeu.pengajuan.create` (atau Super Admin / Admin).
> - `POST approve` / `pencairan` / `setujui-panjar-simpeg` / `tutup-lpj-simpeg` / `lpj/{id}/verifikasi`: `sikeu.pengajuan.approve` atau `sikeu.kas.manage` (atau Super Admin / Admin).
> - `POST lpj`: pemilik pengajuan (`pemohon_id`) atau permission `sikeu.pengajuan.create` / `sikeu.pengajuan.approve` / `sikeu.kas.manage`.
> - Request tanpa izin mengembalikan HTTP `403 Forbidden` (`{"status":"error","message":"Anda tidak memiliki hak akses..."}`).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| GET | `/api/v1/sikeu/pengajuan-operasional` | Daftar antrean terpadu (filter `sumber`, `tab`, `kategori`, `status`; `tab=operasional` murni tanpa batch bersumber) | ✅ Sanctum |
| GET | `/api/v1/sikeu/pengajuan-operasional/{id}` | Detail rincian (termasuk rincian pegawai batch gaji + jurnal) | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional` | Membuat pengajuan operasional baru | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/approve` | Persetujuan berjenjang (termasuk batch gaji; reject batch gaji mengembalikan slip ke draft) | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/setujui-panjar-simpeg` | Penetapan kas pembayar & nominal panjar dinas SIMPEG (Tahap 3) | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/pencairan` | Pencairan kas & upload resi/bukti bayar panjar (Tahap 5) | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/lpj` | Pengunggahan LPJ operasional sarpras (boleh defisit sebagai dasar reimbursement) | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/reimburse` | Membuat pengajuan reimbursement RMB-* atas selisih kurang bayar LPJ | ✅ Sanctum |
| POST | `/api/v1/sikeu/pengajuan-operasional/{id}/tutup-lpj-simpeg` | Verifikasi LPJ dinas SIMPEG & penutupan kasbon dinas (Tahap 8) | ✅ Sanctum |
| POST | `/api/v1/sikeu/lpj/{id}/verifikasi` | Verifikasi LPJ pengadaan sarpras | ✅ Sanctum |
| GET | `/api/v1/sikeu/referensi/fakultas` | Referensi fakultas | ✅ Sanctum |
| GET | `/api/v1/sikeu/referensi/ruangan` | Referensi ruangan | ✅ Sanctum |
| GET | `/api/v1/sikeu/referensi/kategori-pengajuan` | Referensi kategori pengajuan operasional | ✅ Sanctum |

---

## Antrean Terpadu & Batch Gaji (trial 2026-10-11)

Satu tabel `sikeu_pengajuan_pencairan_kas` menampung banyak sumber dokumen (`sumber_type`/`sumber_id`, unique). Sumber baru = badge + renderer baru, bukan tab/endpoint baru.

| Sumber | `sumber_type` | `sumber_id` | Pembuat |
|---|---|---|---|
| Batch gaji SIMPEG | `gaji_simpeg` | periode `YYYY-MM` | `POST /api/simpeg/payroll/submit-to-sikeu` (idempoten) |
| Bundle Hibah Internal SIPPM | `hibah_sippm` | `{periodeId}-{timestamp}` | `POST /api/sippm/pencairan/kirim-bundle` (`tab=hibah_sippm`) |

> **Bundle Hibah Internal SIPPM (`tab=hibah_sippm`)**: saat dicairkan via `POST /api/v1/sikeu/pengajuan-operasional/{id}/pencairan`, SIKEU otomatis memperbarui status `sippm_pencairan_dana_hibah` menjadi `Sudah Dicairkan` (`cair` / `already_disburse`) dan memicu entry `MonevHibah` untuk Termin 1.

Batch gaji: `jenis_pengajuan = lainnya`, `kategori = non_barang`, status awal `pending_keuangan` (langsung keuangan, tanpa sarpras/LPJ). Rincian per pegawai di `sikeu_pengajuan_item.gaji_pegawai_id`. Alur: approve keuangan → direktur → `disetujui` → `pencairan` (wajib `unit_kas_id`): kas didebet sekali sebesar total bersih, jurnal akrual `JRN-GAJI` (`jenis_sumber = pengeluaran_manual`) diterbitkan per pegawai via `JurnalSikeuService::jurnalGajiPegawai` (Dr 501.01/501.02, Cr kas bersih + 202.01 + 201.01), slip ditandai `paid`. Reject batch mengembalikan slip ke `draft` agar bisa dikoreksi dan diajukan ulang.

### Headers (semua endpoint batch)

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ (POST) |

### GET /api/v1/sikeu/pengajuan-operasional?sumber=gaji_simpeg

**Response Sukses (200 OK):** envelope standar `{status, message, data[], meta, filters}`; tiap baris memuat `sumber_type`, `sumber_id`, `nomor_pengajuan` (`GAJI-YYYYMM-XXXX`), `nominal_diajukan` (total bersih), `status`.

### POST /api/v1/sikeu/pengajuan-operasional/{id}/approve

Persetujuan berjenjang (`pending_sarpras` → `pending_keuangan` → `pending_direktur` → `disetujui`).

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `aksi` | string | ✅ | `approve` atau `reject` |
| `catatan` | string | ❌ | Catatan persetujuan/penolakan (maks 1000 karakter) |
| `unit_kas_id` | integer | ❌ | ID master unit kas (`sikeu_unit_kas.id`) untuk plotting sumber dana oleh Bagian Keuangan pada tahap `pending_keuangan` |
| `nominal_disetujui` | numeric | ❌ | Nominal yang disetujui (`min:1`) |

### Response Error

**403 Forbidden** (tanpa permission `simpeg.payroll.create`/`manage` saat submit)
```json
{ "status": "error", "message": "Anda tidak memiliki hak akses (permission) untuk mengajukan payroll ke SIKEU." }
```

**404 Not Found** (ID batch tidak ada saat approve/pencairan)
```json
{ "status": "error", "message": "No query results for model [App\\Models\\Sikeu\\PengajuanPencairanKas]." }
```

**422 Unprocessable Entity** (tidak ada slip draft / nominal cair ≠ total bersih / kas belum dipilih / saldo kurang)
```json
{ "status": "error", "message": "Tidak ada slip gaji draft periode 2026-10 untuk diajukan." }
```

---

## POST /api/v1/sikeu/pengajuan-operasional/{id}/setujui-panjar-simpeg

> Menyetujui nominal panjar perjalanan dinas SIMPEG serta menetapkan unit kas pembayar oleh Bagian Keuangan (Tahap 3).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body

```json
{
  "unit_kas_id": 1,
  "nominal_disetujui": 500000,
  "catatan": "Panjar disetujui untuk akomodasi dan transportasi"
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Panjar perjalanan dinas berhasil disetujui, menunggu konfirmasi pegawai",
  "data": {
    "id": 10,
    "nomor_pengajuan": "CAIR-ST-20260925-0001",
    "unit_kas_id": 1,
    "nominal_diajukan": 500000,
    "nominal_disetujui": 500000,
    "status": "panjar_disetujui"
  }
}
```

---

## POST /api/v1/sikeu/pengajuan-operasional

> Membuat pengajuan operasional baru. Rekening tujuan transfer bersifat opsional: isi untuk pembayaran vendor langsung (mis. VPS) atau panjar ke rekening pegawai SIMPEG (mis. talangan tinta); kosongkan bila tunai dari kas. Kolom tersimpan di `nama_bank_penerima` / `nomor_rekening_penerima` / `nama_rekening_penerima` dan dapat dikoreksi saat pencairan.

### Request Body (Multipart)

| Field | Type | Required | Keterangan |
|---|---|---|---|
| `unit_kas_id` | integer | ❌ | Opsional saat pengajuan (keuangan menentukan saat pencairan bila kosong) |
| `nama_bank_penerima` | string (maks 50) | ❌ | Bank tujuan (mis. BNI, Mandiri) |
| `nomor_rekening_penerima` | string (maks 50) | ❌ | Nomor rekening tujuan |
| `nama_rekening_penerima` | string (maks 100) | ❌ | Nama pemilik rekening |

---

## POST /api/v1/sikeu/pengajuan-operasional/{id}/pencairan

> Mencairkan dana panjar dinas / pengajuan operasional dan menerbitkan bukti pengeluaran kas (Tahap 5). `unit_kas_id` wajib diisi keuangan bila pengajuan belum punya sumber kas. Jika permohonan berasal dari kanal SINAPRA (`kanal = 'sinapra_pengadaan'`), pencairan ini secara otomatis menyelaraskan status usulan pengadaan barang pada SINAPRA menjadi `proses_pengadaan`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `multipart/form-data` | ✅ |

### Request Body (FormData)

```
nominal_cair: 500000
tanggal_pencairan: 2026-09-25
unit_kas_id: 1
nama_bank_penerima: BNI
nomor_rekening_penerima: 1234567890
nama_rekening_penerima: Nama Pegawai / Vendor
bukti_pencairan: [File resi_transfer.pdf / image]
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Dana berhasil dicairkan dan jurnal otomatis diterbitkan",
  "data": {
    "id": 10,
    "status": "dicairkan"
  }
}
```

---

## POST /api/v1/sikeu/pengajuan-operasional/{id}/lpj

> Pengunggahan LPJ operasional sarpras. Total pakai (`total_realisasi` + rincian tambahan) boleh melebihi nominal yang dicairkan — selisihnya tersimpan sebagai `sisa_nominal` negatif (kurang bayar) dan menjadi dasar pengajuan reimbursement via endpoint `/reimburse` di bawah. Sisa positif wajib memilih `metode_sisa` (`kembali_transfer` / `pakai_lagi`).

---

## POST /api/v1/sikeu/pengajuan-operasional/{id}/reimburse

> Membuat pengajuan anak `RMB-*` (`jenis_pengajuan = reimbursement`, `kategori = non_barang`, status awal `pending_keuangan`) yang ter-link ke pengajuan asal via `parent_pengajuan_id` dan `referensi_eksternal = reimburse:{nomor_asal}`. Reimbursement JANGAN diajukan lewat SINAPRA (khusus pengadaan barang/aset). Alur anak sama seperti pengajuan biasa: approve keuangan → direktur → pencairan (jurnal `JRN-RMB`, `jenis_sumber = reimbursement`).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `multipart/form-data` | ✅ |

### Request Body (Multipart / JSON)

| Field | Type | Required | Keterangan |
|---|---|---|---|
| `nominal_diajukan` | numeric | ❌ | Default = selisih kurang, maksimal = selisih kurang |
| `nama_bank_penerima` | string (maks 50) | ❌ | Default mengikuti pengajuan asal |
| `nomor_rekening_penerima` | string (maks 50) | ❌ | Default mengikuti pengajuan asal |
| `nama_rekening_penerima` | string (maks 100) | ❌ | Default mengikuti pengajuan asal |
| `unit_kas_id` | integer | ❌ | Default mengikuti unit kas pengajuan asal |
| `deskripsi` | string | ❌ | Keterangan klaim (min 10 karakter bila diisi) |
| `file_lampiran` | file (pdf/jpg/jpeg/png) | ❌ | Nota pendukung klaim (maks 5MB) |

### Response Sukses (201 Created)

```json
{
  "status": "success",
  "message": "Pengajuan reimbursement berhasil dibuat dan menunggu verifikasi keuangan",
  "data": {
    "id": 11,
    "nomor_pengajuan": "RMB-20261006-XXXXX",
    "status": "pending_keuangan",
    "parent_pengajuan_id": 10
  }
}
```

### Response Error (422)

```json
{
  "status": "error",
  "message": "Pengajuan asal tidak memiliki selisih kurang bayar (realisasi tidak melebihi pencairan)."
}
```

### Response Error (403 Forbidden)

```json
{
  "status": "error",
  "message": "Anda tidak memiliki hak akses untuk mengajukan reimbursement keuangan."
}
```

### Response Error (401 Unauthorized)

```json
{
  "status": "error",
  "message": "Unauthenticated."
}
```

### Response Error (404 Not Found)

```json
{
  "status": "error",
  "message": "Pengajuan operasional tidak ditemukan."
}
```

---

## POST /api/v1/sikeu/pengajuan-operasional/{id}/tutup-lpj-simpeg

> Memverifikasi laporan pertanggungjawaban panjar perjalanan dinas dari modul SIMPEG, mencatat selisih pengembalian / klaim reimbursement, dan menyelesaikan status pengajuan (Tahap 8).

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |
| `Content-Type` | `application/json` | ✅ |

### Request Body (Multipart / JSON)

| Field | Type | Required | Keterangan |
|---|---|---|---|
| `catatan` | string | ❌ | Catatan verifikasi penutupan kasbon dinas |
| `nominal_pelunasan` | numeric | ❌ | Nominal dana reimburse / pengembalian lebih bayar |
| `file_bukti_pelunasan` | file (image/pdf) | ❌ | Foto/bukti transfer pelunasan kasbon dinas (maks 10MB) |

```json
{
  "catatan": "LPJ dinas telah diverifikasi, reimbursement selisih telah ditransfer ke rekening pegawai",
  "nominal_pelunasan": 150000
}
```

### Response Sukses (200 OK)

```json
{
  "status": "success",
  "message": "Transaksi perjalanan dinas berhasil diverifikasi dan diselesaikan",
  "data": {
    "id": 10,
    "status": "selesai",
    "tipe_pelunasan": "reimbursement",
    "nominal_pelunasan": 150000.00,
    "bukti_pelunasan_url": "http://localhost:8000/api/files/view?path=..."
  }
}
```

---

## Ref akuntansi & pelacakan keuangan

> Pencairan `JRN-EXP` (`jenis_sumber = pencairan_kas`), reimbursement `JRN-RMB` (`jenis_sumber = reimbursement`); keduanya `referensi_id = pengajuan.id` + nomor pengajuan di keterangan. `GET detail pengajuan` menyertakan relasi `jurnal` di dalam `data` (induk + anak RMB). `GET jurnal` mendukung `?referensi_id=`, `?nomor_pengajuan=` (ikut menarik jurnal anak RMB), `?jenis_sumber=reimbursement`; detail jurnal menyertakan relasi `referensi` di dalam `data`. Daftar pengajuan mendukung `?butuh_reimburse=1` (sisa < 0), `?belum_diajukan_reimburse=1` (defisit tanpa RMB aktif), `?belum_cair=1` (disetujui tapi belum dicairkan).
