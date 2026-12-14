<?php

// Menu SIAKAD kelompok OBE (diurutkan mengikuti alur penyusunan kurikulum). 'section' = judul kelompok di sidebar (tidak bisa diklik);
// 'dari' = grup lama tempat baris menu berada, agar dipindahkan (bukan dibuat ulang) oleh SiakadMenuSeeder.
return [
    [
        'name' => 'Data Dasar',
        'url' => '#obe_siakad',
        'icon' => 'FaDatabase',
        'module' => 'siakad',
        'section' => 'OBE',
        'order_index' => 30,
        'children' => [
            ['name' => 'Tahun Kurikulum', 'url' => '/siakad/obe/tahun-kurikulum', 'icon' => 'FaCalendarCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 1],
            ['name' => 'Jenis CPL', 'url' => '/siakad/obe/jenis-cpl', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 2],
            ['name' => 'Rumpun Mata Kuliah', 'url' => '/siakad/obe/rumpun-mk', 'icon' => 'FaLayers', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 3],
            ['name' => 'Mata Kuliah', 'url' => '/siakad/obe/matakuliah', 'icon' => 'FaList', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 4],
            ['name' => 'Distribusi Mata Kuliah', 'url' => '/siakad/obe/distribusi-mk', 'icon' => 'FaThList', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 5],
            ['name' => 'Kelas', 'url' => '/siakad/obe/kelas', 'icon' => 'FaChalkboard', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 6],
            ['name' => 'Pemetaan Mahasiswa Kelas', 'url' => '/siakad/obe/pemetaan-mahasiswa-kelas', 'icon' => 'FaUserCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 7],
        ],
    ],
    [
        'name' => 'CPL & Profil Lulusan',
        'url' => '#skl_siakad',
        'icon' => 'FaAward',
        'module' => 'siakad',
        'section' => 'OBE',
        'order_index' => 31,
        'children' => [
            ['name' => 'Profil Lulusan (PL)', 'url' => '/siakad/obe/profil-lulusan', 'icon' => 'FaUserGraduate', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 1],
            ['name' => 'Profesi', 'url' => '/siakad/obe/profesi', 'icon' => 'FaBriefcase', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 2],
            ['name' => 'Perumusan CPL Prodi', 'url' => '/siakad/obe/cpl', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 3],
            ['name' => 'Pemetaan CPL-PL', 'url' => '/siakad/obe/pemetaan-cpl-pl', 'icon' => 'FaTh', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 4],
        ],
    ],
    [
        'name' => 'Bahan Kajian',
        'url' => '#bahan_kajian_siakad',
        'icon' => 'FaBookOpen',
        'module' => 'siakad',
        'section' => 'OBE',
        'order_index' => 32,
        'children' => [
            ['name' => 'Perumusan BK', 'url' => '/siakad/obe/bahan-kajian', 'icon' => 'FaBookOpen', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 1],
            ['name' => 'Pemetaan CPL-BK', 'url' => '/siakad/obe/pemetaan-cpl-bk', 'icon' => 'FaTh', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 2],
            ['name' => 'Pemetaan BK-MK', 'url' => '/siakad/obe/pemetaan-bk-mk', 'icon' => 'FaThList', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 3],
        ],
    ],
    [
        'name' => 'Mata Kuliah & CPMK',
        'url' => '#mata_kuliah_sks_siakad',
        'icon' => 'FaLayerGroup',
        'module' => 'siakad',
        'section' => 'OBE',
        'order_index' => 33,
        'children' => [
            ['name' => 'Pemetaan CPL-MK', 'url' => '/siakad/obe/pemetaan-cpl-mk', 'icon' => 'FaTh', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 1],
            ['name' => 'Pemetaan CPL-BK-MK', 'url' => '/siakad/obe/pemetaan-cpl-bk-mk', 'icon' => 'FaProjectDiagram', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 2],
            ['name' => 'Rumusan CPMK', 'url' => '/siakad/obe/rumusan-cpmk', 'icon' => 'FaListOl', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 3],
            ['name' => 'Pemetaan CPL-CPMK-MK', 'url' => '/siakad/obe/pemetaan-cpl-cpmk-mk', 'icon' => 'FaThList', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 4],
        ],
    ],
    [
        'name' => 'RPS & Penilaian',
        'url' => '#rps_siakad',
        'icon' => 'FaFileAlt',
        'module' => 'siakad',
        'section' => 'OBE',
        'order_index' => 34,
        'children' => [
            ['name' => 'Jenis Pembelajaran', 'url' => '/siakad/obe/rps/jenis-pembelajaran', 'icon' => 'FaGraduationCap', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 1],
            ['name' => 'Bentuk', 'url' => '/siakad/obe/rps/bentuk', 'icon' => 'FaShapes', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 2],
            ['name' => 'Metode', 'url' => '/siakad/obe/rps/metode', 'icon' => 'FaLightbulb', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 3],
            ['name' => 'Kriteria', 'url' => '/siakad/obe/rps/kriteria', 'icon' => 'FaCheckSquare', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 4],
            ['name' => 'Komponen', 'url' => '/siakad/obe/rps/komponen', 'icon' => 'FaCubes', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 5],
            ['name' => 'Kelola RPS', 'url' => '/siakad/obe/rps/kelola', 'icon' => 'FaFileContract', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'order_index' => 6],
            ['name' => 'Rubrik Penilaian', 'url' => '/siakad/obe/rubrik', 'icon' => 'FaCheckSquare', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'dari' => '#obe_siakad', 'order_index' => 7],
            ['name' => 'Pengaturan OBE', 'url' => '/siakad/obe/settings', 'icon' => 'FaSlidersH', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'dari' => '#settings_obe', 'order_index' => 8],
        ],
    ],
];
