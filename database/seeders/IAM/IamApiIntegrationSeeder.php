<?php

namespace Database\Seeders\IAM;

use App\Models\IamApiIntegration;
use Illuminate\Database\Seeder;

class IamApiIntegrationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $integrations = [
            [
                'key' => 'siakad_program_studi',
                'name' => 'Migrasi Program Studi SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Migrasi program studi dari PDDIKTI Neo Feeder atau Custom API ke master SIAKAD.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetProdi',
                        'count_action' => 'GetCountProdi',
                        'count_action_note' => 'GetCountProdi diverifikasi live pada Neo Feeder kampus dan dipakai untuk total/progress; sync berjalan di queue worker per batch 500 dan menyimpan tiap batch sebelum batch berikutnya.',
                        'connection_managed' => true,
                        'target_entity' => 'program_studi',
                        'fields' => [
                            'id_prodi' => 'UUID program studi PDDIKTI; disimpan pada source_id dan id_feeder.',
                            'kode_program_studi' => 'Kode program studi PDDIKTI.',
                            'nama_program_studi' => 'Nama program studi.',
                            'nama_jenjang_pendidikan' => 'Kode jenjang; harus tersedia pada master referensi SIAKAD.',
                            'status' => 'Status program studi; A berarti aktif.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'array',
                    'description' => 'Daftar program studi dari sistem sumber. ID sumber hanya untuk rekonsiliasi dan tidak digunakan sebagai ID siakad_program_studi.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'source_id' => ['type' => ['string', 'integer'], 'description' => 'ID stabil program studi pada sistem sumber, disimpan sebagai referensi rekonsiliasi eksternal.'],
                            'kode_prodi' => ['type' => 'string', 'description' => 'Kode program studi lokal; dipetakan ke siakad_program_studi.kode_prodi dan harus unik. Pada sumber PDDIKTI, dua UUID Feeder dengan kode sama dibedakan menjadi {kode}-{8 karakter UUID}; kode resmi tetap di kode_prodi_dikti.'],
                            'kode_prodi_dikti' => ['type' => ['string', 'null'], 'description' => 'Kode program studi PDDIKTI bila tersedia.'],
                            'nama' => ['type' => 'string', 'description' => 'Nama resmi program studi.'],
                            'jenjang' => ['type' => 'string', 'description' => 'Kode jenjang yang harus cocok dengan master referensi SIAKAD jenjang_prodi.'],
                            'akreditasi' => ['type' => ['string', 'null'], 'description' => 'Kode akreditasi yang harus cocok dengan master referensi SIAKAD akreditasi_prodi.'],
                            'is_active' => ['type' => 'boolean', 'description' => 'Status aktif program studi pada sistem sumber.'],
                            'fakultas' => ['type' => ['string', 'null'], 'description' => 'Nama/kode fakultas sumber bila kelak tersedia; sumber lama saat ini tidak memiliki data fakultas. Jangan menebak fakultas.'],
                        ],
                        'required' => ['source_id', 'kode_prodi', 'nama', 'jenjang', 'is_active'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'sikeu_transaksi_kas',
                'name' => 'Migrasi Transaksi Kas & Jurnal SIKEU',
                'module' => 'sikeu',
                'http_method' => 'GET',
                'description' => 'Sumber data transaksi kas masuk/keluar dari sistem keuangan legacy untuk dikonversi menjadi Jurnal Akuntansi berimbang (Double-Entry) dan dipetakan ke COA aktif RAG.',
                'expected_schema' => [
                    'type' => 'array',
                    'description' => 'Daftar transaksi kas dari sistem keuangan legacy. Kode perkiraan wajib terpetakan pada sikeu_mig_akun_mapping.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'no_tran' => ['type' => ['string', 'integer'], 'description' => 'Nomor transaksi kas unik dari sistem legacy.'],
                            'tgl_tran' => ['type' => 'string', 'description' => 'Tanggal transaksi kas (YYYY-MM-DD).'],
                            'kd_perkiraan' => ['type' => 'string', 'description' => 'Kode perkiraan akun lawan legacy yang dipetakan ke COA RAG.'],
                            'jenis' => ['type' => 'integer', 'description' => 'Arah kas: 1 untuk Kas Masuk (Debet Kas), 2 untuk Kas Keluar (Kredit Kas).'],
                            'jumlah' => ['type' => 'number', 'description' => 'Nominal transaksi kas (harus > 0).'],
                            'keterangan' => ['type' => ['string', 'null'], 'description' => 'Uraian atau deskripsi transaksi kas.'],
                        ],
                        'required' => ['no_tran', 'tgl_tran', 'kd_perkiraan', 'jumlah'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'sikeu_transaksi_pembayaran',
                'name' => 'Migrasi Pembayaran Mahasiswa SIKEU',
                'module' => 'sikeu',
                'http_method' => 'GET',
                'description' => 'Sumber data transaksi pembayaran kuliah mahasiswa dari sistem legacy untuk dicatat sebagai tagihan lunas dan riwayat pembayaran resmi mahasiswa di SIKEU RAG.',
                'expected_schema' => [
                    'type' => 'array',
                    'description' => 'Daftar transaksi pembayaran mahasiswa dari sistem legacy. NIM harus terdaftar pada siakad_mahasiswa.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'no_tran' => ['type' => ['string', 'integer'], 'description' => 'Nomor transaksi pembayaran unik dari sistem legacy.'],
                            'nim' => ['type' => 'string', 'description' => 'Nomor Induk Mahasiswa (NIM) pembayar.'],
                            'tgl_tran' => ['type' => 'string', 'description' => 'Tanggal pembayaran (YYYY-MM-DD).'],
                            'jumlah' => ['type' => 'number', 'description' => 'Nominal pembayaran dalam Rupiah (harus > 0).'],
                            'metode_bayar' => ['type' => ['string', 'null'], 'description' => 'Kanal / metode pembayaran (misal: TRANSFER_BANK, TUNAI, MIDTRANS).'],
                            'keterangan' => ['type' => ['string', 'null'], 'description' => 'Catatan transaksi pembayaran.'],
                        ],
                        'required' => ['no_tran', 'nim', 'tgl_tran', 'jumlah'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_mahasiswa',
                'name' => 'Sinkronisasi Data Mahasiswa SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Sinkronisasi mahasiswa dari PDDIKTI Neo Feeder atau API SIAKAD legacy ke siakad_mahasiswa. Data akademik PDDIKTI mempertahankan NIM sumber; mode PDDIKTI juga membuat akun SSO (username = NIM, role mahasiswa) untuk mahasiswa yang belum punya akun, dengan kata sandi bawaan dari SSO_DEFAULT_MAHASISWA_PASSWORD.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'count_action' => 'GetCountMahasiswa',
                        'action' => 'GetListMahasiswa',
                        'biodata_count_action' => 'GetCountBiodataMahasiswa',
                        'detail_action' => 'GetBiodataMahasiswa',
                        'connection_managed' => true,
                        'target_entity' => 'mahasiswa',
                        'fields' => [
                            'id_mahasiswa' => 'UUID mahasiswa Feeder; disimpan pada id_feeder_biodata dan dipakai sebagai identitas sumber.',
                            'id_registrasi_mahasiswa' => 'UUID riwayat registrasi; disimpan pada id_feeder_riwayat.',
                            'nim' => 'NIM sumber; dipertahankan persis dan tidak dibuat ulang dengan prefix_nim.',
                            'id_prodi' => 'UUID prodi PDDIKTI; wajib cocok dengan siakad_program_studi.id_feeder.',
                            'id_periode' => 'Periode masuk Neo Feeder; hanya periode YYYY-S yang dapat dikonversi ke tahun angkatan.',
                            'id_status_mahasiswa' => 'Kode status mahasiswa dari GetListMahasiswa; kode resmi PDDIKTI disimpan langsung dan kode legacy dikenali lewat label.',
                            'nama_status_mahasiswa' => 'Label status PDDIKTI; label terminal legacy dipetakan ke Non-Aktif.',
                        ],
                    ],
                    'custom_api' => [
                        'source' => 'SIAKAD legacy',
                        'target_entity' => 'mahasiswa',
                        'connection_managed' => false,
                        'preserve_connection_settings' => true,
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Sumber legacy menggunakan respons paginasi; PDDIKTI menghitung total dengan GetCountMahasiswa dan GetCountBiodataMahasiswa, lalu membaca GetListMahasiswa dan GetBiodataMahasiswa per batch 500.',
                    'properties' => [
                        'status' => ['type' => 'boolean'],
                        'message' => ['type' => 'string'],
                        'pagination' => [
                            'type' => 'object',
                            'properties' => [
                                'total_records' => ['type' => 'integer'],
                                'total_pages' => ['type' => 'integer'],
                                'current_page' => ['type' => 'integer'],
                                'limit' => ['type' => 'integer'],
                                'has_next' => ['type' => 'boolean'],
                                'has_prev' => ['type' => 'boolean'],
                            ],
                        ],
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'identitas' => ['type' => 'object', 'description' => 'NIM, nama, NIK, NISN, TTL, jenis kelamin, agama.'],
                                    'akademik' => ['type' => 'object', 'description' => 'Angkatan, prodi_id (xid_sms sumber), program_studi, jenjang, kelas, status_mahasiswa, tanggal_masuk, jenis pendaftaran.'],
                                    'kontak' => ['type' => 'object'],
                                    'alamat' => ['type' => 'object'],
                                    'orang_tua_wali' => ['type' => 'object'],
                                ],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_dosen',
                'name' => 'Sinkronisasi Data Dosen SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Sinkronisasi master dosen dari PDDIKTI Neo Feeder melalui GetListDosen. Proses menggunakan NIDN sebagai pencocokan utama dan dapat menyelaraskan data pegawai SIMPEG serta akun SSO dosen aktif.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListDosen',
                        'count_action' => 'GetCountDosen',
                        'connection_managed' => true,
                        'target_entity' => 'dosen',
                        'fields' => [
                            'id_dosen' => 'UUID master dosen PDDIKTI; disimpan pada siakad_dosen.id_feeder dan dipakai sebagai idempotency fallback hanya bila NIDN dan NUPTK tidak tersedia.',
                            'nidn' => 'Kunci pencocokan pertama dosen lokal; konflik tidak boleh diselesaikan hanya berdasarkan nama.',
                            'nuptk' => 'Kunci pencocokan fallback bila NIDN tidak tersedia.',
                            'nip' => 'NIP sumber; NIP lokal yang sudah terisi dipertahankan.',
                            'nama_dosen' => 'Nama dosen resmi pada PDDIKTI.',
                            'nama_status_aktif' => 'Status akademik dosen di PDDIKTI; bukan pengganti status kepegawaian SIMPEG.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons Neo Feeder dari GetListDosen; sinkronisasi menggunakan pagination dengan batas batch.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                        'error_desc' => ['type' => ['string', 'null']],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_tahun_akademik',
                'name' => 'Sinkronisasi Semester Neo Feeder SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik semester dari Neo Feeder dan menyimpan ID Feeder pada Tahun Akademik lokal dengan kode periode yang sama persis.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetSemester',
                        'connection_managed' => true,
                        'target_entity' => 'tahun_akademik',
                        'fields' => [
                            'id_semester' => 'ID semester Neo Feeder; hanya dipetakan ke siakad_tahun_akademik.id_feeder jika sama persis dengan kode lokal.',
                            'id_tahun_ajaran' => 'Tahun ajaran pada data semester Feeder; tidak mengubah rentang tahun lokal.',
                            'nama_semester' => 'Nama semester Feeder untuk keperluan informasi/log.',
                            'semester' => 'Nomor semester Feeder untuk informasi/log.',
                            'a_periode_aktif' => 'Status periode aktif Feeder; tidak menimpa status aktif lokal.',
                            'tanggal_mulai' => 'Tanggal mulai Feeder; tidak menimpa kalender lokal.',
                            'tanggal_selesai' => 'Tanggal selesai Feeder; tidak menimpa kalender lokal.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Daftar semester Neo Feeder. Kode id_semester harus cocok persis dengan kode Tahun Akademik lokal.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_kelas',
                'required_permission' => 'siakad.feeder.manage',
                'sync_handler' => 'syncKelas',
                'name' => 'Sinkronisasi Kelas Perkuliahan SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik kelas kuliah, jadwal (hari, jam, ruang), serta dosen pengajar dari SIAKAD Legacy (Custom API /api/v1/siakad/kelas) maupun Neo Feeder PDDIKTI.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'SIAKAD Legacy (siakaddb via Migrator API)',
                        'endpoint' => '/api/v1/siakad/kelas',
                        'connection_managed' => false,
                        'target_entity' => 'kelas',
                        'fields' => [
                            'source_id' => 'ID kelas kuliah stabil (wsia_kelas_kuliah.xid_kls).',
                            'id_semester' => 'Kode semester (mis. 20251, 20261).',
                            'kode_prodi' => 'Kode program studi (mis. 58302).',
                            'kode_mk' => 'Kode mata kuliah.',
                            'nama_kelas' => 'Nama rombel/kelas (mis. 24A, 23C).',
                            'jadwal.hari' => 'Hari kuliah terstandarisasi (senin..minggu).',
                            'jadwal.jam_mulai' => 'Jam mulai (HH:MM:SS).',
                            'jadwal.jam_selesai' => 'Jam selesai (HH:MM:SS).',
                            'jadwal.ruang' => 'Nama ruang kelas/lab.',
                            'dosen_pengajar' => 'Daftar dosen pengajar (nidn, nama_dosen, sks_substansi_total, rencana_minggu_pertemuan).',
                        ],
                    ],
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListKelasKuliah',
                        'assignment_action' => 'GetDosenPengajarKelasKuliah',
                        'count_action' => 'GetCountKelasKuliahWs',
                        'count_action_note' => 'Didokumentasikan pada User Guide Neo Feeder 2.0, tetapi request live timeout; sync memakai paging GetListKelasKuliah sampai batch terakhir.',
                        'connection_managed' => true,
                        'target_entity' => 'kelas',
                        'fields' => [
                            'id_kelas_kuliah' => 'ID stabil kelas kuliah Feeder; hanya dipakai sementara selama sync untuk memetakan dosen pengajar ke rombel/mata kuliah. Tidak disimpan ke siakad_jadwal_kelas.',
                            'id_prodi' => 'UUID prodi Feeder; harus cocok dengan siakad_program_studi.id_feeder.',
                            'id_semester' => 'Kode semester Feeder; harus cocok dengan siakad_tahun_akademik.id_feeder.',
                            'id_matkul' => 'UUID mata kuliah Feeder; harus cocok dengan siakad_mata_kuliah.id_feeder.',
                            'nama_kelas_kuliah' => 'Label kelas bebas (mis. 26A atau B); angkatan diturunkan dari awalan tahun dua digit bila ada, selain itu null. Master Kelas dideduplikasi per prodi, nama, dan angkatan.',
                            'sks' => 'Bobot mata kuliah sumber; referensi SKS lokal tetap berasal dari master mata kuliah.',
                            'id_dosen' => 'Pada data kelas ringkas tidak dipakai; assignment pengajar dibaca melalui GetDosenPengajarKelasKuliah dan dicocokkan ke siakad_dosen.id_feeder.',
                            'jumlah_mahasiswa' => 'Tidak diimpor; peserta/mahasiswa berada di luar cakupan sinkronisasi ini.',
                            'assignment.id_kelas_kuliah' => 'Menghubungkan assignment dosen ke kelas Feeder yang telah diimpor.',
                            'assignment.id_dosen' => 'UUID dosen; wajib cocok dengan siakad_dosen.id_feeder.',
                            'assignment.id_registrasi_dosen' => 'UUID registrasi/penugasan dosen; opsional, tidak dicocokkan ke siakad_dosen_penugasan, disimpan sebagai registrasi_ids pada dosen_anggota_details.',
                            'assignment.sks_substansi_total' => 'Beban SKS dosen pada kelas; disimpan sebagai detail anggota distribusi.',
                            'assignment.id_aktivitas_mengajar' => 'ID aktivitas mengajar sumber; tidak digunakan untuk menebak koordinator OBE.',
                            'assignment.rencana_minggu_pertemuan' => 'Rencana minggu pertemuan dari Feeder; belum disalin ke distribusi karena field target tidak tersedia.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'GetListKelasKuliah dan GetDosenPengajarKelasKuliah dibaca per batch 500 sampai batch terakhir; GetCountKelasKuliahWs tercatat di manual tetapi timeout pada koneksi live. Kelas Feeder hanya membentuk siakad_master_kelas (rombel); siakad_jadwal_kelas adalah tabel penjadwalan dan tidak diisi. Assignment pengajar digabung ke siakad_distribusi_mengajar dengan dosen koordinator tetap manual.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id_kelas_kuliah' => ['type' => 'string'],
                                    'id_prodi' => ['type' => 'string'],
                                    'id_semester' => ['type' => 'string'],
                                    'id_matkul' => ['type' => 'string'],
                                    'nama_kelas_kuliah' => ['type' => 'string'],
                                    'sks' => ['type' => ['number', 'null']],
                                    'id_dosen' => ['type' => ['string', 'null']],
                                    'nama_dosen' => ['type' => ['string', 'null']],
                                    'jumlah_mahasiswa' => ['type' => ['number', 'null']],
                                ],
                                'required' => ['id_kelas_kuliah', 'id_prodi', 'id_semester', 'id_matkul', 'nama_kelas_kuliah'],
                            ],
                        ],
                        'error_code' => ['type' => 'integer'],
                        'error_desc' => ['type' => ['string', 'null']],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_krs',
                'required_permission' => 'siakad.feeder.manage',
                'sync_handler' => 'syncKrs',
                'name' => 'Sinkronisasi KRS Mahasiswa SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik KRS mahasiswa (mahasiswa x periode x mata kuliah & kelas kuliah konkret bila tersedia) dari SIAKAD Legacy (Custom API /api/v1/siakad/krs) maupun Neo Feeder PDDIKTI.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'SIAKAD Legacy (siakaddb via Migrator API)',
                        'endpoint' => '/api/v1/siakad/krs',
                        'connection_managed' => false,
                        'target_entity' => 'krs',
                        'fields' => [
                            'id_nilai' => 'ID record pengambilan mata kuliah.',
                            'nim' => 'NIM mahasiswa.',
                            'id_semester' => 'Kode semester.',
                            'kelas_source_id' => 'ID kelas kuliah sumber untuk menghubungkan ke siakad_jadwal_kelas.',
                            'kode_mk' => 'Kode mata kuliah.',
                            'nama_kelas' => 'Label rombel mahasiswa.',
                        ],
                    ],
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetKRSMahasiswa',
                        'count_action' => 'GetCountKRSMahasiswa',
                        'count_action_note' => 'GetCountKRSMahasiswa tercatat di manual tetapi timeout pada Neo Feeder kampus (diverifikasi live 2026-11-25, juga dengan filter id_periode), sehingga total tidak dipakai: sync berjalan di queue worker, membaca per periode (filter id_periode, urutan majemuk unik, batch 500) dan progres indeterminate pada jumlah baris dengan posisi periode pada pesan. Referensi ukuran: GetCountPesertaKelasKuliah = 286.780.',
                        'connection_managed' => true,
                        'target_entity' => 'krs',
                        'fields' => [
                            'id_registrasi_mahasiswa' => 'UUID registrasi mahasiswa; harus cocok dengan siakad_mahasiswa.id_feeder_riwayat.',
                            'id_periode' => 'ID periode/semester; harus cocok dengan siakad_tahun_akademik.id_feeder. Satu KRS lokal per mahasiswa per tahun akademik.',
                            'id_matkul' => 'UUID mata kuliah; harus cocok dengan siakad_mata_kuliah.id_feeder. Satu detail per mata kuliah pada satu KRS.',
                            'id_prodi' => 'UUID program studi; dipakai mencari rombel (siakad_master_kelas).',
                            'nama_kelas_kuliah' => 'Label rombel; dicocokkan ke siakad_master_kelas (prodi + label + angkatan dari awalan tahun) dan hanya dicari, tidak dibuat. Tidak ditemukan/ambigu: master_kelas_id NULL.',
                            'id_kelas' => 'UUID kelas kuliah Feeder; tidak disimpan (siakad_jadwal_kelas tidak diisi).',
                            'sks_mata_kuliah' => 'Tidak disimpan; total_sks_diambil dihitung dari total_sks mata kuliah lokal.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons Neo Feeder dari GetKRSMahasiswa.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_nilai',
                'required_permission' => 'siakad.feeder.manage',
                'sync_handler' => 'syncNilai',
                'name' => 'Sinkronisasi Nilai Mahasiswa SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik nilai akhir & komponen nilai mahasiswa (harian, UTS, UAS, angka, huruf, indeks) dan menghitung ulang KHS dari SIAKAD Legacy (Custom API /api/v1/siakad/nilai) maupun Neo Feeder PDDIKTI.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'SIAKAD Legacy (siakaddb via Migrator API)',
                        'endpoint' => '/api/v1/siakad/nilai',
                        'connection_managed' => false,
                        'target_entity' => 'nilai',
                        'fields' => [
                            'nim' => 'NIM mahasiswa.',
                            'id_semester' => 'Kode semester.',
                            'kelas_source_id' => 'ID kelas kuliah sumber.',
                            'kode_mk' => 'Kode mata kuliah.',
                            'nilai_harian' => 'Komponen nilai harian/absen/tugas.',
                            'nilai_uts' => 'Nilai UTS.',
                            'nilai_uas' => 'Nilai UAS.',
                            'nilai_akhir' => 'Nilai angka akhir (0-100).',
                            'nilai_huruf' => 'Nilai huruf (A/B/C/D/E).',
                            'bobot_mutu' => 'Indeks mutu (0-4).',
                        ],
                    ],
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetDetailNilaiPerkuliahanKelas',
                        'count_action' => 'GetCountDetailNilaiPerkuliahanKelas',
                        'count_action_note' => 'GetCountDetailNilaiPerkuliahanKelas timeout pada Neo Feeder kampus (diverifikasi live 2026-11-30), sehingga total tidak dipakai: sync berjalan di queue worker, membaca per periode (filter id_semester, urutan majemuk unik, batch 500) dan progres indeterminate pada jumlah baris; fase perhitungan ulang KHS berprogres determinate.',
                        'connection_managed' => true,
                        'target_entity' => 'nilai',
                        'fields' => [
                            'id_registrasi_mahasiswa' => 'UUID registrasi mahasiswa; harus cocok dengan siakad_mahasiswa.id_feeder_riwayat.',
                            'id_semester' => 'ID periode/semester; harus cocok dengan siakad_tahun_akademik.id_feeder.',
                            'id_matkul' => 'UUID mata kuliah; harus cocok dengan siakad_mata_kuliah.id_feeder. Target: detail KRS per (KRS, mata kuliah).',
                            'nilai_angka' => 'Disimpan ke nilai_akhir (0-100).',
                            'nilai_huruf' => 'Disimpan ke nilai_huruf (huruf besar). Kosong/T dilewati sebagai belum final.',
                            'nilai_indeks' => 'Disimpan ke bobot_mutu (0-4).',
                            'id_kelas_kuliah' => 'Tidak disimpan; beberapa baris untuk satu kunci diringkas ke indeks tertinggi.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons Neo Feeder dari GetDetailNilaiPerkuliahanKelas.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_khs',
                'required_permission' => 'siakad.feeder.manage',
                'sync_handler' => 'syncKhs',
                'name' => 'Sinkronisasi Rekap KHS (IPS & IPK) SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik rekap Kartu Hasil Studi (IPS, total SKS semester, IPK, dan SKS kumulatif) per mahasiswa per periode dari SIAKAD Legacy (/api/v1/siakad/khs).',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'SIAKAD Legacy (siakaddb via Migrator API)',
                        'endpoint' => '/api/v1/siakad/khs',
                        'connection_managed' => false,
                        'target_entity' => 'khs',
                        'fields' => [
                            'id_aktifitas' => 'ID aktivitas kuliah mahasiswa sumber.',
                            'nim' => 'NIM mahasiswa.',
                            'id_semester' => 'Kode semester.',
                            'ips' => 'Indeks Prestasi Semester.',
                            'total_sks_semester' => 'Jumlah SKS yang diambil pada semester tersebut.',
                            'ipk' => 'Indeks Prestasi Kumulatif.',
                            'sks_kumulatif' => 'Total SKS kumulatif sampai semester tersebut.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi KHS SIAKAD Legacy.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id_aktifitas' => ['type' => 'string'],
                                    'nim' => ['type' => 'string'],
                                    'id_semester' => ['type' => 'string'],
                                    'ips' => ['type' => 'number'],
                                    'total_sks_semester' => ['type' => 'integer'],
                                    'ipk' => ['type' => 'number'],
                                    'sks_kumulatif' => ['type' => 'integer'],
                                ],
                                'required' => ['nim', 'id_semester', 'ips', 'total_sks_semester', 'ipk', 'sks_kumulatif'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_skala_nilai',
                'name' => 'Sinkronisasi Skala Nilai SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Menarik skala nilai per program studi dari Neo Feeder (GetListSkalaNilaiProdi) ke siakad_skala_nilai. Skala standar lokal (tanpa program studi) tidak diubah. Program studi tujuan harus sudah dipetakan ke UUID Feeder. Celah atau tumpang tindih rentang pada data Feeder dilaporkan sebagai peringatan, tidak ditebak.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListSkalaNilaiProdi',
                        'count_action' => 'GetCountSkalaNilaiProdi',
                        'count_action_note' => 'GetCountSkalaNilaiProdi diverifikasi live pada Neo Feeder kampus dan dipakai untuk total/progress; sync berjalan di queue worker per batch 500 (urut id_prodi) dan menyimpan tiap batch sebelum batch berikutnya.',
                        'connection_managed' => true,
                        'target_entity' => 'skala_nilai',
                        'fields' => [
                            'id_bobot_nilai' => 'UUID baris skala PDDIKTI; identitas baris (siakad_skala_nilai.id_feeder, unik).',
                            'id_prodi' => 'UUID program studi PDDIKTI; harus cocok dengan siakad_program_studi.id_feeder.',
                            'nilai_huruf' => 'Nilai huruf (maks. 5 karakter).',
                            'nilai_indeks' => 'Bobot indeks; disimpan sebagai bobot_indeks.',
                            'bobot_nilai_min' => 'Batas bawah rentang nilai angka (PDF manual menyebut bobot_minimum; nama live adalah bobot_nilai_min).',
                            'bobot_nilai_maks' => 'Batas atas rentang nilai angka (PDF manual menyebut bobot_maksimum; nama live adalah bobot_nilai_maks). Bila tepat 1 di bawah batas bawah huruf berikutnya, batas atas lokal dibuat kontinu (mis. 84 menjadi 84.99).',
                            'tanggal_mulai_efektif' => 'Awal masa berlaku (dd-mm-yyyy); tersimpan di tanggal_mulai_efektif.',
                            'tanggal_akhir_efektif' => 'Akhir masa berlaku (dd-mm-yyyy); skala yang sudah berakhir diimpor nonaktif. Pada beberapa versi huruf yang sama hanya versi berlaku dengan tanggal mulai terbaru yang aktif.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons Neo Feeder dari GetListSkalaNilaiProdi.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_kurikulum',
                'name' => 'Migrasi Kurikulum SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Mengambil master kurikulum PDDIKTI melalui GetListKurikulum. Program studi tujuan harus sudah dipetakan ke UUID Feeder.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListKurikulum',
                        'connection_managed' => true,
                        'target_entity' => 'kurikulum',
                        'fields' => [
                            'id_kurikulum' => 'UUID kurikulum PDDIKTI',
                            'nama_kurikulum' => 'Nama kurikulum',
                            'id_prodi' => 'UUID program studi PDDIKTI',
                            'nama_program_studi' => 'Nama program studi sumber',
                            'id_semester' => 'Kode semester mulai',
                            'semester_mulai_berlaku' => 'Semester mulai berlaku',
                            'jumlah_sks_lulus' => 'Total SKS lulus',
                            'jumlah_sks_wajib' => 'Total SKS wajib',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons Neo Feeder dari GetListKurikulum.',
                    'properties' => [
                        'data' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'error_code' => ['type' => 'integer'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_mata_kuliah',
                'name' => 'Migrasi Mata Kuliah SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Sumber data read-only mata kuliah dari SIAKAD legacy untuk disinkronkan ke master mata kuliah RAG. Setiap baris harus merujuk kode kurikulum yang telah tersedia di sistem tujuan.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti', 'custom_api'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetMatkulKurikulum',
                        'count_action' => 'GetCountMatkulKurikulum',
                        'count_action_note' => 'GetCountMatkulKurikulum diverifikasi live pada Neo Feeder kampus dan dipakai untuk total/progress; sync berjalan di queue worker per batch 500 (urut id_matkul) dan menyimpan tiap batch sebelum batch berikutnya.',
                        'connection_managed' => true,
                        'fields' => [
                            'id_matkul' => 'UUID mata kuliah PDDIKTI; identitas mata kuliah (siakad_mata_kuliah.id_feeder, unik). Satu id_matkul menjadi satu baris lokal walau muncul di beberapa kurikulum; kurikulum lokal = kurikulum berlaku terbaru.',
                            'id_kurikulum' => 'UUID kurikulum PDDIKTI',
                            'id_prodi' => 'UUID program studi PDDIKTI',
                            'kode_mata_kuliah' => 'Kode mata kuliah',
                            'nama_mata_kuliah' => 'Nama mata kuliah',
                            'semester' => 'Semester anjuran',
                            'sks_mata_kuliah' => 'Total SKS',
                            'sks_tatap_muka' => 'SKS teori; null dianggap 0.',
                            'sks_praktek' => 'SKS praktik; dijumlah dengan sks_praktek_lapangan dan sks_simulasi, null dianggap 0.',
                            'apakah_wajib' => '1 wajib, selainnya pilihan',
                            'nama_kurikulum' => 'Nama kurikulum untuk mapping prodi',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons array atau paginasi dari endpoint mata kuliah SIAKAD legacy.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => ['string', 'integer'], 'description' => 'ID stabil mata kuliah pada sistem sumber; disimpan untuk rekonsiliasi dan idempotensi.'],
                                    'kurikulum_kode' => ['type' => 'string', 'description' => 'Kode kurikulum yang harus sudah ada dan cocok persis di SIAKAD tujuan.'],
                                    'kode_mk' => ['type' => 'string', 'description' => 'Kode mata kuliah, unik per kurikulum pada SIAKAD tujuan (kode yang sama boleh dipakai UUID Feeder berbeda pada kurikulum berbeda).'],
                                    'nama' => ['type' => 'string'],
                                    'sks_teori' => ['type' => 'integer', 'minimum' => 0],
                                    'sks_praktik' => ['type' => 'integer', 'minimum' => 0],
                                    'total_sks' => ['type' => 'integer', 'minimum' => 0],
                                    'semester_anjuran' => ['type' => 'integer', 'minimum' => 1],
                                    'tipe' => ['type' => 'string', 'enum' => ['wajib', 'pilihan', 'wajib_prodi']],
                                    'kategori' => ['type' => ['string', 'null']],
                                    'jumlah_pertemuan' => ['type' => 'integer', 'minimum' => 1],
                                    'is_active' => ['type' => 'boolean'],
                                ],
                                'required' => ['source_id', 'kurikulum_kode', 'kode_mk', 'nama', 'sks_teori', 'sks_praktik', 'total_sks', 'semester_anjuran', 'tipe', 'is_active'],
                            ],
                        ],
                        'meta' => [
                            'type' => 'object',
                            'properties' => [
                                'current_page' => ['type' => 'integer'],
                                'last_page' => ['type' => 'integer'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
        ];

        IamApiIntegration::withTrashed()
            ->where('key', 'spmb_pendaftaran')
            ->forceDelete();

        foreach ($integrations as $item) {
            $existing = IamApiIntegration::where('key', $item['key'])->first();
            $connectionSettings = $existing
                ? [
                    'url_api' => $existing->url_api,
                    'auth_type' => $existing->auth_type,
                    'is_active' => $existing->is_active,
                    'source_type' => $existing->source_type ?? $item['source_type'] ?? 'custom_api',
                    'supported_sources' => $item['supported_sources'] ?? ['custom_api'],
                    'source_schemas' => $item['source_schemas'] ?? [],
                ]
                : [
                    'url_api' => null,
                    'token' => null,
                    'auth_type' => $item['auth_type'],
                    'is_active' => $item['is_active'],
                    'source_type' => $item['source_type'] ?? 'custom_api',
                    'supported_sources' => $item['supported_sources'] ?? ['custom_api'],
                    'source_schemas' => $item['source_schemas'] ?? [],
                ];

            $integration = IamApiIntegration::updateOrCreate(
                ['key' => $item['key']],
                array_merge([
                    'name' => $item['name'],
                    'module' => $item['module'],
                    'http_method' => $item['http_method'],
                    'description' => $item['description'],
                    'expected_schema' => $item['expected_schema'],
                    'source_type' => $connectionSettings['source_type'],
                    'supported_sources' => $connectionSettings['supported_sources'],
                    'source_schemas' => $connectionSettings['source_schemas'],
                ], $connectionSettings)
            );

            // Kolom otorisasi & handler sync tidak masuk $fillable agar tidak dapat diubah lewat request API.
            $integration->forceFill([
                'required_permission' => $item['required_permission'] ?? null,
                'sync_handler' => $item['sync_handler'] ?? null,
            ])->save();
        }
    }
}
