<?php

namespace Database\Seeders\Siakad;

use App\Models\Siakad\ProgramKhusus;
use Illuminate\Database\Seeder;

class ProgramKhususSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['kode' => 'RPL', 'nama' => 'Rekognisi Pembelajaran Lampau (RPL)', 'is_active' => false],
            ['kode' => 'RPL_PEROLEHAN', 'nama' => 'RPL Perolehan SKS (Pengalaman Kerja)', 'is_active' => true],
            ['kode' => 'RPL_TRANSFER', 'nama' => 'RPL Transfer SKS (Sudah lulus)', 'is_active' => true],
            ['kode' => 'K2', 'nama' => 'Program Khusus K2', 'is_active' => true],
            ['kode' => 'K3', 'nama' => 'Program Khusus K3', 'is_active' => true],
            ['kode' => 'PINDAHAN', 'nama' => 'Pindahan (Belum lulus)', 'is_active' => true],
            ['kode' => 'PETANG', 'nama' => 'Petang (Angkatan<=2023)', 'is_active' => true],
            ['kode' => 'VHS', 'nama' => 'VHS (Angkatan<=2023)', 'is_active' => true],
        ];

        foreach ($items as $item) {
            ProgramKhusus::updateOrCreate(
                ['kode' => $item['kode']],
                ['nama' => $item['nama'], 'is_active' => $item['is_active']]
            );
        }
    }
}
