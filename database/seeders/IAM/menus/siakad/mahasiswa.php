<?php

// Menu SIAKAD kelompok Mahasiswa. 'section' = judul kelompok di sidebar (tidak bisa diklik);
// 'dari' = grup lama tempat baris menu berada, agar dipindahkan (bukan dibuat ulang) oleh SiakadMenuSeeder.
return [
    [
        'name' => 'Akademik',
        'url' => '#akademik_mahasiswa',
        'icon' => 'FaGraduationCap',
        'module' => 'siakad',
        'section' => 'Mahasiswa',
        'order_index' => 10,
        'children' => [
            ['name' => 'Dashboard', 'url' => '/siakad', 'icon' => 'FaGraduationCap', 'module' => 'siakad', 'permission_slug' => 'siakad.dashboard.read', 'role_slugs' => ['mahasiswa'], 'order_index' => 1],
            ['name' => 'Biodata Mahasiswa', 'url' => '/siakad/profil', 'icon' => 'FaUser', 'module' => 'siakad', 'role_slugs' => ['mahasiswa'], 'order_index' => 2],
            ['name' => 'Jadwal Perkuliahan', 'url' => '/siakad/perkuliahan/kelas', 'icon' => 'FaCalendarCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.kelas.read', 'role_slugs' => ['mahasiswa'], 'order_index' => 3],
            ['name' => 'Kartu Rencana Studi', 'url' => '/siakad/krs', 'icon' => 'FaClipboardCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.krs.read', 'role_slugs' => ['mahasiswa', 'admin_siakad'], 'order_index' => 4],
            ['name' => 'Kartu Hasil Studi', 'url' => '/siakad/nilai', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.nilai.read', 'role_slugs' => ['mahasiswa'], 'order_index' => 5],
            ['name' => 'Rencana Pembelajaran Semester', 'url' => '/siakad/rps', 'icon' => 'FaFileSignature', 'module' => 'siakad', 'role_slugs' => ['mahasiswa'], 'order_index' => 6],
            ['name' => 'Pengajuan Konversi Nilai', 'url' => '/siakad/konversi', 'icon' => 'FaExchangeAlt', 'module' => 'siakad', 'role_slugs' => ['mahasiswa'], 'dari' => '#status_siakad', 'order_index' => 7],
        ],
        'role_slugs' => ['mahasiswa'],
    ],
];
