# SpmbCbtAdminController

> **Modul**: SPMB — Ujian CBT Seleksi<br>
> **Base URL**: `/api/spmb/cbt`<br>
> **Autentikasi**: Bearer Token (`auth:api`)<br>
> **Diperbarui**: 2026-12-18

Dokumentasi lengkap endpoint admin CBT (bank soal, ujian, rekap) ada di [SpmbCbtController.md](SpmbCbtController.md) dan [SpmbCbtBatchController.md](SpmbCbtBatchController.md). Berkas ini merangkum endpoint unggah gambar.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth / Permission |
|---|---|---|---|
| POST | `/api/spmb/cbt/gambar` | Unggah gambar soal/opsi (JPG/PNG/WebP, maks. 2 MB) | ✅ `spmb.cbt.manage` |

## [POST] /api/spmb/cbt/gambar

### Request Headers

| Header | Nilai |
|---|---|
| `Authorization` | `Bearer {token}` |
| `Accept` | `application/json` |
| `Content-Type` | `multipart/form-data` |

### Request Body

| Field | Type | Required | Deskripsi |
|---|---|---|---|
| `gambar` | file | ✅ | JPG, PNG, atau WebP, maksimal 2 MB (SVG ditolak) |

### Response

**201 Created**
```json
{ "status": "success", "message": "Gambar berhasil diunggah.", "data": { "path": "spmb/cbt/2026/12/3f2b8c1e.png", "url": "https://spmb-new.example.test/api/files/view?path=spmb/cbt/2026/12/3f2b8c1e.png&signature=..." } }
```
`path` dikirim kembali sebagai `gambar_path` pada soal/opsi/batch. Berkas disimpan privat; `url` berupa Signed URL sementara.

**401 Unauthorized**
```json
{ "status": "error", "message": "Unauthenticated." }
```

**403 Forbidden**
```json
{ "status": "error", "message": "This action is unauthorized." }
```

**422 Unprocessable Entity**
```json
{ "status": "error", "message": "Gambar harus berformat JPG, PNG, atau WebP.", "errors": { "gambar": ["Gambar harus berformat JPG, PNG, atau WebP."] } }
```
