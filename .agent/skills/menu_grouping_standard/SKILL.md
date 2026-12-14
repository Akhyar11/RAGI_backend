---
name: menu-grouping-standard
description: Wajib dibaca saat menambah, memindah, atau mengubah menu sidebar SIAKAD (seeder menu, kolom section, kelompok Mahasiswa/Dosen/OBE/Akademik/Lainnya).
---

# Standar Pengelompokan Menu SIAKAD

Struktur sidebar tiga tingkat: **Kelompok** (`section`, tidak bisa diklik) → **Grup menu** (url `#...`) → **Sub menu** (halaman).

| Kelompok (`section`) | Berkas definisi | order_index grup |
|---|---|---|
| Mahasiswa | `database/seeders/IAM/menus/siakad/mahasiswa.php` | 10–19 |
| Dosen | `.../dosen.php` | 20–29 |
| OBE (urut sesuai alur kurikulum) | `.../obe.php` | 30–49 |
| Akademik (BAAK) | `.../akademik.php` | 50–79 |
| Lainnya | `.../akademik.php` | 90+ |

## Aturan
1. Menu SIAKAD baru **hanya** ditambahkan di berkas kelompok di atas, bukan langsung di `menu_definitions.php`, migrasi, atau insert manual.
2. Setiap grup/tautan tingkat atas WAJIB punya `section` dari tabel di atas dan `order_index` dalam rentangnya. Sub menu tidak punya `section`.
3. Nama grup harus unik se-SIAKAD (sidebar menyaring grup bernama sama).
4. Sub menu dipilih berdasarkan **siapa yang memakai**. Halaman yang dipakai dua peran dibuat sebagai dua baris, masing-masing di kelompoknya dengan `role_slugs` sendiri.
5. Memindahkan menu: isi `'dari' => '#grup_lama'` agar `SiakadMenuSeeder` memindahkan barisnya (ID tetap). Jangan hapus lalu buat ulang: mapping role dan plotting Admin OBE terikat pada ID.
6. Penerapan ke server: `php artisan db:seed --class="Database\Seeders\IAM\SiakadMenuSeeder" --force`. **Dilarang** menjalankan `MenuSeeder` di server (mengosongkan seluruh menu).
7. Pengelompokan tidak boleh mengubah hak akses; perubahan permission/role harus disebut terpisah.
8. Perbarui dan jalankan `tests/Feature/SiakadMenuSeederTest.php`.
