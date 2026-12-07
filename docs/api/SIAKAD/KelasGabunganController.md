# KelasGabunganController (Kelas Gabungan Operasional)

> **Modul**: SIAKAD & LMS  
> **Base URL**: `/api/v1/siakad/perkuliahan/kelas-gabungan`  
> **Autentikasi**: Bearer Token (Passport)  
> **Dibuat**: 2026-12-03  

Mengelola pengelompokan 2 atau lebih jadwal kelas pada satu periode akademik menjadi satu **Grup Kelas Gabungan** agar pembukaan sesi presensi, token/QR dinamis, penutupan sesi, dan jurnal perkuliahan di LMS maupun Mobile Staff tersinkron otomatis ke semua kelas saudara, sementara absensi dan KRS mahasiswa tetap tercatat pada kelas masing-masing (anti *double-count*).

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/siakad/perkuliahan/kelas-gabungan` | Daftar grup kelas gabungan (pagination, search, filter periode/prodi, scope Kaprodi) | ✅ `siakad.kelas.read` |
| POST | `/api/v1/siakad/perkuliahan/kelas-gabungan` | Buat grup kelas gabungan baru (minimal 2 kelas, anti-bentrok) | ✅ `siakad.kelas.manage` |
| GET | `/api/v1/siakad/perkuliahan/kelas-gabungan/{id}` | Detail grup kelas gabungan | ✅ `siakad.kelas.read` |
| PUT | `/api/v1/siakad/perkuliahan/kelas-gabungan/{id}` | Perbarui grup & daftar kelas anggota | ✅ `siakad.kelas.manage` |
| DELETE | `/api/v1/siakad/perkuliahan/kelas-gabungan/{id}` | Hapus grup kelas gabungan | ✅ `siakad.kelas.manage` |

---

## POST /api/v1/siakad/perkuliahan/kelas-gabungan

### Request Body

```json
{
    "tahun_akademik_id": 1,
    "kode_grup": "GAB-BD-01",
    "nama_grup": "Gabungan Basis Data IF-2A & IF-2B",
    "catatan": "Ruang Auditorium Lt. 2",
    "kelas_ids": [12, 13],
    "primary_kelas_id": 12
}
```

### Response Sukses (`201 Created`)

```json
{
    "status": "success",
    "message": "Grup kelas gabungan berhasil dibuat.",
    "data": {
        "id": 1,
        "tahun_akademik_id": 1,
        "kode_grup": "GAB-BD-01",
        "nama_grup": "Gabungan Basis Data IF-2A & IF-2B",
        "items": [
            { "id": 1, "group_id": 1, "kelas_id": 12, "is_primary": true },
            { "id": 2, "group_id": 1, "kelas_id": 13, "is_primary": false }
        ]
    }
}
```

### Response Error

- **403 Forbidden**: Mahasiswa, dosen tanpa kewenangan prodi, atau Kaprodi yang mencoba menggabungkan kelas di luar program studi kelolaannya.
- **422 Unprocessable Entity**: Kurang dari 2 kelas, beda `tahun_akademik_id`, `kode_grup` duplikat, atau salah satu kelas sudah terdaftar di grup aktif lain.
