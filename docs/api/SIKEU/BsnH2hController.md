# BsnH2hController

> **Modul**: SIKEU (Sistem Informasi Keuangan Kampus)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Passport `auth:api`)  
> **Dibuat**: 26 Desember 2026  
> **Diperbarui**: 26 Desember 2026

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| POST | `/api/v1/sikeu/tagihan/{id}/terbitkan-h2h` | Terbitkan billing VA H2H BTN Syariah (native/bridge) | ✅ `auth:api` |
| POST | `/api/v1/sikeu/h2h/sync` | Sinkronisasi pembayaran dari bridge Go (no-op pada mode native) | ✅ `auth:api` |
| GET | `/api/v1/sikeu/h2h/status` | Diagnostik mode H2H (`native` / `bridge`) dan konektivitas | ✅ `auth:api` |
| GET | `/api/v1/sikeu/h2h/logs` | Riwayat log request & response H2H MAJA/BTNS (preview JSON) | ✅ `auth:api` + `sikeu.paymentgateway.manage` |

---

## GET /api/v1/sikeu/h2h/logs

> Mengambil riwayat request masuk dari bank MAJA/BTNS beserta response dari RAG (termasuk error validasi `422`, kegagalan checksum/auth, kode RC bank, dan server error) yang tersimpan di tabel `sikeu_h2h_request_logs`.

### Headers

| Key | Value | Required |
|---|---|---|
| `Authorization` | `Bearer {token}` | ✅ |
| `Accept` | `application/json` | ✅ |

### Query Parameters

| Parameter | Type | Required | Default | Deskripsi |
|---|---|---|---|---|
| `search` | string | ❌ | — | Cari pada `nomor_pembayaran`, `id_tagihan`, `id_transaksi`, `nomor_jurnal_pembukuan`, atau `msg` |
| `action` | string | ❌ | — | Filter aksi: `inquiry`, `payment`, `reversal` |
| `outcome` | string | ❌ | — | Filter hasil: `success`, `validation_error`, `auth_error`, `bank_error`, `server_error` |
| `rc` | string | ❌ | — | Filter response code bank (mis. `00`, `30`, `14`, `88`, `91`) |
| `sort_by` | string | ❌ | `created_at` | Kolom pengurutan: `created_at`, `http_status`, `duration_ms`, `action`, `rc` |
| `sort_order` | string | ❌ | `desc` | Arah urutan: `asc` atau `desc` |
| `per_page` | integer | ❌ | `15` | Jumlah data per halaman (min. 1, maks. 100) |
| `page` | integer | ❌ | `1` | Nomor halaman |

### Response Sukses (200 OK)

```json
{
    "status": "success",
    "message": "Riwayat log H2H berhasil diambil.",
    "data": [
        {
            "id": 1,
            "action": "inquiry",
            "kode_bank": "BTNS",
            "kode_biller": "31310",
            "kode_channel": "MBANK",
            "kode_terminal": "MBANK_APP",
            "nomor_pembayaran": "13202600123",
            "id_tagihan": "20261226000001",
            "id_transaksi": "INQ-MBANK-6b2f1bd872b89",
            "nomor_jurnal_pembukuan": null,
            "tagihan_id": 1,
            "http_status": 200,
            "rc": "00",
            "msg": "Inquiry Success",
            "outcome": "success",
            "ip_address": "127.0.0.1",
            "duration_ms": 9,
            "request_payload": {
                "action": "inquiry",
                "kodeBank": "BTNS",
                "kodeBiller": "31310",
                "kodeChannel": "MBANK",
                "kodeTerminal": "MBANK_APP",
                "nomorPembayaran": "13202600123",
                "tanggalTransaksi": "20261226083000",
                "idTransaksi": "INQ-MBANK-6b2f1bd872b89",
                "checksum": "e53dcad6aa4663a898a8ea012cdcc4b95025f0d7"
            },
            "response_payload": {
                "status": "success",
                "message": "Inquiry Success",
                "rc": "00",
                "msg": "Inquiry Success",
                "nomorPembayaran": "13202600123",
                "idPelanggan": "13202600123",
                "idTagihan": "20261226000001",
                "totalNominal": "302750"
            },
            "created_at": "2026-12-26T01:43:52.000000Z",
            "updated_at": "2026-12-26T01:43:52.000000Z"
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
        "action": "inquiry",
        "outcome": null,
        "rc": null,
        "sort_by": "created_at",
        "sort_order": "desc"
    }
}
```

### Fallback Saat Tabel Belum Dimigrasi (200 OK)

```json
{
    "status": "success",
    "message": "Tabel log H2H belum dimigrasi.",
    "data": [],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 0,
        "last_page": 1,
        "from": null,
        "to": null
    }
}
```

### Response Error

**401 Unauthorized**
```json
{
    "status": "error",
    "message": "Token tidak valid atau sesi telah berakhir."
}
```

**403 Forbidden**
```json
{
    "status": "error",
    "message": "Anda tidak memiliki izin untuk melakukan aksi ini."
}
```

### Catatan Tambahan

> - Pencatatan log dilakukan secara non-blocking (`try/catch`) pada `H2hRequestLog::recordFromHttp()` sehingga kegagalan penulisan log tidak membatalkan transaksi bank utama.
> - Validasi `422` pada `H2hBankRequest::failedValidation()` ikut direkam dengan `outcome: "validation_error"` agar penolakan format dari MAJA/BTNS mudah ditelusuri.
