# TagihanApprovalController

> **Modul**: SIKEU (Keuangan)  
> **Base URL**: `/api/v1/sikeu`  
> **Autentikasi**: Bearer Token (Sanctum) — Role Pimpinan / Kabag Keuangan  
> **Dibuat**: 2026-08-05  
> **Diperbarui**: 2026-12-14 (pemeriksaan permission pada antrean dan aksi persetujuan)

Setiap endpoint memeriksa permission secara langsung, bukan hanya menu. `GET /approvals` memerlukan `sikeu.approval.read`; persetujuan/penolakan tagihan memerlukan `sikeu.approval.approve` / `sikeu.approval.reject`; persetujuan/penolakan dispensasi memerlukan permission dispensasi terkait atau permission approval yang sesuai. Akses tanpa izin mengembalikan `403 Forbidden`.

## Daftar Endpoint

| Method | Endpoint | Fungsi | Auth |
|---|---|---|---|
| GET | `/api/v1/sikeu/approvals` | List antrean persetujuan tagihan & dispensasi | ✅ Pimpinan |
| POST | `/api/v1/sikeu/approvals/tagihan/{id}/approve` | Setujui penerbitan tagihan khusus | ✅ Pimpinan |
| POST | `/api/v1/sikeu/approvals/tagihan/{id}/reject` | Tolak penerbitan tagihan khusus | ✅ Pimpinan |
| POST | `/api/v1/sikeu/approvals/dispensasi/{id}/approve` | Setujui pengajuan dispensasi | ✅ Pimpinan |
| POST | `/api/v1/sikeu/approvals/dispensasi/{id}/reject` | Tolak pengajuan dispensasi | ✅ Pimpinan |
