# PresensiPengajaranController

> **Modul**: SIMPEG (monitoring sumber data LMS/SIAKAD)
> **Base URL**: `/api/simpeg`
> **Autentikasi**: Bearer token (Passport/Sanctum-compatible API guard)
> **Diperbarui**: 2026-11-24

Controller untuk memantau pertemuan pengajaran dosen berdasarkan relasi aktual SIAKAD `DosenPengampu → Dosen → User`, mengatur cut-off pengisian presensi per periode, dan mengelola izin khusus dosen setelah cut-off. Data ini hanya menjadi indikator/laporan dan tidak masuk ke perhitungan nominal gaji atau proses payroll.

## Permission

| Permission | Akses |
|---|---|
| `simpeg.presensi.pengajaran.read` | Lihat monitoring, cut-off, dan daftar izin |
| `simpeg.presensi.pengajaran.manage` | Atur cut-off, beri izin khusus, dan cabut izin |

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/simpeg/presensi/pengajaran` | Rekap pertemuan/presensi dosen pada satu bulan | ✅ `simpeg.presensi.pengajaran.read` |
| GET | `/api/simpeg/presensi/pengajaran/cutoff` | Baca cut-off periode | ✅ `simpeg.presensi.pengajaran.read` |
| PUT | `/api/simpeg/presensi/pengajaran/cutoff` | Atur atau ubah cut-off periode | ✅ `simpeg.presensi.pengajaran.manage` |
| GET | `/api/simpeg/presensi/pengajaran/exceptions` | Daftar izin khusus dosen pada periode | ✅ `simpeg.presensi.pengajaran.read` |
| POST | `/api/simpeg/presensi/pengajaran/exceptions` | Berikan izin khusus untuk dosen/periode sampai waktu tertentu | ✅ `simpeg.presensi.pengajaran.manage` |
| PATCH | `/api/simpeg/presensi/pengajaran/exceptions/{exception}/revoke` | Cabut izin khusus aktif dengan alasan | ✅ `simpeg.presensi.pengajaran.manage` |
| GET | `/api/simpeg/presensi/pengajaran/beban-mengajar` | Daftar konfigurasi beban SKS wajib & tarif mengajar per dosen | ✅ `simpeg.presensi.pengajaran.read` |
| POST | `/api/simpeg/presensi/pengajaran/beban-mengajar` | Simpan / upsert konfigurasi beban mengajar dosen | ✅ `simpeg.presensi.pengajaran.manage` |
| PUT | `/api/simpeg/presensi/pengajaran/beban-mengajar/{id}` | Perbarui konfigurasi beban mengajar dosen | ✅ `simpeg.presensi.pengajaran.manage` |
| DELETE | `/api/simpeg/presensi/pengajaran/beban-mengajar/{id}` | Hapus konfigurasi beban mengajar dosen | ✅ `simpeg.presensi.pengajaran.manage` |
| GET | `/api/simpeg/presensi/pengajaran/pengecualian-cetak` | Daftar aturan pengecualian kelas/MK/prodi (tidak cetak & non-honor) | ✅ `simpeg.presensi.pengajaran.read` |
| POST | `/api/simpeg/presensi/pengajaran/pengecualian-cetak` | Tambah aturan pengecualian kelas/MK/prodi | ✅ `simpeg.presensi.pengajaran.manage` |
| DELETE | `/api/simpeg/presensi/pengajaran/pengecualian-cetak/{id}` | Hapus aturan pengecualian kelas/MK/prodi | ✅ `simpeg.presensi.pengajaran.manage` |
| GET | `/api/simpeg/presensi/pengajaran/honorarium-rekap` | Hitung rekap honorarium SKS & transport mengajar (`tanggal_awal`, `tanggal_akhir`) | ✅ `simpeg.presensi.pengajaran.read` |
| GET | `/api/simpeg/presensi/pengajaran/honorarium-export` | Export XLSX berformula rekap honorarium mengajar dosen | ✅ `simpeg.presensi.pengajaran.read` |

## Query Parameters

### `GET /presensi/pengajaran`

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `periode` | string `YYYY-MM` | ⚠️ (wajib jika `tanggal_awal`/`tanggal_akhir` kosong) | — | Bulan laporan |
| `tanggal_awal` | date `YYYY-MM-DD` | ❌ | — | Filter tanggal awal pertemuan (opsional) |
| `tanggal_akhir` | date `YYYY-MM-DD` | ❌ | — | Filter tanggal akhir pertemuan (opsional) |
| `search` | string | ❌ | — | Nama dosen, NIDN, kelas, atau mata kuliah |
| `sort_by` | string | ❌ | `nama_lengkap` | `nama_lengkap` atau `nidn` |
| `sort_order` | string | ❌ | `asc` | `asc` / `desc` |
| `per_page` | integer | ❌ | `15` | Maksimum `100` |
| `page` | integer | ❌ | `1` | Nomor halaman |

### `GET /presensi/pengajaran/cutoff` dan `GET /presensi/pengajaran/exceptions`

Keduanya menerima `periode` wajib dengan format `YYYY-MM`. Daftar izin juga menerima `search`, `per_page` (maksimum 100), dan `page`.

## Request Body

### `PUT /presensi/pengajaran/cutoff`

```json
{
  "periode": "2026-11",
  "cutoff_at": "2026-11-30T23:59:00+07:00"
}
```

### `POST /presensi/pengajaran/exceptions`

```json
{
  "dosen_id": 42,
  "periode": "2026-11",
  "valid_until": "2026-12-03T23:59:00+07:00",
  "reason": "Dosen sedang bertugas di luar kampus dan meminta akses untuk melengkapi presensi."
}
```

Izin berlaku bagi seluruh pertemuan dosen terpilih pada periode tersebut sampai `valid_until`. Dosen harus memiliki akun SSO tertaut dan penugasan kelas/pertemuan tetap dibatasi pada pemetaan SIAKAD yang sah. Izin dicatat di audit log dan dapat dicabut.

### `PATCH /presensi/pengajaran/exceptions/{exception}/revoke`

```json
{
  "reason": "Persetujuan dibatalkan oleh Admin SIMPEG."
}
```

## Response Sukses

Semua endpoint mengembalikan envelope `status`, `message`, dan `data`. Endpoint daftar juga mengembalikan `meta` pagination. Contoh baris laporan:

```json
{
  "status": "success",
  "message": "Monitoring presensi pengajaran berhasil dimuat.",
  "data": [
    {
      "dosen_id": 42,
      "user_id": 81,
      "nama_dosen": "Dr. Contoh",
      "nidn": "0012345678",
      "kelas": [
        {
          "kelas_id": 12,
          "kode_kelas": "IF-A",
          "nama_kelas": "Informatika A",
          "mata_kuliah": "Pemrograman",
          "total_mahasiswa": 28,
          "pertemuans": [
            {
              "id": 205,
              "pertemuan_ke": 3,
              "tanggal": "2026-11-10",
              "status_pertemuan": "selesai",
              "total_absensi": 0,
              "total_mahasiswa": 28,
              "status_presensi": "belum_diisi"
            }
          ]
        }
      ],
      "total_pertemuan": 1,
      "pertemuan_terlaksana": 1,
      "presensi_terisi": 0,
      "presensi_belum_diisi": 1,
      "status_pemenuhan": "perlu_dilengkapi"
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

`total_absensi` hanya menghitung rekaman yang benar-benar disimpan. Pertemuan berstatus `terisi` jika seluruh peserta KRS aktif memiliki rekaman; `tanpa_peserta` berarti tidak ada peserta pada KRS. Pengingat dikirim selama roster belum lengkap dan cut-off periode belum tercapai.

Contoh cut-off sebelum diatur:

```json
{
  "status": "success",
  "message": "Pengaturan cut-off berhasil dimuat.",
  "data": {
    "periode": "2026-11",
    "cutoff_at": null,
    "is_closed": false
  }
}
```

## Aturan Penguncian

- Cut-off dihitung per `periode` (`YYYY-MM`) dari `tanggal` pertemuan. Perubahan cut-off berlaku segera bagi seluruh kanal tulis absensi: LMS (`input-token`, `buka-sesi`, `bulk-absensi`, `proses izin`) dan mobile staff (`/mulai`, `/presensi`). Data presensi tetap dikelola lokal di RAG.
- Yang dikunci hanya **penulisan absensi**. Generate/rotasi token, tutup sesi, dan penulisan jurnal presensi tidak dikenai guard cut-off.
- Saat cut-off tercapai, jalur tulis absensi mengembalikan `422` dengan `errors.presensi`: `Batas waktu pengisian presensi periode ini telah berakhir. Hubungi Admin SIMPEG jika memerlukan izin khusus.`
- Admin SIMPEG dapat memberi pengecualian untuk satu dosen dan satu periode dengan batas kedaluwarsa. Pengecualian tidak memperluas kelas yang boleh diakses dosen dan diverifikasi dari relasi `DosenPengampu`.
- Pengingat in-app dikirim harian untuk pertemuan berstatus selesai yang belum memiliki data absensi; pengingat berhenti saat terisi atau cut-off tercapai.
- Tanpa pengaturan cut-off untuk suatu periode, pengingat untuk periode tersebut tidak dikirim dan input presensi tidak ditutup.
- Tidak ada pengaruh terhadap perhitungan payroll.

## Audit

Setiap pembuatan atau perubahan cut-off dicatat otomatis di `core_audit_logs` oleh `PresensiPengajaranCutoffObserver` dengan `module = SIMPEG`, `action = create|update`, `table_name = simpeg_presensi_pengajaran_cutoffs`, serta `old_values`/`new_values` berisi field yang berubah (`periode`, `cutoff_at`, `set_by`). Pencatatan izin khusus dan pencabutannya juga mengikuti jalur SIMPEG yang sama. Audit bersifat best-effort: kegagalan penulisan log tidak membatalkan perubahan cut-off.
