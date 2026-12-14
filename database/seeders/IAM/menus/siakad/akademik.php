<?php

// Menu SIAKAD kelompok Akademik (BAAK) dan Lainnya. 'section' = judul kelompok di sidebar (tidak bisa diklik);
// 'dari' = grup lama tempat baris menu berada, agar dipindahkan (bukan dibuat ulang) oleh SiakadMenuSeeder.
return [
    [
        'name' => 'Perkuliahan',
        'url' => '#perkuliahan_siakad',
        'icon' => 'FaCalendarCheck',
        'module' => 'siakad',
        'section' => 'Akademik',
        'order_index' => 50,
        'children' => [
            ['name' => 'Jadwal Perkuliahan', 'url' => '/siakad/perkuliahan/kelas', 'icon' => 'FaCalendarCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.kelas.read', 'order_index' => 1],
            ['name' => 'Kartu Ujian UTS/UAS', 'url' => '/siakad/kartu-ujian', 'icon' => 'FaFileCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.krs.read', 'order_index' => 2],
            ['name' => 'KRS Mahasiswa', 'url' => '/siakad/krs', 'icon' => 'FaClipboardCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.krs.read', 'role_slugs' => ['admin_siakad'], 'order_index' => 3],
            ['name' => 'Paket KRS', 'url' => '/siakad/obe/krs/paket', 'icon' => 'FaBoxes', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'dari' => '#krs_obe', 'order_index' => 4],
            ['name' => 'Monitoring KRS Mahasiswa', 'url' => '/siakad/obe/krs/monitoring', 'icon' => 'FaChartBar', 'module' => 'siakad', 'permission_slug' => 'siakad.kurikulum.read', 'dari' => '#krs_obe', 'order_index' => 5],
            ['name' => 'Pengesahan KHS', 'url' => '/siakad/khs', 'icon' => 'FaFileCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.nilai.manage', 'dari' => '#status_siakad', 'order_index' => 6],
        ],
    ],
    [
        'name' => 'Data Mahasiswa',
        'url' => '#civitas_siakad',
        'icon' => 'FaUsers',
        'module' => 'siakad',
        'section' => 'Akademik',
        'order_index' => 51,
        'children' => [
            ['name' => 'Mahasiswa & Plotting PA', 'url' => '/siakad/civitas/mahasiswa', 'icon' => 'FaUserGraduate', 'module' => 'siakad', 'permission_slug' => 'siakad.mahasiswa.read', 'order_index' => 1],
            ['name' => 'Biodata Mahasiswa', 'url' => '/siakad/civitas/biodata', 'icon' => 'FaUser', 'module' => 'siakad', 'permission_slug' => 'siakad.mahasiswa.read', 'order_index' => 2],
            ['name' => 'Penerima Beasiswa', 'url' => '/siakad/civitas/beasiswa', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.beasiswa.manage', 'order_index' => 3],
            ['name' => 'Konversi Mahasiswa Transfer', 'url' => '/siakad/civitas/konversi', 'icon' => 'FaExchangeAlt', 'module' => 'siakad', 'permission_slug' => 'siakad.konversi.manage', 'order_index' => 4],
            ['name' => 'Cuti Mahasiswa', 'url' => '/siakad/cuti', 'icon' => 'FaHourglassHalf', 'module' => 'siakad', 'permission_slug' => 'siakad.mahasiswa.read', 'dari' => '#status_siakad', 'order_index' => 5],
            ['name' => 'Pindah Program Studi', 'url' => '/siakad/pindah-prodi', 'icon' => 'FaExchangeAlt', 'module' => 'siakad', 'permission_slug' => 'siakad.mahasiswa.manage', 'dari' => '#status_siakad', 'order_index' => 6],
            ['name' => 'Kelulusan & Yudisium', 'url' => '/siakad/kelulusan', 'icon' => 'FaStamp', 'module' => 'siakad', 'permission_slug' => 'siakad.mahasiswa.manage', 'dari' => '#status_siakad', 'order_index' => 7],
        ],
    ],
    [
        'name' => 'PKL & Tugas Akhir',
        'url' => '#pkl_siakad',
        'icon' => 'FaBriefcase',
        'module' => 'siakad',
        'section' => 'Akademik',
        'order_index' => 52,
        'children' => [
            ['name' => 'Daftar PKL & Magang', 'url' => '/siakad/pkl', 'icon' => 'FaBriefcase', 'module' => 'siakad', 'permission_slug' => 'siakad.pkl.read', 'order_index' => 1],
            ['name' => 'Pendaftaran PKL Baru', 'url' => '/siakad/pkl/daftar', 'icon' => 'FaClipboardCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.pkl.create', 'order_index' => 2],
            ['name' => 'Direktori Tugas Akhir', 'url' => '/siakad/tugas-akhir', 'icon' => 'FaGraduationCap', 'module' => 'siakad', 'permission_slug' => 'siakad.ta.read', 'dari' => '#ta_siakad', 'order_index' => 3],
            ['name' => 'Pengajuan Proposal Judul', 'url' => '/siakad/tugas-akhir/pengajuan', 'icon' => 'FaFileSignature', 'module' => 'siakad', 'permission_slug' => 'siakad.ta.create', 'dari' => '#ta_siakad', 'order_index' => 4],
        ],
    ],
    [
        'name' => 'Master Akademik',
        'url' => '#master_siakad',
        'icon' => 'FaDatabase',
        'module' => 'siakad',
        'section' => 'Akademik',
        'order_index' => 53,
        'children' => [
            ['name' => 'Tahun Akademik', 'url' => '/siakad/master/tahun-akademik', 'icon' => 'FaCalendarCheck', 'module' => 'siakad', 'permission_slug' => 'siakad.master.manage', 'order_index' => 1],
            ['name' => 'Fakultas & Prodi', 'url' => '/siakad/master/fakultas', 'icon' => 'FaBuilding', 'module' => 'siakad', 'permission_slug' => 'siakad.master.manage', 'order_index' => 2],
            ['name' => 'Skala Nilai', 'url' => '/siakad/master/skala-nilai', 'icon' => 'FaAward', 'module' => 'siakad', 'permission_slug' => 'siakad.master.manage', 'order_index' => 3],
            ['name' => 'Master Referensi', 'url' => '/siakad/master/referensi', 'icon' => 'FaDatabase', 'module' => 'siakad', 'permission_slug' => 'siakad.master.manage', 'order_index' => 4],
            ['name' => 'Master Tipe Referensi', 'url' => '/siakad/master/tipe-referensi', 'icon' => 'FaTags', 'module' => 'siakad', 'permission_slug' => 'siakad.master.manage', 'order_index' => 5],
            ['name' => 'Direktori Dosen Pengajar', 'url' => '/siakad/civitas/dosen', 'icon' => 'FaChalkboardTeacher', 'module' => 'siakad', 'permission_slug' => 'siakad.dosen.manage', 'dari' => '#civitas_siakad', 'order_index' => 6],
        ],
    ],
    [
        'name' => 'Informasi',
        'url' => '#status_siakad',
        'icon' => 'FaInfoCircle',
        'module' => 'siakad',
        'section' => 'Lainnya',
        'order_index' => 90,
        'children' => [
            ['name' => 'Dashboard', 'url' => '/siakad', 'icon' => 'FaGraduationCap', 'module' => 'siakad', 'permission_slug' => 'siakad.dashboard.read', 'dari' => '#dashboard_siakad', 'role_slugs' => ['admin_siakad'], 'order_index' => 1],
            ['name' => 'Monitoring Eksekutif', 'url' => '/siakad/eksekutif', 'icon' => 'FaChartBar', 'module' => 'siakad', 'permission_slug' => 'siakad.dashboard.read', 'order_index' => 2],
        ],
    ],
    ['name' => 'Panduan & Alur SIAKAD', 'url' => '/siakad/panduan', 'icon' => 'FaBookOpen', 'module' => 'siakad', 'permission_slug' => 'siakad.dashboard.read', 'order_index' => 91, 'section' => 'Lainnya'],
];
