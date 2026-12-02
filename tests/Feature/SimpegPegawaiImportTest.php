<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SimpegPegawaiImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected UnitKerja $unitKerja;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->admin = User::factory()->create([
            'id' => 1,
            'username' => 'superadmin',
            'email' => 'admin@campus.ac.id',
        ]);

        $this->unitKerja = UnitKerja::create([
            'nama' => 'Fakultas Ilmu Komputer',
            'kode' => 'FIK',
            'tipe' => 'fakultas',
            'is_active' => true,
        ]);

        \App\Models\Simpeg\JabatanFungsionalAkademik::create([
            'nama' => 'Lektor',
            'angka_kredit_min' => 200,
            'angka_kredit_max' => 300,
        ]);

        \App\Models\ShiftTemplate::create([
            'name' => 'Shift Reguler',
            'is_active' => true,
        ]);

        \App\Models\OfficeLocation::create([
            'name' => 'Kampus Utama',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'radius_meters' => 100,
            'is_active' => true,
        ]);

        Role::firstOrCreate(['slug' => 'dosen'], ['name' => 'Dosen']);
        Role::firstOrCreate(['slug' => 'tendik'], ['name' => 'Tenaga Kependidikan']);
    }

    public function test_can_download_pegawai_template_xlsx()
    {
        $response = $this->actingAs($this->admin, 'api')
            ->get('/api/simpeg/pegawai/template');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $temp = tempnam(sys_get_temp_dir(), 'test_dl_') . '.xlsx';
        file_put_contents($temp, $response->getContent());

        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
        $spreadsheet = $reader->load($temp);

        $this->assertEquals(2, $spreadsheet->getSheetCount());
        $this->assertEquals('Template Impor Pegawai', $spreadsheet->getSheet(0)->getTitle());
        $this->assertEquals('Referensi Data Master', $spreadsheet->getSheet(1)->getTitle());

        $headerA1 = $spreadsheet->getSheet(0)->getCell('A1')->getValue();
        $this->assertEquals('nidn', $headerA1);

        @unlink($temp);
    }

    public function test_can_download_pegawai_template_csv()
    {
        $response = $this->actingAs($this->admin, 'api')
            ->get('/api/simpeg/pegawai/template?format=csv');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('nip,nik,gelar_depan,nama_lengkap', $response->getContent());
    }

    public function test_can_import_pegawai_from_csv_and_auto_creates_sso_users_with_indonusa_password()
    {
        $csvContent = "\xEF\xBB\xBF" .
            "nip,nik,nama_lengkap,email,telepon,jenis_kelamin,tempat_lahir,tanggal_lahir,jenis_pegawai,status_kepegawaian,unit_kerja,jabatan,tanggal_masuk,alamat\n" .
            "198801012015011001,3271010101880001,Budi Santoso M.T.,budi.santoso@campus.ac.id,081234567891,L,Bandung,1988-01-01,dosen,tetap_yayasan,Fakultas Ilmu Komputer,Dosen,2015-01-01,Jl. Suci No. 1\n" .
            "199002022018022002,3271010202900002,Dewi Lestari S.E.,dewi.lestari@campus.ac.id,081234567892,P,Jakarta,1990-02-02,tendik,kontrak,Fakultas Ilmu Komputer,Staf,2018-02-01,Jl. Riau No. 2\n";

        $file = UploadedFile::fake()->createWithContent('data_pegawai.csv', $csvContent);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 2,
                    'success' => 2,
                    'failed' => 0,
                ],
            ]);

        // Verifikasi User SSO Budi Santoso (Dosen)
        $userBudi = User::where('email', 'budi.santoso@campus.ac.id')->first();
        $this->assertNotNull($userBudi);
        $this->assertTrue(Hash::check('indonusa', $userBudi->password));
        $this->assertTrue($userBudi->is_verified);
        $this->assertTrue($userBudi->hasRole('dosen'));

        // Verifikasi Simpeg Pegawai Budi
        $pegawaiBudi = Pegawai::where('nip', '198801012015011001')->first();
        $this->assertNotNull($pegawaiBudi);
        $this->assertEquals($userBudi->id, $pegawaiBudi->user_id);
        $this->assertEquals('Budi Santoso M.T.', $pegawaiBudi->nama_lengkap);

        // Verifikasi User SSO Dewi Lestari (Tendik)
        $userDewi = User::where('email', 'dewi.lestari@campus.ac.id')->first();
        $this->assertNotNull($userDewi);
        $this->assertTrue(Hash::check('indonusa', $userDewi->password));
        $this->assertTrue($userDewi->is_verified);
        $this->assertTrue($userDewi->hasRole('tendik'));
    }

    public function test_can_import_pegawai_from_xlsx_with_master_dropdown_columns()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Impor Pegawai');

        $headers = \App\Services\Simpeg\PegawaiImportService::COLUMNS;
        foreach ($headers as $idx => $header) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", $header);
        }

        $rowDosen = [
            '0415018599', // nidn
            '3560763664230099', // nuptk
            '198501152010121099', // nip
            '3271011501850099', // nik
            'Dr. Ir.', // gelar_depan
            'Fajar Nugraha', // nama_lengkap
            'M.Kom.', // gelar_belakang
            'L', // jenis_kelamin
            'Bandung', // tempat_lahir
            '1985-01-15', // tanggal_lahir
            'Islam', // agama
            'fajar.nugraha@campus.ac.id', // email
            '081299998888', // telepon
            'Jl. Sukajadi No. 99', // alamat
            'dosen', // jenis_pegawai
            'tetap_yayasan', // status_kepegawaian
            'Fakultas Ilmu Komputer', // unit_kerja
            'Dosen', // jabatan
            'Lektor', // jabatan_fungsional
            'Shift Reguler', // shift_kerja
            'Kampus Utama', // lokasi_presensi
            '2015-08-01', // tanggal_masuk
            'Bank Mandiri', // nama_bank
            '1310099999999', // nomor_rekening
            'Fajar Nugraha', // nama_rekening
        ];

        foreach ($rowDosen as $idx => $val) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit("{$colLetter}2", $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'test_import_') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tempFile);

        $uploadedFile = new UploadedFile(
            $tempFile,
            'import_pegawai.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $uploadedFile,
            ]);

        @unlink($tempFile);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 1,
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $pegawai = Pegawai::where('nip', '198501152010121099')->first();
        $this->assertNotNull($pegawai);
        $this->assertEquals('Fajar Nugraha', $pegawai->nama_lengkap);
        $this->assertEquals('Dr. Ir.', $pegawai->gelar_depan);
        $this->assertEquals('M.Kom.', $pegawai->gelar_belakang);
        $this->assertEquals('Islam', $pegawai->agama);
        $this->assertEquals($this->unitKerja->id, $pegawai->unit_kerja_id);

        $jad = \App\Models\Simpeg\JabatanFungsionalAkademik::where('nama', 'Lektor')->first();
        $this->assertEquals($jad->id, $pegawai->jabatan_fungsional_id);

        $shift = \App\Models\ShiftTemplate::where('name', 'Shift Reguler')->first();
        $this->assertEquals($shift->id, $pegawai->shift_template_id);

        $location = \App\Models\OfficeLocation::where('name', 'Kampus Utama')->first();
        $this->assertEquals($location->id, $pegawai->office_location_id);

        $this->assertEquals('Bank Mandiri', $pegawai->nama_bank);
        $this->assertEquals('1310099999999', $pegawai->nomor_rekening);
        $this->assertEquals('Fajar Nugraha', $pegawai->nama_rekening);
    }

    public function test_manual_store_pegawai_auto_creates_sso_user_with_indonusa_password()
    {
        $shift = \App\Models\ShiftTemplate::create([
            'name' => 'Shift Reguler Pagi',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);

        $payload = [
            'nama_lengkap' => 'Rian Hidayat, M.Si.',
            'nip' => '199505052020051003',
            'nidn' => '0405059501',
            'nuptk' => '3271010505950001',
            'nik' => '3271010505950003',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'unit_kerja_id' => $this->unitKerja->id,
            'email' => 'rian.hidayat@campus.ac.id',
            'tanggal_masuk' => '2020-05-01',
            'shift_template_id' => $shift->id,
            'status' => 'aktif',
        ];

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'nama_lengkap' => 'Rian Hidayat, M.Si.',
                    'nip' => '199505052020051003',
                ],
            ]);

        $createdPegawai = Pegawai::where('nip', '199505052020051003')->first();
        $this->assertNotNull($createdPegawai);
        $this->assertNotNull($createdPegawai->user_id);

        $createdUser = User::find($createdPegawai->user_id);
        $this->assertNotNull($createdUser);
        $this->assertEquals('rian.hidayat@campus.ac.id', $createdUser->email);
        $this->assertTrue(Hash::check('indonusa', $createdUser->password));
        $this->assertTrue($createdUser->is_verified);
        $this->assertTrue($createdUser->hasRole('dosen'));
    }

    public function test_can_import_pegawai_with_empty_columns_and_does_not_set_default_values()
    {
        $csvContent = "\xEF\xBB\xBF" .
            "nip,nik,nama_lengkap,email,telepon,jenis_kelamin,tempat_lahir,tanggal_lahir,jenis_pegawai,status_kepegawaian,unit_kerja,jabatan,tanggal_masuk,alamat\n" .
            ",,Hendri Wijaya,,,,,,,,,,,\n";

        $file = UploadedFile::fake()->createWithContent('data_pegawai_minimal.csv', $csvContent);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 1,
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $pegawai = Pegawai::where('nama_lengkap', 'Hendri Wijaya')->first();
        $this->assertNotNull($pegawai);
        $this->assertNull($pegawai->nip);
        $this->assertNull($pegawai->nik);
        $this->assertNull($pegawai->jenis_kelamin);
        $this->assertNull($pegawai->jenis_pegawai);
        $this->assertNull($pegawai->status_kepegawaian);
        $this->assertNull($pegawai->unit_kerja_id);
        $this->assertNull($pegawai->tanggal_masuk);
        $this->assertNull($pegawai->agama);
        $this->assertNull($pegawai->telepon);
        $this->assertNull($pegawai->alamat);

        // Pastikan akun SSO tetap dibuat dengan default password indonusa
        $user = User::find($pegawai->user_id);
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('indonusa', $user->password));
        $this->assertTrue($user->is_verified);
        // Karena jenis_pegawai kosong, tidak ada role dosen/tendik yang otomatis dipaksakan
        $this->assertFalse($user->hasRole('dosen'));
        $this->assertFalse($user->hasRole('tendik'));
    }

    public function test_import_pegawai_recognizes_pegawai_value_as_tendik_and_handles_spaced_headers()
    {
        // Simulasi berkas dengan header berspasi dan jenis pegawai bertuliskan 'pegawai'
        $csvContent = "\xEF\xBB\xBF" .
            "NIP,NIK,Nama Lengkap,Email,Jenis Kelamin,Jenis Pegawai,Status Kepegawaian,Unit Kerja\n" .
            "199303032019032003,3271010303930003,Bambang Supriyanto,bambang@campus.ac.id,Laki-laki,Pegawai,Tetap,Fakultas Ilmu Komputer\n";

        $file = UploadedFile::fake()->createWithContent('pegawai_tendik.csv', $csvContent);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 1,
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $pegawai = Pegawai::where('nip', '199303032019032003')->first();
        $this->assertNotNull($pegawai);
        $this->assertEquals('Bambang Supriyanto', $pegawai->nama_lengkap);
        $this->assertEquals('tendik', $pegawai->jenis_pegawai); // Wajib 'tendik', bukan 'dosen'!
        $this->assertEquals('L', $pegawai->jenis_kelamin);
        $this->assertEquals('tetap_yayasan', $pegawai->status_kepegawaian);
        $this->assertEquals($this->unitKerja->id, $pegawai->unit_kerja_id);

        $user = User::find($pegawai->user_id);
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('tendik'));
        $this->assertFalse($user->hasRole('dosen'));
        $this->assertEquals('Bambang Supriyanto', $user->name);
        $this->assertDatabaseHas('core_users', [
            'id' => $user->id,
            'name' => 'Bambang Supriyanto',
        ]);
    }

    public function test_import_pegawai_rejects_duplicate_nidn_and_nuptk_in_file_and_against_db()
    {
        // 1. Buat pegawai awal dengan NIDN dan NUPTK tertentu di DB
        Pegawai::create([
            'nama_lengkap' => 'Prof. Haryanto',
            'nidn' => '0412345601',
            'nuptk' => '9876543210123456',
            'nip' => '198001012005011001',
            'jenis_pegawai' => 'dosen',
            'status' => 'aktif',
        ]);

        // 2. Berkas impor:
        // - Baris 1: Mencoba memakai NIDN yang sudah ada di database (harus ditolak)
        // - Baris 2: Data valid dengan NIDN baru
        // - Baris 3: Mencoba memakai NIDN yang sama dengan Baris 2 di dalam berkas ini (harus ditolak karena duplikat)
        $csvContent = "\xEF\xBB\xBF" .
            "nidn,nuptk,nip,nama_lengkap,jenis_pegawai\n" .
            "0412345601,1111222233334444,198101012006011001,Dosen A,dosen\n" .
            "0499999901,2222333344445555,198202022007021002,Dosen B,dosen\n" .
            "0499999901,3333444455556666,198303032008031003,Dosen C,dosen\n";

        $file = UploadedFile::fake()->createWithContent('test_duplicate_nidn.csv', $csvContent);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 3,
                    'success' => 1,
                    'failed' => 2,
                ],
            ]);

        $responseData = $response->json('data');
        $this->assertCount(2, $responseData['errors']);
        $this->assertStringContainsString('NIDN \'0412345601\' sudah terdaftar', $responseData['errors'][0]);
        $this->assertStringContainsString('NIDN \'0499999901\' duplikat dengan baris #3', $responseData['errors'][1]);

        // Pastikan hanya Dosen B yang tersimpan
        $this->assertDatabaseHas('simpeg_pegawai', ['nama_lengkap' => 'Dosen B', 'nidn' => '0499999901']);
        $this->assertDatabaseMissing('simpeg_pegawai', ['nama_lengkap' => 'Dosen A']);
        $this->assertDatabaseMissing('simpeg_pegawai', ['nama_lengkap' => 'Dosen C']);
    }

    public function test_import_pegawai_sanitizes_dash_and_zero_placeholders_without_collision()
    {
        // Simulasi jika beberapa baris memiliki placeholder "-" atau "0" pada NIDN/NUPTK/NIP
        $csvContent = "\xEF\xBB\xBF" .
            "nidn,nuptk,nip,nama_lengkap,jenis_pegawai\n" .
            "-,0,-,Staf Pertama,tendik\n" .
            "none,-,0,Staf Kedua,tendik\n";

        $file = UploadedFile::fake()->createWithContent('test_placeholders.csv', $csvContent);

        $response = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', [
                'file' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 2,
                    'success' => 2,
                    'failed' => 0,
                ],
            ]);

        $staf1 = Pegawai::where('nama_lengkap', 'Staf Pertama')->first();
        $staf2 = Pegawai::where('nama_lengkap', 'Staf Kedua')->first();

        $this->assertNotNull($staf1);
        $this->assertNotNull($staf2);
        $this->assertNull($staf1->nidn);
        $this->assertNull($staf1->nuptk);
        $this->assertNull($staf1->nip);
        $this->assertNull($staf2->nidn);
        $this->assertNull($staf2->nuptk);
        $this->assertNull($staf2->nip);
    }

    public function test_ensure_sso_user_populates_and_syncs_core_users_name_with_pegawai_nama_lengkap()
    {
        $pegawaiService = app(\App\Services\Simpeg\PegawaiService::class);
        $shift = \App\Models\ShiftTemplate::first();

        // 1. Tambah Pegawai baru
        $pegawai = $pegawaiService->create([
            'nama_lengkap' => 'Prof. Ir. Hendra Gunawan, Ph.D.',
            'nip' => '198701012015011001',
            'nidn' => '0401018701',
            'nuptk' => '1234567890123456',
            'jenis_pegawai' => 'dosen',
            'tanggal_masuk' => '2020-01-01',
            'shift_template_id' => $shift->id,
            'status' => 'aktif',
        ]);

        $this->assertNotNull($pegawai->user_id);
        $user = User::find($pegawai->user_id);
        $this->assertNotNull($user);

        // Verifikasi fisik di database bahwa kolom 'name' tidak null dan terisi nama_lengkap
        $this->assertEquals('Prof. Ir. Hendra Gunawan, Ph.D.', $user->name);
        $this->assertDatabaseHas('core_users', [
            'id' => $user->id,
            'name' => 'Prof. Ir. Hendra Gunawan, Ph.D.',
            'username' => '0401018701',
        ]);

        // 2. Update nama_lengkap pegawai, pastikan core_users.name juga tersinkronisasi
        $pegawaiService->update($pegawai, [
            'nama_lengkap' => 'Prof. Dr. Ir. Hendra Gunawan, M.Sc., Ph.D.',
        ]);

        $user->refresh();
        $this->assertEquals('Prof. Dr. Ir. Hendra Gunawan, M.Sc., Ph.D.', $user->name);
        $this->assertDatabaseHas('core_users', [
            'id' => $user->id,
            'name' => 'Prof. Dr. Ir. Hendra Gunawan, M.Sc., Ph.D.',
        ]);
    }

    public function test_deleted_pegawai_is_hard_deleted_and_can_be_reimported(): void
    {
        $pegawaiService = app(\App\Services\Simpeg\PegawaiService::class);
        $pegawai = $pegawaiService->create([
            'nama_lengkap' => 'Damar Ageng Fadilah',
            'nip' => '230626184',
            'email' => 'damar@campus.ac.id',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);
        $oldUserId = $pegawai->user_id;

        $deleteResponse = $this->actingAs($this->admin, 'api')
            ->deleteJson("/api/simpeg/pegawai/{$pegawai->id}");
        $deleteResponse->assertStatus(200);

        $this->assertDatabaseMissing('simpeg_pegawai', ['id' => $pegawai->id]);
        $this->assertDatabaseMissing('core_users', ['id' => $oldUserId]);

        $csvContent = "\xEF\xBB\xBF" .
            "nidn,nuptk,nip,nama_lengkap,email,jenis_pegawai,status_kepegawaian\n" .
            ",,230626184,Damar Ageng Fadilah,damar@campus.ac.id,tendik,tetap_yayasan\n";

        $file = UploadedFile::fake()->createWithContent('reimport_tendik.csv', $csvContent);

        $importResponse = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', ['file' => $file]);

        $importResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 1,
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $this->assertDatabaseHas('simpeg_pegawai', [
            'nip' => '230626184',
            'nama_lengkap' => 'Damar Ageng Fadilah',
            'deleted_at' => null,
        ]);
    }

    public function test_import_pegawai_purges_stale_soft_deleted_records_on_reimport(): void
    {
        $staleUser = User::factory()->create([
            'username' => '230726185',
            'email' => 'yudha@campus.ac.id',
        ]);
        $stalePegawai = Pegawai::create([
            'user_id' => $staleUser->id,
            'nip' => '230726185',
            'nama_lengkap' => 'Yudha Lama',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);
        // Simulasi data terhapus dengan mekanisme soft-delete sebelumnya
        $stalePegawai->delete();
        $this->assertSoftDeleted('simpeg_pegawai', ['id' => $stalePegawai->id]);

        $csvContent = "\xEF\xBB\xBF" .
            "nidn,nuptk,nip,nama_lengkap,email,jenis_pegawai,status_kepegawaian\n" .
            ",,230726185,Yudha Wahyu Yulianto,yudha@campus.ac.id,tendik,tetap_yayasan\n";

        $file = UploadedFile::fake()->createWithContent('reimport_stale.csv', $csvContent);

        $importResponse = $this->actingAs($this->admin, 'api')
            ->postJson('/api/simpeg/pegawai/import', ['file' => $file]);

        $importResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'total' => 1,
                    'success' => 1,
                    'failed' => 0,
                ],
            ]);

        $this->assertDatabaseMissing('simpeg_pegawai', ['id' => $stalePegawai->id]);
        $this->assertDatabaseHas('simpeg_pegawai', [
            'nip' => '230726185',
            'nama_lengkap' => 'Yudha Wahyu Yulianto',
            'deleted_at' => null,
        ]);
    }
}


