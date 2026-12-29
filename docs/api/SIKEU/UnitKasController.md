# UnitKasController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum)  
> **Dibuat**: 2026-08-05  

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/master/unit-kas` | List unit kas & saldo saat ini | ✅ Bearer |
| POST | `/api/v1/sikeu/master/unit-kas` | Tambah unit kas baru | ✅ Admin |
| PUT | `/api/v1/sikeu/master/unit-kas/{id}` | Update unit kas | ✅ Admin |
| DELETE | `/api/v1/sikeu/master/unit-kas/{id}` | Hapus unit kas | ✅ Admin |
| POST | `/api/v1/sikeu/master/unit-kas/batch-delete` | Hapus banyak unit kas sekaligus (maks. 100 ID) | ✅ `sikeu.kas.manage` |

---

## POST `/api/v1/sikeu/master/unit-kas/batch-delete`

> Menghapus banyak unit kas sekaligus (maks. 100 ID). Memerlukan izin `sikeu.kas.manage` (atau Admin/Super Admin).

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
    "message": "2 Unit Kas berhasil dihapus.",
    "data": null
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
    "message": "Anda tidak memiliki izin menghapus unit kas."
}
```

**422 Unprocessable Entity**
```json
{
    "status": "error",
    "message": "Validasi penghapusan unit kas gagal.",
    "errors": {
        "ids": ["The ids field is required."]
    }
}
```

**500 Internal Server Error**
```json
{
    "status": "error",
    "message": "Gagal menghapus unit kas terpilih."
}
```

### Catatan

- Snapshot `getOriginal()` dicatat di `core_audit_logs` (`module=SIKEU`, `action=delete`).
