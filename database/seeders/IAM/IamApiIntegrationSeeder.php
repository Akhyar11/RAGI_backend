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
                'key' => 'siakad_penugasan_dosen',
                'name' => 'Sinkronisasi Penugasan Dosen SIAKAD',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Penugasan dosen per program studi dan tahun ajaran dari PDDIKTI Neo Feeder (hanya baca). Dosen, program studi, dan semester Ganjil harus sudah ada di SIAKAD.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListPenugasanDosen',
                        'count_action' => 'GetCountPenugasanSemuaDosen',
                        'connection_managed' => true,
                        'target_entity' => 'penugasan_dosen',
                        'fields' => [
                            'id_registrasi_dosen' => 'UUID penugasan; disimpan pada siakad_dosen_penugasan.id_feeder.',
                            'id_dosen' => 'Wajib cocok dengan siakad_dosen.id_feeder.',
                            'id_prodi' => 'Wajib cocok dengan siakad_program_studi.id_feeder.',
                            'id_tahun_ajaran' => 'Tahun ajaran; disimpan pada semester Ganjil.',
                            'nomor_surat_tugas' => 'Nomor surat tugas.',
                            'tanggal_surat_tugas' => 'Tanggal surat (dd-mm-yyyy).',
                            'mulai_surat_tugas' => 'TMT surat tugas (dd-mm-yyyy).',
                            'a_sp_homebase' => '1 = homebase.',
                            'id_jns_keluar' => 'Terisi = penugasan berakhir, dilewati.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons GetListPenugasanDosen.',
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
                'key' => 'siakad_push_kelas_kuliah',
                'name' => 'Kirim Kelas Kuliah SIAKAD ke Neo Feeder',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Mengirim kelas kuliah dan dosen pengajarnya dari Distribusi Mengajar ke Neo Feeder (menulis ke PDDikti). Semester, program studi, dan mata kuliah harus sudah ber-ID Feeder; saklar kirim di server harus aktif.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetListKelasKuliah',
                        'connection_managed' => true,
                        'target_entity' => 'kelas_kuliah_push',
                        'fields' => [
                            'id_kelas_kuliah' => 'UUID kelas; disimpan pada siakad_feeder_kelas.id_feeder (per mata kuliah dan rombel distribusi).',
                            'id_prodi' => 'Dari siakad_program_studi.id_feeder.',
                            'id_semester' => 'Dari siakad_tahun_akademik.id_feeder.',
                            'id_matkul' => 'Dari siakad_mata_kuliah.id_feeder.',
                            'nama_kelas_kuliah' => 'Kode rombel, maks 5 karakter.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons GetListKelasKuliah.',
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
                'key' => 'siakad_push_peserta_kelas',
                'name' => 'Kirim Peserta Kelas SIAKAD ke Neo Feeder',
                'module' => 'siakad',
                'http_method' => 'GET',
                'description' => 'Mengirim peserta kelas dari KRS yang disetujui ke Neo Feeder (menulis ke PDDikti). Kelas harus sudah ber-ID Feeder; saklar kirim di server harus aktif.',
                'source_type' => 'pddikti',
                'supported_sources' => ['pddikti'],
                'source_schemas' => [
                    'pddikti' => [
                        'source' => 'Neo Feeder PDDikti',
                        'action' => 'GetPesertaKelasKuliah',
                        'connection_managed' => true,
                        'target_entity' => 'peserta_kelas_push',
                        'fields' => [
                            'id_kelas_kuliah' => 'Dari siakad_feeder_kelas.id_feeder.',
                            'id_registrasi_mahasiswa' => 'Dari siakad_mahasiswa_registrasi.id_registrasi_feeder pada prodi kelas.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons GetPesertaKelasKuliah.',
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
                'key' => 'siakad_obe_rumpun_mk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncRumpunMk',
                'name' => 'Sinkronisasi Rumpun Mata Kuliah OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik master Rumpun Mata Kuliah OBE dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id (atau kode_rumpun).',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_rumpun_mk',
                        'fields' => [
                            'source_id' => 'ID stabil rumpun di sistem sumber (disimpan ke siakad_rumpun_mk.source_id). Wajib bila kode_rumpun kosong.',
                            'kode_rumpun' => 'Kode rumpun (maks 50, unik global). Wajib untuk rumpun baru.',
                            'nama_rumpun' => 'Nama rumpun (maks 150). Wajib.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu (mis. kode_prodi_dikti kembar). Kedua field kosong = rumpun global; terisi tapi tidak ada yang cocok = baris dilewati.',
                            'nidn_koordinator' => 'NIDN dosen koordinator, atau NUPTK bila tidak punya NIDN (jangan NIK). Tidak ditemukan = diabaikan (koordinator lama dipertahankan) + peringatan. Dikirim null = koordinator dikosongkan.',
                            'deskripsi' => 'Deskripsi rumpun (opsional).',
                            'is_active' => 'Status aktif (opsional, boolean).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi rumpun mata kuliah: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_rumpun' => ['type' => 'string'],
                                    'nama_rumpun' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'nidn_koordinator' => ['type' => 'string'],
                                    'deskripsi' => ['type' => 'string'],
                                    'is_active' => ['type' => 'boolean'],
                                ],
                                'required' => ['nama_rumpun'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_jenis_cpl',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncJenisCpl',
                'name' => 'Sinkronisasi Jenis CPL OBE (SN-DIKTI)',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik master Jenis CPL OBE (aspek CPL SN-DIKTI: Sikap, Pengetahuan, Keterampilan Umum, Keterampilan Khusus) dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id (atau kode_jenis).',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_jenis_cpl',
                        'fields' => [
                            'source_id' => 'ID stabil jenis CPL di sistem sumber (disimpan ke siakad_jenis_cpl.source_id). Wajib bila kode_jenis kosong.',
                            'kode_jenis' => 'Kode jenis (maks 50, unik global). Wajib untuk jenis baru. Disarankan sama dengan kode master kategori_cpl: sikap, pengetahuan, keterampilan_umum, keterampilan_khusus.',
                            'nama_jenis' => 'Nama jenis (maks 150). Wajib.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu. Kedua field kosong = jenis global (berlaku umum); terisi tapi tidak ada yang cocok = baris dilewati.',
                            'urutan' => 'Urutan tampil (bilangan bulat >= 0, opsional). Tidak valid = baris dilewati.',
                            'deskripsi' => 'Deskripsi jenis (opsional).',
                            'is_active' => 'Status aktif (opsional, boolean).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi jenis CPL: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_jenis' => ['type' => 'string'],
                                    'nama_jenis' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'urutan' => ['type' => 'integer'],
                                    'deskripsi' => ['type' => 'string'],
                                    'is_active' => ['type' => 'boolean'],
                                ],
                                'required' => ['nama_jenis'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_profil_lulusan',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncProfilLulusan',
                'name' => 'Sinkronisasi Profil Lulusan OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik master Profil Lulusan (PL) OBE per program studi dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id (atau kode_pl dalam prodi yang sama).',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_profil_lulusan',
                        'fields' => [
                            'source_id' => 'ID stabil profil lulusan di sistem sumber (disimpan ke siakad_profil_lulusan.source_id). Wajib bila kode_pl kosong.',
                            'kode_pl' => 'Kode PL, mis. PL-01 (maks 50, unik per program studi). Wajib untuk PL baru.',
                            'nama' => 'Nama profil lulusan (maks 255). Wajib.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu. Salah satu dari keduanya WAJIB terisi dan cocok; profil lulusan selalu milik satu prodi.',
                            'kode_kurikulum' => 'Kode kurikulum (siakad_kurikulum.kode, mis. PDDIKTI-<UUID>) pada prodi yang sama (opsional). Dicoba lebih dulu.',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder (siakad_kurikulum.id_feeder) pada prodi yang sama (opsional). Fallback bila kode_kurikulum tidak ditemukan. Terisi tapi tidak ada yang cocok = baris dilewati.',
                            'deskripsi' => 'Deskripsi profil lulusan (opsional; kosong disimpan sebagai string kosong).',
                            'urutan' => 'Urutan tampil (bilangan bulat >= 0, opsional). Tidak valid = baris dilewati.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi profil lulusan: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_pl' => ['type' => 'string'],
                                    'nama' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                    'deskripsi' => ['type' => 'string'],
                                    'urutan' => ['type' => 'integer'],
                                ],
                                'required' => ['nama'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_profesi_karir',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncProfesiKarir',
                'name' => 'Sinkronisasi Profesi / Prospek Karir OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik master Profesi / Prospek Karir lulusan OBE dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id, atau nama pada prodi yang sama bila source_id tidak ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_profesi_karir',
                        'fields' => [
                            'source_id' => 'ID stabil profesi di sistem sumber (disimpan ke siakad_profesi_karir.source_id). Sangat disarankan; tanpanya pencocokan memakai nama pada prodi yang sama.',
                            'nama' => 'Nama profesi / prospek karir (maks 255). Wajib.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu. Kedua field kosong = profesi global (berlaku umum); terisi tapi tidak ada yang cocok = baris dilewati.',
                            'sumber' => 'Rujukan asal data profesi, mis. nama dokumen/standar (maks 255, opsional).',
                            'is_active' => 'Status aktif (opsional, boolean).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi profesi/prospek karir: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'nama' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'sumber' => ['type' => 'string'],
                                    'is_active' => ['type' => 'boolean'],
                                ],
                                'required' => ['nama'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_cpl',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncCpl',
                'name' => 'Sinkronisasi Perumusan CPL Prodi OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik rumusan Capaian Pembelajaran Lulusan (CPL) per program studi dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id (atau kode_cpl dalam prodi yang sama). Master Jenis CPL dan kurikulum harus sudah ada bila dirujuk.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_cpl',
                        'fields' => [
                            'source_id' => 'ID stabil CPL di sistem sumber (disimpan ke siakad_cpl.source_id). Wajib bila kode_cpl kosong.',
                            'kode_cpl' => 'Kode CPL, mis. CPL-01 (maks 50, unik per program studi). Wajib untuk CPL baru.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu. Salah satu dari keduanya WAJIB terisi dan cocok; CPL selalu milik satu prodi.',
                            'kategori' => 'Aspek CPL SN-DIKTI, harus terdaftar di master referensi kategori_cpl: sikap, pengetahuan, keterampilan_umum, keterampilan_khusus. Wajib untuk CPL baru.',
                            'deskripsi' => 'Rumusan CPL. Wajib untuk CPL baru; bila dikirim tidak boleh kosong.',
                            'kode_kurikulum' => 'Kode kurikulum (siakad_kurikulum.kode, mis. PDDIKTI-<UUID>) pada prodi yang sama (opsional). Dicoba lebih dulu.',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder (siakad_kurikulum.id_feeder) pada prodi yang sama (opsional). Fallback bila kode_kurikulum tidak ditemukan.',
                            'kode_jenis' => 'Kode master Jenis CPL (siakad_jenis_cpl.kode_jenis), opsional. Terisi tapi tidak ditemukan = baris dilewati (sinkronkan Jenis CPL lebih dulu).',
                            'jenis_list' => 'Daftar tag jenis tambahan, array string maks 50 karakter per item (opsional).',
                            'is_active' => 'Status aktif (opsional, boolean).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi CPL: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_cpl' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kategori' => ['type' => 'string'],
                                    'deskripsi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                    'kode_jenis' => ['type' => 'string'],
                                    'jenis_list' => ['type' => 'array'],
                                    'is_active' => ['type' => 'boolean'],
                                ],
                                'required' => ['kategori', 'deskripsi'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_pemetaan_bk_mk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncPemetaanBkMk',
                'name' => 'Sinkronisasi Pemetaan Bahan Kajian - Mata Kuliah OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik pemetaan antara Bahan Kajian (BK) dan Mata Kuliah dari custom API; satu baris = satu tautan. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Hanya menambah tautan, tidak pernah melepas. Bahan Kajian dan Mata Kuliah harus sudah ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_pemetaan_bk_mk',
                        'fields' => [
                            'bk_source_id' => 'source_id Bahan Kajian (siakad_bahan_kajian.source_id). Wajib bila kode_bk kosong.',
                            'kode_bk' => 'Kode BK (unik per prodi). Dipakai bila bk_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'id_feeder_mk' => 'UUID mata kuliah di Neo Feeder (siakad_mata_kuliah.id_feeder). Pengenal utama MK; wajib bila kode_mk kosong.',
                            'kode_mk' => 'Kode mata kuliah. Dipakai bila id_feeder_mk kosong; dicari di dalam satu kurikulum.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Wajib bila BK diidentifikasi lewat kode.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu.',
                            'kode_kurikulum' => 'Kode kurikulum untuk mencari kode_mk (opsional; bawaan: kurikulum milik BK).',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder; fallback kode_kurikulum (opsional).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi pemetaan BK-MK: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'bk_source_id' => ['type' => 'string'],
                                    'kode_bk' => ['type' => 'string'],
                                    'id_feeder_mk' => ['type' => 'string'],
                                    'kode_mk' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                ],
                                'required' => [],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_pemetaan_cpl_mk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncPemetaanCplMk',
                'name' => 'Sinkronisasi Pemetaan CPL - Mata Kuliah OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik pemetaan antara CPL dan Mata Kuliah dari custom API; satu baris = satu tautan. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Hanya menambah tautan, tidak pernah melepas. CPL dan Mata Kuliah harus sudah ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_pemetaan_cpl_mk',
                        'fields' => [
                            'cpl_source_id' => 'source_id CPL (siakad_cpl.source_id). Wajib bila kode_cpl kosong.',
                            'kode_cpl' => 'Kode CPL (unik per prodi). Dipakai bila cpl_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'id_feeder_mk' => 'UUID mata kuliah di Neo Feeder (siakad_mata_kuliah.id_feeder). Pengenal utama MK; wajib bila kode_mk kosong.',
                            'kode_mk' => 'Kode mata kuliah tanpa spasi. Dipakai bila id_feeder_mk kosong; dicari di dalam satu kurikulum.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Wajib bila CPL diidentifikasi lewat kode.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu.',
                            'kode_kurikulum' => 'Kode kurikulum untuk mencari kode_mk (opsional; bawaan: kurikulum milik CPL).',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder; fallback kode_kurikulum (opsional).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi pemetaan CPL-MK: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'cpl_source_id' => ['type' => 'string'],
                                    'kode_cpl' => ['type' => 'string'],
                                    'id_feeder_mk' => ['type' => 'string'],
                                    'kode_mk' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                ],
                                'required' => [],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_cpmk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncCpmkProdi',
                'name' => 'Sinkronisasi Rumusan CPMK Prodi OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik rumusan CPMK program studi dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Satu CPMK terikat satu kurikulum dan satu CPL. CPL dan kurikulum harus sudah ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_cpmk',
                        'fields' => [
                            'source_id' => 'ID stabil CPMK di sistem sumber (disimpan ke siakad_cpmk_prodi.source_id). Wajib bila kode_cpmk kosong.',
                            'kode_cpmk' => 'Kode CPMK (maks 50, unik per kurikulum). Wajib untuk CPMK baru.',
                            'deskripsi' => 'Rumusan CPMK. Wajib untuk CPMK baru; bila dikirim tidak boleh kosong.',
                            'cpl_source_id' => 'source_id CPL induk (siakad_cpl.source_id). Wajib bila kode_cpl kosong. Satu CPMK hanya satu CPL.',
                            'kode_cpl' => 'Kode CPL induk. Dipakai bila cpl_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'kode_prodi' => 'Kode program studi. Wajib bila CPL diidentifikasi lewat kode.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu.',
                            'kode_kurikulum' => 'Kode kurikulum (opsional; bawaan: kurikulum milik CPL).',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder; fallback kode_kurikulum (opsional).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi CPMK: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_cpmk' => ['type' => 'string'],
                                    'deskripsi' => ['type' => 'string'],
                                    'cpl_source_id' => ['type' => 'string'],
                                    'kode_cpl' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                ],
                                'required' => ['deskripsi'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_pemetaan_cpmk_mk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncPemetaanCpmkMk',
                'name' => 'Sinkronisasi Pemetaan CPL-CPMK-MK OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik tautan CPMK ke Mata Kuliah dari custom API. CPL melekat pada CPMK. Satu baris = satu tautan; hanya menambah, tidak pernah melepas. CPMK dan Mata Kuliah harus sudah ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_pemetaan_cpmk_mk',
                        'fields' => [
                            'cpmk_source_id' => 'source_id CPMK (sama dengan integrasi Rumusan CPMK). Wajib bila kode_cpmk kosong.',
                            'kode_cpmk' => 'Kode CPMK. Dipakai bila cpmk_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'cpl_source_id' => 'source_id CPL (opsional, pemeriksaan silang): bila berbeda dengan CPL milik CPMK, baris dilewati.',
                            'id_feeder_mk' => 'UUID Mata Kuliah di Neo Feeder. Wajib bila kode_mk kosong.',
                            'kode_mk' => 'Kode Mata Kuliah. Dipakai bila id_feeder_mk kosong atau tidak ditemukan.',
                            'kode_prodi' => 'Kode program studi.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder. Fallback kode_prodi.',
                            'kode_kurikulum' => 'Kode kurikulum (opsional).',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder (opsional).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi tautan CPMK-MK: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'cpmk_source_id' => ['type' => 'string'],
                                    'kode_cpmk' => ['type' => 'string'],
                                    'cpl_source_id' => ['type' => 'string'],
                                    'id_feeder_mk' => ['type' => 'string'],
                                    'kode_mk' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_rps_dokumen',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncRpsDokumen',
                'name' => 'Sinkronisasi Kelola Dokumen RPS OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik dokumen RPS per mata kuliah dari custom API beserta rencana pertemuan mingguannya. RPS yang sudah disetujui tidak diubah. Mata Kuliah harus sudah ada.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_rps_dokumen',
                        'fields' => [
                            'source_id' => 'ID stabil dokumen RPS di sistem sumber (wajib, maks 100).',
                            'kode_rps' => 'Kode RPS (maks 100).',
                            'tahun_ajaran' => 'Format 2026/2027. Wajib untuk RPS baru.',
                            'semester' => '1 sampai 14 (bawaan: semester anjuran MK).',
                            'tanggal_penyusunan' => 'YYYY-MM-DD.',
                            'id_feeder_mk' => 'UUID Mata Kuliah di Neo Feeder. Wajib bila kode_mk kosong.',
                            'kode_mk' => 'Kode Mata Kuliah.',
                            'kode_prodi' => 'Kode program studi. Wajib bila id_feeder_prodi kosong.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder.',
                            'kode_kurikulum' => 'Kode kurikulum (wajib bila MK dikenali lewat kode_mk, atau isi id_feeder_kurikulum).',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder.',
                            'nidn_pengembang' => 'NIDN dosen pengembang.',
                            'nidn_anggota' => 'Array NIDN dosen anggota tim RPS.',
                            'nuptk_anggota' => 'Array NUPTK dosen anggota yang tidak punya NIDN. Jangan isi NIK.',
                            'nidn_koordinator_rmk' => 'NIDN koordinator RMK.',
                            'nidn_kaprodi' => 'NIDN kaprodi.',
                            'deskripsi_singkat' => 'Deskripsi mata kuliah.',
                            'bahan_kajian_mk' => 'Bahan kajian.',
                            'mata_kuliah_syarat' => 'Mata kuliah syarat (maks 255).',
                            'jenis_pembelajaran' => 'Jenis pembelajaran (maks 100). Cadangan bila kode_jenis_pembelajaran tidak dikirim.',
                            'kode_jenis_pembelajaran' => 'Kode referensi Jenis Pembelajaran (mis. JPB-0001). Diutamakan daripada nama.',
                            'pustaka_utama' => 'Pustaka utama.',
                            'pustaka_pendukung' => 'Pustaka pendukung.',
                            'media_pembelajaran_software' => 'Media perangkat lunak.',
                            'media_pembelajaran_hardware' => 'Media perangkat keras.',
                            'status' => 'Status persetujuan RPS sebenarnya: draft, diajukan, disetujui, atau revisi (bawaan draft). Pada RPS yang sudah ada hanya disetujui yang diterapkan.',
                            'catatan_revisi' => 'Catatan revisi.',
                            'referensi' => 'Array {tipe: jenis_pembelajaran|bentuk|metode|kriteria|komponen, kode, nama}: referensi yang dipakai dokumen; dibuat bila kodenya belum ada.',
                            'cpmk' => 'Array CPMK mata kuliah: kode_cpmk, deskripsi, bobot_persentase, cpl_source_id atau kode_cpl, sub_cpmk[] (kode_sub_cpmk, deskripsi, indikator, bobot_persentase).',
                            'rubrik' => 'Array rubrik: kode_rubrik, nama_rubrik, tipe_rubrik, deskripsi, kode_cpmk, kriteria[] (nama_kriteria, skor_min, skor_max, bobot_persen, urutan, deskripsi_sangat_baik, deskripsi_baik, deskripsi_cukup, deskripsi_kurang).',
                            'mingguan' => 'Array rencana pertemuan: minggu_ke (1-16), kode_jenis_pertemuan, kode_sub_cpmk[], pustaka_ids[] (utama_1, pendukung_2), kemampuan_akhir, topik_materi, sub_topik_materi, bahan_kajian, aktivitas_luring[] dan aktivitas_daring[] ({kode_bentuk, kode_metode, waktu_menit}), estimasi_waktu, pengalaman_belajar, penugasan_mahasiswa, indikator_penilaian, teknik_penilaian, kode_komponen, kode_kriteria, kode_rubrik, bobot_penilaian.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi dokumen RPS: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_rps' => ['type' => 'string'],
                                    'tahun_ajaran' => ['type' => 'string'],
                                    'semester' => ['type' => 'integer'],
                                    'tanggal_penyusunan' => ['type' => 'string'],
                                    'id_feeder_mk' => ['type' => 'string'],
                                    'kode_mk' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                    'nidn_pengembang' => ['type' => 'string'],
                                    'nidn_anggota' => ['type' => 'array'],
                                    'nuptk_anggota' => ['type' => 'array'],
                                    'nidn_koordinator_rmk' => ['type' => 'string'],
                                    'nidn_kaprodi' => ['type' => 'string'],
                                    'deskripsi_singkat' => ['type' => 'string'],
                                    'bahan_kajian_mk' => ['type' => 'string'],
                                    'mata_kuliah_syarat' => ['type' => 'string'],
                                    'jenis_pembelajaran' => ['type' => 'string'],
                                    'kode_jenis_pembelajaran' => ['type' => 'string'],
                                    'pustaka_utama' => ['type' => 'string'],
                                    'pustaka_pendukung' => ['type' => 'string'],
                                    'media_pembelajaran_software' => ['type' => 'string'],
                                    'media_pembelajaran_hardware' => ['type' => 'string'],
                                    'status' => ['type' => 'string'],
                                    'catatan_revisi' => ['type' => 'string'],
                                    'referensi' => ['type' => 'array'],
                                    'cpmk' => ['type' => 'array'],
                                    'rubrik' => ['type' => 'array'],
                                    'mingguan' => ['type' => 'array'],
                                ],
                                'required' => ['source_id', 'tahun_ajaran'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            ...$this->rpsReferensiEntries(),
            [
                'key' => 'siakad_obe_bahan_kajian',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncBahanKajian',
                'name' => 'Sinkronisasi Perumusan Bahan Kajian OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik rumusan Bahan Kajian per program studi dari custom API. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Upsert berdasarkan source_id (atau kode_bk dalam prodi yang sama). Kurikulum dan dosen koordinator harus sudah ada bila dirujuk.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_bahan_kajian',
                        'fields' => [
                            'source_id' => 'ID stabil bahan kajian di sistem sumber (disimpan ke siakad_bahan_kajian.source_id). Wajib bila kode_bk kosong.',
                            'kode_bk' => 'Kode bahan kajian, mis. BK-01 (maks 50, unik per program studi). Wajib untuk bahan kajian baru.',
                            'nama_bk' => 'Rumusan/nama bahan kajian (maks 255). Wajib.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu. Salah satu dari keduanya WAJIB terisi dan cocok; bahan kajian selalu milik satu prodi.',
                            'kode_kurikulum' => 'Kode kurikulum (siakad_kurikulum.kode, mis. PDDIKTI-<UUID>) pada prodi yang sama (opsional). Dicoba lebih dulu.',
                            'id_feeder_kurikulum' => 'UUID kurikulum di Neo Feeder (siakad_kurikulum.id_feeder) pada prodi yang sama (opsional). Fallback bila kode_kurikulum tidak ditemukan.',
                            'nidn_koordinator' => 'NIDN dosen koordinator, atau NUPTK bila tidak punya NIDN (jangan NIK) (opsional). Tidak ditemukan = diabaikan (koordinator lama dipertahankan), baris tetap disimpan.',
                            'deskripsi' => 'Uraian bahan kajian (opsional).',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi Bahan Kajian: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'source_id' => ['type' => 'string'],
                                    'kode_bk' => ['type' => 'string'],
                                    'nama_bk' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                    'kode_kurikulum' => ['type' => 'string'],
                                    'id_feeder_kurikulum' => ['type' => 'string'],
                                    'nidn_koordinator' => ['type' => 'string'],
                                    'deskripsi' => ['type' => 'string'],
                                ],
                                'required' => ['nama_bk'],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_pemetaan_cpl_pl',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncPemetaanCplPl',
                'name' => 'Sinkronisasi Pemetaan CPL - Profil Lulusan OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik pemetaan antara Profil Lulusan (PL) dan CPL dari custom API; satu baris = satu tautan. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Hanya menambah tautan, tidak pernah melepas. Profil Lulusan dan CPL harus sudah disinkronkan lebih dulu.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_pemetaan_cpl_pl',
                        'fields' => [
                            'pl_source_id' => 'source_id Profil Lulusan (siakad_profil_lulusan.source_id). Wajib bila kode_pl kosong.',
                            'kode_pl' => 'Kode PL (unik per prodi). Dipakai bila pl_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'cpl_source_id' => 'source_id CPL (siakad_cpl.source_id). Wajib bila kode_cpl kosong.',
                            'kode_cpl' => 'Kode CPL (unik per prodi). Dipakai bila cpl_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu. Wajib bila PL atau CPL diidentifikasi lewat kode.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi pemetaan CPL-PL: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'pl_source_id' => ['type' => 'string'],
                                    'kode_pl' => ['type' => 'string'],
                                    'cpl_source_id' => ['type' => 'string'],
                                    'kode_cpl' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                ],
                                'required' => [],
                            ],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
            [
                'key' => 'siakad_obe_pemetaan_cpl_bk',
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => 'syncPemetaanCplBk',
                'name' => 'Sinkronisasi Pemetaan CPL - Bahan Kajian OBE',
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => 'Menarik pemetaan antara Bahan Kajian (BK) dan CPL dari custom API; satu baris = satu tautan. Kontrak payload ditetapkan oleh sistem ini; sistem sumber menyesuaikan. Hanya menambah tautan, tidak pernah melepas. Bahan Kajian dan CPL harus sudah disinkronkan lebih dulu.',
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => 'obe_pemetaan_cpl_bk',
                        'fields' => [
                            'bk_source_id' => 'source_id Bahan Kajian (siakad_bahan_kajian.source_id). Wajib bila kode_bk kosong.',
                            'kode_bk' => 'Kode BK (unik per prodi). Dipakai bila bk_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'cpl_source_id' => 'source_id CPL (siakad_cpl.source_id). Wajib bila kode_cpl kosong.',
                            'kode_cpl' => 'Kode CPL (unik per prodi). Dipakai bila cpl_source_id kosong; butuh kode_prodi/id_feeder_prodi.',
                            'kode_prodi' => 'Kode program studi (kode_prodi atau kode_prodi_dikti). Dicoba lebih dulu. Wajib bila BK atau CPL diidentifikasi lewat kode.',
                            'id_feeder_prodi' => 'UUID prodi di Neo Feeder (siakad_program_studi.id_feeder). Fallback bila kode_prodi tidak ditemukan atau ambigu.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => 'Respons paginasi pemetaan CPL-BK: {data: [...], pagination: {current_page, total_pages}}.',
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'bk_source_id' => ['type' => 'string'],
                                    'kode_bk' => ['type' => 'string'],
                                    'cpl_source_id' => ['type' => 'string'],
                                    'kode_cpl' => ['type' => 'string'],
                                    'kode_prodi' => ['type' => 'string'],
                                    'id_feeder_prodi' => ['type' => 'string'],
                                ],
                                'required' => [],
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
            [
                'key' => 'simpeg_sister_sdm',
                'name' => 'Sinkronisasi SDM / ID SISTER (SIMPEG)',
                'module' => 'simpeg',
                'http_method' => 'GET',
                'description' => 'Menarik daftar SDM perguruan tinggi (GET /referensi/sdm) dari Web Service SISTER Kemdiktisaintek dan menautkan sister_id_sdm ke simpeg_pegawai secara ketat via NIDN/NUPTK dan kesamaan nama.',
                'source_type' => 'sister',
                'supported_sources' => ['sister'],
                'source_schemas' => [
                    'sister' => [
                        'source' => 'SISTER Web Service 1.0 (Kemdiktisaintek)',
                        'action' => 'GET /referensi/sdm',
                        'auth_endpoint' => 'POST /authorize',
                        'default_url' => 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0',
                        'target_entity' => 'pegawai_sister',
                        'fields' => [
                            'id_sdm' => 'UUID SDM SISTER; disimpan ke simpeg_pegawai.sister_id_sdm (unik).',
                            'nama_sdm' => 'Nama SDM di SISTER; diverifikasi harus cocok setelah normalisasi dengan nama_lengkap SIMPEG.',
                            'nidn' => 'NIDN/NIDK SDM di SISTER; kunci pencocokan prioritas 1.',
                            'nuptk' => 'NUPTK SDM di SISTER; kunci pencocokan prioritas 2 bila NIDN kosong.',
                            'jenis_sdm' => 'Kategori SDM di SISTER (Dosen / Tenaga Kependidikan).',
                            'nama_status_aktif' => 'Status aktif SDM di SISTER.',
                        ],
                    ],
                ],
                'expected_schema' => [
                    'type' => 'array',
                    'description' => 'Respons array daftar SDM dari endpoint GET /referensi/sdm Web Service SISTER 1.0.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id_sdm' => ['type' => 'string', 'description' => 'UUID SDM di SISTER (disimpan ke simpeg_pegawai.sister_id_sdm).'],
                            'nama_sdm' => ['type' => 'string'],
                            'nidn' => ['type' => ['string', 'null']],
                            'nuptk' => ['type' => ['string', 'null']],
                            'nip' => ['type' => ['string', 'null']],
                            'jenis_sdm' => ['type' => ['string', 'null']],
                            'nama_status_aktif' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['id_sdm', 'nama_sdm'],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ],
        ];

        // Prompt serah-terima ke tim sistem sumber (menu "Salin Prompt API Sumber"); dibangun dari expected_schema.
        foreach ($integrations as &$integrationRef) {
            $integrationRef['source_prompt'] = match ($integrationRef['key']) {
                'siakad_obe_rumpun_mk' => $this->rumpunMkSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_rps_dokumen' => $this->rpsDokumenSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_rps_jenis_pembelajaran', 'siakad_obe_rps_bentuk', 'siakad_obe_rps_metode', 'siakad_obe_rps_kriteria', 'siakad_obe_rps_komponen' => $this->rpsReferensiSourcePrompt($integrationRef['name'], $integrationRef['expected_schema']),
                'siakad_obe_jenis_cpl' => $this->jenisCplSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_profil_lulusan' => $this->profilLulusanSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_profesi_karir' => $this->profesiKarirSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_cpl' => $this->cplSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_pemetaan_cpl_pl' => $this->pemetaanCplPlSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_pemetaan_cpl_bk' => $this->pemetaanCplBkSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_bahan_kajian' => $this->bahanKajianSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_pemetaan_bk_mk' => $this->pemetaanBkMkSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_pemetaan_cpl_mk' => $this->pemetaanCplMkSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_cpmk' => $this->cpmkSourcePrompt($integrationRef['expected_schema']),
                'siakad_obe_pemetaan_cpmk_mk' => $this->pemetaanCpmkMkSourcePrompt($integrationRef['expected_schema']),
                default => null,
            };
        }
        unset($integrationRef);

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
                'source_prompt' => $item['source_prompt'] ?? $integration->source_prompt,
                'display_module' => $item['display_module'] ?? null,
            ])->save();
        }
    }

    private function rumpunMkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Rumpun Mata Kuliah" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar Rumpun Mata Kuliah. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "RMK-0001",
  "kode_rumpun": "RMK-SE",
  "nama_rumpun": "Rekayasa Perangkat Lunak",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "nidn_koordinator": "0011223344",
  "deskripsi": "Rumpun bidang rekayasa perangkat lunak",
  "is_active": true
}

Ketentuan:
- source_id harus stabil dan tidak berubah untuk rumpun yang sama (maks 100 karakter); RAGI memakainya untuk update, bukan membuat duplikat. Jangan gunakan source_id sebagai ID database tujuan.
- nama_rumpun wajib (maks 150). Minimal salah satu dari source_id atau kode_rumpun harus ada; kode_rumpun wajib untuk rumpun baru (maks 50, unik di seluruh sistem RAGI).
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"; cocok dengan kode_prodi atau kode_prodi_dikti di RAGI). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder (mis. "ed1245dd-0afa-4f4b-aff3-965b8a2626e7"). Dipakai sebagai fallback bila kode_prodi tidak ditemukan atau ambigu (beberapa prodi memiliki kode_prodi_dikti yang sama). Sertakan keduanya bila tersedia.
  * Kosongkan keduanya (null) bila rumpun berlaku umum. Bila salah satu terisi tetapi tidak ada yang cocok, baris dilewati; laporkan nilai yang belum cocok, jangan mengarang kode atau UUID.
- nidn_koordinator adalah NIDN dosen koordinator; null bila tidak ada. NIDN yang tidak dikenal hanya mengosongkan koordinator.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya.
- RAGI tidak menghapus data yang hilang dari respons. Gunakan is_active=false untuk menonaktifkan rumpun.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function jenisCplSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Jenis CPL" (aspek Capaian Pembelajaran Lulusan menurut SN-DIKTI) dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar Jenis CPL. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "JCPL-0001",
  "kode_jenis": "keterampilan_khusus",
  "nama_jenis": "Keterampilan Khusus (KK)",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "urutan": 4,
  "deskripsi": "Kemampuan kerja khusus sesuai bidang keilmuan program studi",
  "is_active": true
}

Ketentuan:
- Aspek CPL SN-DIKTI ada empat: Sikap, Pengetahuan, Keterampilan Umum, dan Keterampilan Khusus. Kode yang disarankan agar sama dengan master kategori CPL di RAGI: "sikap", "pengetahuan", "keterampilan_umum", "keterampilan_khusus" (urutan 1 sampai 4). Jangan mengarang aspek di luar yang dipakai kampus.
- source_id harus stabil dan tidak berubah untuk jenis yang sama (maks 100 karakter); RAGI memakainya untuk update, bukan membuat duplikat. Jangan gunakan source_id sebagai ID database tujuan.
- nama_jenis wajib (maks 150). Minimal salah satu dari source_id atau kode_jenis harus ada; kode_jenis wajib untuk jenis baru (maks 50, unik di seluruh sistem RAGI, jadi bila aspek yang sama dikirim untuk beberapa program studi, beri kode yang berbeda per prodi, misalnya "sikap-58302").
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"; cocok dengan kode_prodi atau kode_prodi_dikti di RAGI). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder (mis. "ed1245dd-0afa-4f4b-aff3-965b8a2626e7"). Dipakai sebagai fallback bila kode_prodi tidak ditemukan atau ambigu (beberapa prodi memiliki kode_prodi_dikti yang sama). Sertakan keduanya bila tersedia.
  * Kosongkan keduanya (null) bila jenis berlaku umum untuk semua prodi. Bila salah satu terisi tetapi tidak ada yang cocok, baris dilewati; laporkan nilai yang belum cocok, jangan mengarang kode atau UUID.
- urutan adalah bilangan bulat >= 0 (opsional). Nilai yang bukan bilangan bulat membuat baris dilewati.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya.
- RAGI tidak menghapus data yang hilang dari respons. Gunakan is_active=false untuk menonaktifkan jenis.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function profilLulusanSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Profil Lulusan (PL)" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar Profil Lulusan per program studi. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "PL-SRC-0001",
  "kode_pl": "PL-01",
  "nama": "Pengembang Perangkat Lunak",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f",
  "deskripsi": "Lulusan mampu merancang, membangun, dan memelihara perangkat lunak.",
  "urutan": 1
}

Ketentuan:
- Profil lulusan SELALU milik satu program studi, jadi kode_prodi atau id_feeder_prodi wajib terisi dan harus cocok; baris tanpa prodi atau dengan prodi yang tidak dikenal dilewati.
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"; cocok dengan kode_prodi atau kode_prodi_dikti di RAGI). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Dipakai sebagai fallback bila kode_prodi tidak ditemukan atau ambigu (beberapa prodi memiliki kode_prodi_dikti yang sama). Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
- source_id harus stabil dan tidak berubah untuk PL yang sama (maks 100 karakter); RAGI memakainya untuk update, bukan membuat duplikat. Minimal salah satu dari source_id atau kode_pl harus ada.
- kode_pl (maks 50) unik per program studi, mis. "PL-01", "PL-02". nama wajib (maks 255).
- Kurikulum opsional, dikirim lewat DUA field: kode_kurikulum (kode kurikulum di RAGI, bukan nama; kurikulum hasil sync PDDikti berkode "PDDIKTI-<UUID>") dicoba lebih dulu, lalu id_feeder_kurikulum (UUID kurikulum di Neo Feeder) sebagai fallback. Keduanya harus milik program studi yang sama. Bila terisi tetapi tidak ditemukan, baris dilewati; kosongkan keduanya bila PL tidak terikat kurikulum tertentu.
- urutan adalah bilangan bulat >= 0 (opsional). Nilai yang bukan bilangan bulat membuat baris dilewati.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya.
- Relasi PL ke CPL tidak ikut dalam payload ini dan diatur terpisah di RAGI.
- RAGI tidak menghapus data yang hilang dari respons.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function profesiKarirSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Profesi / Prospek Karir" lulusan dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar profesi/prospek karir lulusan. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "PRF-0001",
  "nama": "Apoteker Asisten",
  "kode_prodi": "58302",
  "id_feeder_prodi": "928ebf72-1544-4df2-8751-dfa52c71c8af",
  "sumber": "Tracer study 2025",
  "is_active": true
}

Ketentuan:
- Data ini TIDAK memiliki kode. Identitasnya source_id (stabil, maks 100 karakter, tidak berubah untuk profesi yang sama). Bila source_id tidak dikirim, RAGI mencocokkan berdasarkan nama pada program studi yang sama (huruf besar/kecil diabaikan), jadi nama harus konsisten; sangat disarankan mengirim source_id.
- nama wajib (maks 255). sumber opsional (maks 255), isi dengan rujukan asal data.
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"; cocok dengan kode_prodi atau kode_prodi_dikti di RAGI). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Dipakai sebagai fallback bila kode_prodi tidak ditemukan atau ambigu (beberapa prodi memiliki kode_prodi_dikti yang sama). Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
  * Kosongkan keduanya (null) bila profesi berlaku umum untuk semua prodi. Bila salah satu terisi tetapi tidak ada yang cocok, baris dilewati.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya.
- RAGI tidak menghapus data yang hilang dari respons. Gunakan is_active=false untuk menonaktifkan profesi.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function cplSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Perumusan CPL (Capaian Pembelajaran Lulusan) Prodi" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar CPL per program studi. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "CPL-SRC-0001",
  "kode_cpl": "CPL-01",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kategori": "keterampilan_khusus",
  "deskripsi": "Mampu merancang dan membangun aplikasi perangkat lunak sesuai kebutuhan pengguna.",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f",
  "kode_jenis": "keterampilan_khusus",
  "jenis_list": [],
  "is_active": true
}

Ketentuan:
- CPL SELALU milik satu program studi: kode_prodi atau id_feeder_prodi wajib terisi dan harus cocok; baris tanpa prodi atau dengan prodi tidak dikenal dilewati.
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"; cocok dengan kode_prodi atau kode_prodi_dikti di RAGI). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Dipakai sebagai fallback bila kode_prodi tidak ditemukan atau ambigu (beberapa prodi memiliki kode_prodi_dikti yang sama). Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
- source_id harus stabil dan tidak berubah untuk CPL yang sama (maks 100 karakter); RAGI memakainya untuk update, bukan membuat duplikat. Minimal salah satu dari source_id atau kode_cpl harus ada. kode_cpl (maks 50) unik per program studi, mis. "CPL-01".
- kategori wajib untuk CPL baru dan hanya boleh salah satu dari empat aspek SN-DIKTI: "sikap", "pengetahuan", "keterampilan_umum", "keterampilan_khusus". Nilai lain membuat baris dilewati.
- deskripsi (rumusan CPL) wajib untuk CPL baru dan tidak boleh kosong bila dikirim.
- Kurikulum opsional, dikirim lewat DUA field: kode_kurikulum (kode kurikulum di RAGI, bukan nama; kurikulum hasil sync PDDikti berkode "PDDIKTI-<UUID>") dicoba lebih dulu, lalu id_feeder_kurikulum (UUID kurikulum di Neo Feeder) sebagai fallback. Keduanya harus milik program studi yang sama. Terisi tetapi tidak ditemukan = baris dilewati; kosongkan keduanya bila CPL tidak terikat kurikulum tertentu.
- kode_jenis opsional: kode master Jenis CPL di RAGI (mis. "sikap", "keterampilan_khusus"); master Jenis CPL harus sudah disinkronkan lebih dulu. Terisi tetapi tidak ditemukan = baris dilewati. jenis_list opsional: array string (maks 50 karakter per item).
- Relasi CPL ke Profil Lulusan, Bahan Kajian, dan CPMK tidak ikut dalam payload ini dan diatur terpisah di RAGI.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya. RAGI tidak menghapus data yang hilang dari respons; gunakan is_active=false untuk menonaktifkan CPL.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function pemetaanBkMkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi pemetaan "Bahan Kajian (BK) - Mata Kuliah (MK)" OBE dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar tautan antara Bahan Kajian dan Mata Kuliah. SATU BARIS = SATU TAUTAN (satu pasangan BK dan MK); jangan mengirim array MK di dalam satu baris BK. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "bk_source_id": "BK-SRC-0001",
  "kode_bk": "BK-01",
  "id_feeder_mk": "df7a0539-e3a9-432c-8752-8126fa140113",
  "kode_mk": "MICP4205",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f"
}

Ketentuan:
- Bahan Kajian harus SUDAH disinkronkan (integrasi Perumusan Bahan Kajian). Mata Kuliah RAGI berasal dari PDDikti dan harus sudah ada di sana.
- Cara mengenali BK: bk_source_id (sama dengan yang dikirim pada integrasi Bahan Kajian), atau kode_bk. Source_id diprioritaskan bila dikirim.
- Cara mengenali MK: id_feeder_mk (UUID mata kuliah di Neo Feeder) adalah pengenal utama dan paling aman. Jangan mengarang UUID dan jangan mengisinya dengan ID lokal sistem sumber. Bila id_feeder_mk dikirim tetapi tidak ditemukan, baris dilewati (tidak beralih ke kode_mk).
- kode_mk dipakai bila id_feeder_mk tidak ada. Kode MK berulang antar kurikulum, sehingga dicari di dalam satu kurikulum: kode_kurikulum / id_feeder_kurikulum bila dikirim, selain itu kurikulum milik BK.
- kode_prodi atau id_feeder_prodi wajib bila BK dikenali lewat kode_bk. Jangan mengisi kode_prodi dengan UUID.
- BK dan MK dalam satu tautan harus berasal dari program studi dan kurikulum yang sama; bila berbeda, baris dilewati.
- RAGI hanya MENAMBAH tautan. Tautan yang sudah ada tidak diubah, dan tautan yang hilang dari respons TIDAK dilepas. Jangan kirim tautan yang sudah dihapus di sumber.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Laporkan lebih dulu berapa MK sumber yang punya UUID Neo Feeder.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function pemetaanCplMkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi pemetaan "CPL - Mata Kuliah (MK)" OBE dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar tautan antara CPL dan Mata Kuliah. SATU BARIS = SATU TAUTAN (satu pasangan CPL dan MK). Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "cpl_source_id": "CPL-SRC-0003",
  "kode_cpl": "CPL-03",
  "id_feeder_mk": "df7a0539-e3a9-432c-8752-8126fa140113",
  "kode_mk": "MICP4205",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f"
}

Ketentuan:
- Sebelum merancang, laporkan apakah sistem sumber menyimpan pemetaan CPL-MK tersendiri. Bila tidak, JANGAN menurunkannya sendiri dari CPL-BK dan BK-MK; laporkan dulu supaya diputuskan program studi.
- CPL harus SUDAH disinkronkan (integrasi Perumusan CPL). Mata Kuliah RAGI berasal dari PDDikti dan harus sudah ada di sana.
- Cara mengenali CPL: cpl_source_id (sama dengan yang dikirim pada integrasi CPL), atau kode_cpl. Source_id diprioritaskan bila dikirim.
- Cara mengenali MK: id_feeder_mk bila sumber memilikinya; jangan mengarang UUID. Bila id_feeder_mk dikirim tetapi tidak ditemukan, baris dilewati. Selain itu kode_mk tanpa spasi, dicari di dalam satu kurikulum: kode_kurikulum / id_feeder_kurikulum bila dikirim, selain itu kurikulum milik CPL.
- Pastikan kode_mk menunjuk mata kuliah yang sama di kedua sistem; kode yang sama untuk mata kuliah berbeda akan menautkan ke mata kuliah yang salah.
- kode_prodi atau id_feeder_prodi wajib bila CPL dikenali lewat kode_cpl. Jangan mengisi kode_prodi dengan UUID.
- CPL dan MK dalam satu tautan harus berasal dari program studi dan kurikulum yang sama; bila berbeda, baris dilewati.
- RAGI hanya MENAMBAH tautan. Tautan yang hilang dari respons TIDAK dilepas, jadi jangan kirim tautan yang sudah dihapus di sumber.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function cpmkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Rumusan CPMK Program Studi" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar CPMK. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "CPMK-SRC-0001",
  "kode_cpmk": "CPMK-01",
  "deskripsi": "Mampu menerapkan prinsip rekayasa perangkat lunak pada studi kasus.",
  "cpl_source_id": "CPL-SRC-0003",
  "kode_cpl": "CPL-03",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f"
}

Ketentuan:
- Sebelum merancang, laporkan: apakah ada CPMK yang tertaut ke LEBIH DARI SATU CPL, dan apakah kode CPMK berulang dalam satu kurikulum. Di RAGI satu CPMK hanya boleh satu CPL dan kode unik per kurikulum; jangan memecah atau menggabungkan data sendiri, laporkan dulu.
- Yang dimaksud adalah rumusan CPMK tingkat program studi, bukan CPMK per mata kuliah. Tautan CPMK ke mata kuliah tidak ikut dalam payload ini.
- CPL harus SUDAH disinkronkan (integrasi Perumusan CPL). Dikenali lewat cpl_source_id (sama dengan integrasi CPL) atau kode_cpl; bila lewat kode, kode_prodi atau id_feeder_prodi wajib. Jangan mengisi kode_prodi dengan UUID.
- Kurikulum wajib diketahui: kode_kurikulum / id_feeder_kurikulum, atau bawaan dari kurikulum CPL. Bila berbeda dari kurikulum CPL, baris dilewati. Kurikulum CPMK tidak bisa dipindahkan setelah dibuat.
- source_id stabil dan tidak berubah (maks 100). kode_cpmk maks 50. deskripsi wajib untuk CPMK baru.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI. RAGI tidak menghapus data yang hilang dari respons.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function pemetaanCpmkMkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi "Pemetaan CPL-CPMK-MK" (tautan CPMK ke Mata Kuliah) dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET. Satu item = SATU tautan CPMK-MK. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "cpmk_source_id": "CPMK-SRC-0001",
  "kode_cpmk": "CPMK011",
  "cpl_source_id": "CPL-SRC-0028",
  "id_feeder_mk": "7b0c2a1e-1111-2222-3333-444455556666",
  "kode_mk": "TI101",
  "kode_prodi": null,
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f"
}

Ketentuan:
- Sebelum merancang, laporkan: jumlah tautan, CPMK tanpa MK, MK yang tidak punya ID Feeder, dan tautan yang CPMK-nya tidak ikut dikirim /api/cpmk.
- cpmk_source_id identik dengan source_id pada integrasi Rumusan CPMK. CPMK dan Mata Kuliah harus SUDAH ada di RAGI.
- id_feeder_mk adalah UUID Mata Kuliah di Neo Feeder; sertakan juga kode_mk. Jangan mengisi kode_prodi dengan UUID.
- MK harus satu program studi dan satu kurikulum dengan CPMK; yang berbeda akan dilewati. Jangan memindahkan atau menebak pasangan sendiri, laporkan.
- RAGI hanya MENAMBAH tautan; tautan yang hilang dari respons tidak dilepas.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    /** Lima referensi RPS berbagi kontrak yang sama; hanya `tipe` tujuan yang berbeda. */
    private function rpsReferensiEntries(): array
    {
        $fields = [
            'source_id' => 'ID stabil data di sistem sumber (maks 100), unik per jenis referensi.',
            'kode' => 'Kode unik per prodi (maks 50). Penentu identitas utama setelah source_id; sangat disarankan.',
            'nama' => 'Nama referensi (maks 255). Wajib untuk data baru; bila dikirim tidak boleh kosong.',
            'deskripsi' => 'Deskripsi (opsional).',
            'kode_prodi' => 'Kode program studi. Kosongkan bila berlaku untuk semua prodi.',
            'id_feeder_prodi' => 'UUID prodi di Neo Feeder. Fallback kode_prodi.',
            'is_active' => 'Status aktif (boolean, opsional).',
        ];
        $properties = [];
        foreach (array_keys($fields) as $field) {
            $properties[$field] = ['type' => $field === 'is_active' ? 'boolean' : 'string'];
        }
        $entries = [];
        foreach ([
            'jenis_pembelajaran' => ['syncRpsJenisPembelajaran', 'Jenis Pembelajaran RPS'],
            'bentuk' => ['syncRpsBentuk', 'Bentuk Pembelajaran RPS'],
            'metode' => ['syncRpsMetode', 'Metode Pembelajaran RPS'],
            'kriteria' => ['syncRpsKriteria', 'Kriteria Penilaian RPS'],
            'komponen' => ['syncRpsKomponen', 'Komponen Evaluasi RPS'],
        ] as $tipe => [$handler, $label]) {
            $entries[] = [
                'key' => "siakad_obe_rps_{$tipe}",
                'required_permission' => 'siakad.kurikulum.manage',
                'sync_handler' => $handler,
                'name' => "Sinkronisasi {$label} OBE",
                'module' => 'siakad',
                'display_module' => 'obe',
                'http_method' => 'GET',
                'description' => "Menarik referensi {$label} dari custom API. Data tanpa program studi berlaku untuk semua prodi.",
                'source_type' => 'custom_api',
                'supported_sources' => ['custom_api'],
                'source_schemas' => [
                    'custom_api' => [
                        'source' => 'Custom API (kontrak ditetapkan sistem ini)',
                        'connection_managed' => false,
                        'target_entity' => "obe_rps_{$tipe}",
                        'fields' => $fields,
                    ],
                ],
                'expected_schema' => [
                    'type' => 'object',
                    'description' => "Respons paginasi {$label}: {data: [...], pagination: {current_page, total_pages}}.",
                    'properties' => [
                        'data' => [
                            'type' => 'array',
                            'items' => ['type' => 'object', 'properties' => $properties, 'required' => ['nama']],
                        ],
                    ],
                ],
                'auth_type' => 'bearer',
                'is_active' => true,
            ];
        }

        return $entries;
    }

    private function rpsReferensiSourcePrompt(string $name, array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi "{$name}" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk referensi ini saja (satu endpoint per jenis referensi). Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "REF-SRC-0001",
  "kode": "REF-0001",
  "nama": "Contoh nama referensi",
  "deskripsi": "Penjelasan singkat",
  "kode_prodi": null,
  "id_feeder_prodi": null,
  "is_active": true
}

Ketentuan:
- Sebelum merancang, laporkan: jumlah data, apakah datanya per program studi atau berlaku umum, dan apakah ada kode atau nama yang berulang.
- source_id stabil dan tidak berubah. nama wajib. Jangan menggabungkan atau mengganti nama data sendiri, laporkan dulu.
- KIRIM kode pada setiap data. RAGI memakai kode sebagai penentu identitas (setelah source_id) karena lebih spesifik daripada nama; nama hanya cadangan untuk data lama yang belum berkode.
- kode unik per program studi (maks 50), stabil walau nama diedit, dan tidak dipakai ulang untuk data lain. Bila sumber tidak punya kolom kode, turunkan dari ID database (contoh: BPB-0001) dan laporkan aturannya. Kode asli dari prodi tetap dipakai.
- Kode tampil di pilihan form RPS sebagai "[kode] nama".
- Data tanpa kode_prodi dan id_feeder_prodi berlaku untuk semua program studi. Jangan mengisi kode_prodi dengan UUID.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI. RAGI tidak menghapus data yang hilang dari respons.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function rpsDokumenSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi "Kelola Dokumen RPS" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET. Satu item = satu dokumen RPS lengkap dengan rencana pertemuan mingguannya di properti mingguan. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "RPS-SRC-0001",
  "kode_rps": "RPS-TI101-2026",
  "tahun_ajaran": "2026/2027",
  "semester": 1,
  "tanggal_penyusunan": "2026-08-20",
  "kode_mk": "TI101",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f",
  "kode_jenis_pembelajaran": "JPB-0003",
  "nidn_pengembang": "0600000000",
  "nidn_anggota": [],
  "nuptk_anggota": [],
  "deskripsi_singkat": "Ringkasan mata kuliah",
  "mata_kuliah_syarat": "-",
  "status": "draft",
  "pustaka_utama": "Penulis (2024). Judul buku.",
  "referensi": [{ "tipe": "metode", "kode": "C", "nama": "Ceramah" }],
  "cpmk": [
    {
      "kode_cpmk": "CPMK-1",
      "deskripsi": "Mampu menjelaskan konsep dasar",
      "cpl_source_id": "CPL-SRC-0001",
      "sub_cpmk": [{ "kode_sub_cpmk": "SUB-CPMK-1", "deskripsi": "Mampu menjelaskan ruang lingkup" }]
    }
  ],
  "rubrik": [],
  "mingguan": [
    {
      "minggu_ke": 1,
      "kode_jenis_pertemuan": "JPB-0001",
      "kode_sub_cpmk": ["SUB-CPMK-1"],
      "kemampuan_akhir": "Mampu menjelaskan konsep dasar",
      "topik_materi": "Pengantar",
      "sub_topik_materi": "Ruang lingkup",
      "aktivitas_luring": [{ "kode_bentuk": "BPB-0001", "kode_metode": "C", "waktu_menit": 100 }],
      "aktivitas_daring": [],
      "kode_komponen": "KEV-0001",
      "kode_kriteria": "KRP-0001",
      "teknik_penilaian": "Tes tulis",
      "bobot_penilaian": 5
    }
  ]
}

Ketentuan:
- Sebelum merancang, laporkan: jumlah dokumen, jumlah per tahun ajaran, apakah ada mata kuliah dengan lebih dari satu RPS pada tahun ajaran yang sama, field mana yang tidak dimiliki sumber, apakah isinya memakai HTML, dan teks terpanjang per field.
- source_id stabil dan tidak berubah. tahun_ajaran berformat 2026/2027. Satu mata kuliah hanya boleh satu RPS per tahun ajaran; jangan memilih atau menggabungkan sendiri, laporkan.
- Mata kuliah harus SUDAH ada di RAGI, dikenali lewat id_feeder_mk, atau kode_mk di dalam kurikulum yang dikirim.
- Rujuk Jenis Pembelajaran lewat kode_jenis_pembelajaran (kode yang sama persis dengan integrasi Jenis Pembelajaran), bukan hanya nama. Integrasi Jenis Pembelajaran dijalankan lebih dulu.
- Dosen dikenali lewat NIDN, dengan cadangan NUPTK: field nidn_* boleh diisi NUPTK bila dosen tidak punya NIDN (anggota juga boleh lewat nuptk_anggota). Jangan kirim NIK. Nomor yang tidak dikenal diabaikan; jangan mengarang nomor. Kirim null hanya bila memang ingin mengosongkan.
- mingguan: satu objek per minggu_ke (1 sampai 16), tidak boleh ganda dalam satu RPS. Laporkan bila sumber punya beberapa baris untuk satu minggu atau satu baris untuk beberapa minggu.
- Rujukan di mingguan WAJIB memakai kode yang sama persis dengan integrasi referensinya: kode_jenis_pertemuan (Jenis Pembelajaran, atau "uts"/"uas"), kode_bentuk, kode_metode, kode_komponen, kode_kriteria. Jalankan kelima integrasi referensi lebih dulu. Jangan mengirim nama sebagai pengganti kode.
- SATU dokumen RPS harus membawa semua isinya: CPMK mata kuliah beserta Sub-CPMK (cpmk), rubrik yang dipakai (rubrik), referensi yang dipakai (referensi), pustaka (satu judul per baris), dan seluruh minggu. kode_sub_cpmk dan kode_rubrik di mingguan merujuk isi tersebut.
- Yang TIDAK dibuat dari RPS dan harus sudah ada: Program Studi, Mata Kuliah, Dosen, dan CPL. CPL dirujuk lewat cpl_source_id atau kode_cpl.
- kode_cpmk unik per mata kuliah, kode_sub_cpmk unik per CPMK, kode_rubrik unik se-institusi. Laporkan data yang tidak punya kode atau berulang.
- Minggu atau field yang tidak dikirim tidak mengubah dan tidak menghapus data di RAGI.
- status diisi dari status persetujuan RPS yang sebenarnya: disetujui bila sudah disetujui, selain itu draft. RPS yang sudah ada di RAGI akan naik menjadi disetujui, tidak pernah diturunkan. RPS yang sudah disetujui di RAGI tidak diubah lagi.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI. RAGI tidak menghapus data yang hilang dari respons.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function bahanKajianSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi master OBE "Perumusan Bahan Kajian" dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar Bahan Kajian per program studi. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "source_id": "BK-SRC-0001",
  "kode_bk": "BK-01",
  "nama_bk": "Rekayasa Perangkat Lunak",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7",
  "kode_kurikulum": "PDDIKTI-80e92f48-aedb-4846-a822-55b76baccd7f",
  "id_feeder_kurikulum": "80e92f48-aedb-4846-a822-55b76baccd7f",
  "nidn_koordinator": "0011223344",
  "deskripsi": "Prinsip, proses, dan metode pengembangan perangkat lunak."
}

Ketentuan:
- Bahan kajian SELALU milik satu program studi: kode_prodi atau id_feeder_prodi wajib terisi dan harus cocok; baris tanpa prodi atau dengan prodi tidak dikenal dilewati.
- Program studi dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu. Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
- source_id harus stabil dan tidak berubah untuk bahan kajian yang sama (maks 100 karakter). Minimal salah satu dari source_id atau kode_bk harus ada. kode_bk (maks 50) wajib untuk bahan kajian baru dan unik per program studi.
- nama_bk wajib diisi (maks 255 karakter).
- Kurikulum opsional: kode_kurikulum dicoba lebih dulu, lalu id_feeder_kurikulum; keduanya harus milik program studi yang sama. Terisi tetapi tidak ditemukan = baris dilewati.
- nidn_koordinator opsional. Bila tidak ditemukan di RAGI, nilainya diabaikan (koordinator yang sudah ada dipertahankan) dan baris tetap disimpan.
- Relasi Bahan Kajian ke CPL dan Mata Kuliah tidak ikut dalam payload ini.
- Field opsional yang tidak dikirim tidak mengubah data di RAGI; kirim null hanya bila memang ingin mengosongkan nilainya. RAGI tidak menghapus data yang hilang dari respons.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function pemetaanCplPlSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi pemetaan "CPL - Profil Lulusan (PL)" OBE dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar tautan antara Profil Lulusan dan CPL. SATU BARIS = SATU TAUTAN (satu pasangan PL dan CPL); jangan mengirim array CPL di dalam satu baris PL. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "pl_source_id": "PL-SRC-0001",
  "kode_pl": "PL-01",
  "cpl_source_id": "CPL-SRC-0003",
  "kode_cpl": "CPL-03",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7"
}

Ketentuan:
- Profil Lulusan dan CPL harus SUDAH disinkronkan lebih dulu ke RAGI (integrasi Profil Lulusan dan Perumusan CPL). Tautan ke PL/CPL yang belum ada dilewati.
- Cara mengenali PL: pl_source_id (source_id PL yang sama dengan yang dikirim pada integrasi Profil Lulusan), atau kode_pl. Cara mengenali CPL: cpl_source_id atau kode_cpl. Source_id diprioritaskan bila dikirim. Minimal satu pengenal per sisi.
- Program studi wajib dikirim bila salah satu sisi hanya memakai kode (kode_pl atau kode_cpl tanpa source_id), karena kode hanya unik per program studi. Dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu. Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
- PL dan CPL dalam satu tautan harus berasal dari program studi yang sama; bila berbeda, baris dilewati.
- RAGI hanya MENAMBAH tautan. Tautan yang sudah ada tidak diubah, dan tautan yang hilang dari respons TIDAK dilepas.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }

    private function pemetaanCplBkSourcePrompt(array $expectedSchema): string
    {
        $schema = json_encode($expectedSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
Saya sedang menyiapkan integrasi pemetaan "CPL - Bahan Kajian (BK)" OBE dari sistem sumber ke modul SIAKAD/OBE RAGI. Kontrak data ditetapkan oleh sistem RAGI; sistem sumber yang menyesuaikan.

Bantu siapkan endpoint API sumber yang read-only dengan method GET untuk mengambil daftar tautan antara Bahan Kajian dan CPL. SATU BARIS = SATU TAUTAN (satu pasangan BK dan CPL); jangan mengirim array CPL di dalam satu baris BK. Ikuti kontrak data berikut:
{$schema}

Contoh satu data:
{
  "bk_source_id": "BK-SRC-0001",
  "kode_bk": "BK-01",
  "cpl_source_id": "CPL-SRC-0003",
  "kode_cpl": "CPL-03",
  "kode_prodi": "58302",
  "id_feeder_prodi": "ed1245dd-0afa-4f4b-aff3-965b8a2626e7"
}

Ketentuan:
- Bahan Kajian dan CPL harus SUDAH disinkronkan lebih dulu ke RAGI (integrasi Perumusan Bahan Kajian dan Perumusan CPL). Tautan ke BK/CPL yang belum ada dilewati.
- Cara mengenali BK: bk_source_id (source_id BK yang sama dengan yang dikirim pada integrasi Bahan Kajian), atau kode_bk. Cara mengenali CPL: cpl_source_id atau kode_cpl. Source_id diprioritaskan bila dikirim. Minimal satu pengenal per sisi.
- Program studi wajib dikirim bila salah satu sisi hanya memakai kode (kode_bk atau kode_cpl tanpa source_id), karena kode hanya unik per program studi. Dikirim lewat DUA field yang berbeda, jangan dicampur:
  * kode_prodi: KODE program studi (mis. "58302"). Dicoba lebih dulu. Jangan mengisi kode_prodi dengan UUID.
  * id_feeder_prodi: UUID prodi di Neo Feeder. Fallback bila kode_prodi tidak ditemukan atau ambigu. Sertakan keduanya bila tersedia; jangan mengarang kode atau UUID.
- BK dan CPL dalam satu tautan harus berasal dari program studi yang sama; bila berbeda, baris dilewati.
- RAGI hanya MENAMBAH tautan. Tautan yang sudah ada tidak diubah, dan tautan yang hilang dari respons TIDAK dilepas.
- Kembalikan JSON berupa objek dengan properti data berisi array, dan pagination {current_page, total_pages}. Dukung parameter page dan per_page (maks 100).
- Jelaskan URL endpoint, format autentikasi (Bearer atau X-API-KEY), serta contoh respons sukses dan error. Balas HTTP 4xx/5xx untuk error, jangan HTTP 200.
- Jangan melakukan perubahan atau impor data ke database tujuan; berikan rancangan dan hasil validasi terlebih dahulu.
PROMPT;
    }
}
