<?php

// Menu SIAKAD kelompok Dosen. 'section' = judul kelompok di sidebar (tidak bisa diklik);
// 'dari' = grup lama tempat baris menu berada, agar dipindahkan (bukan dibuat ulang) oleh SiakadMenuSeeder.
return [
    [
        'name' => 'Pengajaran',
        'url' => '#dashboard_siakad',
        'icon' => 'FaChalkboardTeacher',
        'module' => 'siakad',
        'section' => 'Dosen',
        'order_index' => 20,
        'children' => [
            ['name' => 'Dashboard', 'url' => '/siakad', 'icon' => 'FaGraduationCap', 'module' => 'siakad', 'permission_slug' => 'siakad.dashboard.read', 'role_slugs' => ['dosen'], 'order_index' => 1],
            ['name' => 'RPS Saya', 'url' => '/siakad/dosen/rps', 'icon' => 'FaFileSignature', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'role_slugs' => ['dosen'], 'order_index' => 2],
            ['name' => 'Jadwal Mengajar', 'url' => '/siakad/perkuliahan/kelas', 'icon' => 'FaCalendarCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.kelas.read', 'role_slugs' => ['dosen'], 'order_index' => 3],
            ['name' => 'Input Nilai', 'url' => '/siakad/dosen/nilai', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.nilai.read', 'role_slugs' => ['dosen'], 'order_index' => 4],
        ],
    ],
];
