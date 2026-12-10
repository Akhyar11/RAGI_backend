<?php

namespace Tests\Feature;

use App\Jobs\SyncPddiktiNilaiJob;
use App\Models\IamApiIntegration;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\IAM\ApiIntegrationSyncException;
use App\Services\IAM\NilaiHistorisIntegrationSyncService;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Sync nilai historis (GetDetailNilaiPerkuliahanKelas) ke siakad_nilai_mahasiswa, menempel pada detail KRS historis.
 */
class PddiktiNilaiHistorisSyncTest extends TestCase
{
    use RefreshDatabase;

    private int $prodiId;
    private int $periodId;
    private int $kurikulumId;
    /** @var array<string, int> */
    private array $students = [];
    /** @var array<string, int> */
    private array $courses = [];
    /** @var array<string, int> "reg|mk" => krs_detail id */
    private array $details = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(IamApiIntegrationSeeder::class)->run();
        SystemSetting::set('feeder_url', 'https://feeder.example.test/ws/live2.php');
        SystemSetting::set('feeder_username', 'kampus-test');
        SystemSetting::set('feeder_password', 'credential-is-stored-centrally');

        $now = now();
        $this->prodiId = DB::table('siakad_program_studi')->insertGetId([
            'kode_prodi' => '48401', 'nama' => 'D3 Farmasi', 'jenjang' => 'D3', 'id_feeder' => 'prodi-uuid',
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->periodId = DB::table('siakad_tahun_akademik')->insertGetId([
            'kode' => '20211', 'nama' => '20211', 'tahun_mulai' => 2021, 'tahun_selesai' => 2022, 'id_feeder' => '20211',
            'is_active' => false, 'mode_penilaian' => 'persentase', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->kurikulumId = DB::table('siakad_kurikulum')->insertGetId([
            'program_studi_id' => $this->prodiId, 'kode' => 'KUR-1', 'nama' => 'Kurikulum', 'tahun_berlaku' => 2020,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['mk-a' => 2, 'mk-b' => 3] as $uuid => $sks) {
            $this->courses[$uuid] = DB::table('siakad_mata_kuliah')->insertGetId([
                'kurikulum_id' => $this->kurikulumId, 'kode_mk' => strtoupper($uuid), 'nama' => 'MK ' . strtoupper($uuid),
                'sks_teori' => $sks, 'sks_praktik' => 0, 'total_sks' => $sks, 'semester_anjuran' => 1, 'tipe' => 'wajib',
                'is_active' => true, 'id_feeder' => $uuid, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (['reg-1', 'reg-2'] as $reg) {
            $this->students[$reg] = DB::table('siakad_mahasiswa')->insertGetId([
                'program_studi_id' => $this->prodiId, 'nim' => 'N-' . $reg, 'nama_lengkap' => "Mahasiswa {$reg}", 'angkatan' => 2021,
                'status' => 'A', 'id_feeder_riwayat' => $reg, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $krsId = DB::table('siakad_krs')->insertGetId([
                'mahasiswa_id' => $this->students[$reg], 'tahun_akademik_id' => $this->periodId, 'total_sks_diambil' => 5,
                'status' => 'dikunci', 'locked_by_keuangan' => false, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (array_keys($this->courses) as $mk) {
                $this->details["{$reg}|{$mk}"] = DB::table('siakad_krs_detail')->insertGetId([
                    'krs_id' => $krsId, 'kelas_id' => null, 'mata_kuliah_id' => $this->courses[$mk], 'status' => 'aktif',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        // Skala standar lokal: A = 4, B = 3.
        foreach ([['A', 4, 85, 100], ['B', 3, 70, 84.99]] as [$huruf, $bobot, $bawah, $atas]) {
            DB::table('siakad_skala_nilai')->insert([
                'program_studi_id' => null, 'nilai_huruf' => $huruf, 'bobot_indeks' => $bobot, 'batas_bawah' => $bawah,
                'batas_atas' => $atas, 'is_lulus' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function integration(): IamApiIntegration
    {
        return IamApiIntegration::where('key', 'siakad_nilai')->firstOrFail();
    }

    private function nilaiRow(string $reg, string $matkul, string $huruf = 'A', string $indeks = '4.00', string $angka = '90.00', string $kelas = 'kelas-1'): array
    {
        return ['id_prodi' => 'prodi-uuid', 'id_semester' => '20211', 'id_matkul' => $matkul, 'kode_mata_kuliah' => strtoupper($matkul),
            'id_kelas_kuliah' => $kelas, 'id_registrasi_mahasiswa' => $reg, 'nim' => 'N-' . $reg,
            'nilai_angka' => $angka, 'nilai_indeks' => $indeks, 'nilai_huruf' => $huruf];
    }

    /** @var callable(string, int): array */
    private $rowsFor;
    private ?array $recorded = [];
    private bool $faked = false;

    /**
     * Http::fake mengutamakan stub pertama, jadi stub didaftarkan sekali dan membaca callable terbaru.
     *
     * @param callable(string $periode, int $offset): array $rowsFor
     */
    private function fakeFeeder(callable $rowsFor, array &$requests = []): void
    {
        $this->rowsFor = $rowsFor;
        $requests = [];
        $this->recorded = &$requests;
        if (!$this->faked) {
            $this->faked = true;
            Http::fake([
                'https://feeder.example.test/ws/live2.php' => function (Request $request) {
                    $payload = json_decode($request->body(), true);
                    $act = $payload['act'] ?? null;
                    if ($act === 'GetToken') {
                        return Http::response(['error_code' => 0, 'data' => ['token' => 'runtime-feeder-token']], 200);
                    }
                    $this->recorded[] = $payload;
                    if ($act !== 'GetDetailNilaiPerkuliahanKelas') {
                        return Http::response(['error_code' => 1, 'error_desc' => 'Action tidak diharapkan'], 200);
                    }
                    preg_match("/id_semester='([^']*)'/", (string) ($payload['filter'] ?? ''), $m);

                    return Http::response(['error_code' => 0, 'data' => ($this->rowsFor)($m[1] ?? '', (int) ($payload['offset'] ?? 0))], 200);
                },
            ]);
        }
    }

    private function process(array $rows, array &$requests = [], ?string $progressId = null): array
    {
        $this->fakeFeeder(fn (string $periode, int $offset) => $offset === 0 && $periode === '20211' ? $rows : [], $requests);

        return app(NilaiHistorisIntegrationSyncService::class)->processPddikti($this->integration(), $progressId);
    }

    private function nilai(string $reg, string $mk): ?object
    {
        return DB::table('siakad_nilai_mahasiswa')->where('krs_detail_id', $this->details["{$reg}|{$mk}"])->first();
    }

    public function test_registry_entry_documents_count_timeout_and_requests_use_filter_order_and_limit_500(): void
    {
        $schema = $this->integration()->source_schemas['pddikti'];
        $this->assertSame('GetDetailNilaiPerkuliahanKelas', $schema['action']);
        $this->assertSame('nilai', $schema['target_entity']);
        $this->assertStringContainsString('timeout', $schema['count_action_note']);

        $requests = [];
        $this->process([$this->nilaiRow('reg-1', 'mk-a')], $requests);

        $this->assertCount(1, $requests);
        $this->assertSame("id_semester='20211'", $requests[0]['filter']);
        $this->assertSame('id_registrasi_mahasiswa,id_matkul,id_kelas_kuliah', $requests[0]['order']);
        $this->assertSame(500, (int) $requests[0]['limit']);
        $this->assertSame(0, (int) $requests[0]['offset']);
        $this->assertSame([], array_values(array_filter($requests, fn ($r) => str_starts_with((string) $r['act'], 'GetCount'))));
    }

    public function test_creates_final_pddikti_grades_on_historical_details_and_recalculates_khs(): void
    {
        $result = $this->process([
            $this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '90.00'),
            $this->nilaiRow('reg-1', 'mk-b', 'B', '3.00', '75.50'),
            $this->nilaiRow('reg-2', 'mk-a', 'B', '3.00', '80.00'),
        ]);

        $this->assertSame(3, $result['created']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0, $result['skala_berbeda']);
        $nilai = $this->nilai('reg-1', 'mk-a');
        $this->assertSame('pddikti', $nilai->sumber);
        $this->assertSame('A', $nilai->nilai_huruf);
        $this->assertEqualsWithDelta(90.0, (float) $nilai->nilai_akhir, 0.001);
        $this->assertEqualsWithDelta(4.0, (float) $nilai->bobot_mutu, 0.001);
        $this->assertSame(1, (int) $nilai->is_final);
        $this->assertNotNull($nilai->synced_at);
        $this->assertNull($nilai->diinput_oleh);
        $this->assertSame(2, $result['khs_recalculated'], 'dua mahasiswa x satu periode');
        $khs = DB::table('siakad_khs')->where('mahasiswa_id', $this->students['reg-1'])->where('tahun_akademik_id', $this->periodId)->first();
        $this->assertEqualsWithDelta(3.4, (float) $khs->ips, 0.01, '(2x4 + 3x3) / 5');
        $this->assertSame(5, (int) $khs->total_sks_semester);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'nilai_historis_pddikti_disinkronkan')->count(), 'satu audit ringkasan');
        $this->assertSame(0, DB::table('core_audit_logs')->where('table_name', 'siakad_nilai_mahasiswa')->where('action', 'create')->count(), 'tanpa audit per baris');
    }

    public function test_sync_is_idempotent_and_updates_pddikti_grade_changed_in_feeder(): void
    {
        $this->process([$this->nilaiRow('reg-1', 'mk-a', 'B', '3.00', '75.00')]);
        $same = $this->process([$this->nilaiRow('reg-1', 'mk-a', 'B', '3.00', '75.00')]);
        $this->assertSame(0, $same['created']);
        $this->assertSame(1, $same['unchanged']);
        $this->assertSame(0, $same['khs_recalculated'], 'tidak ada yang berubah: KHS tidak disentuh');

        $changed = $this->process([$this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '90.00')]);
        $this->assertSame(1, $changed['updated']);
        $this->assertSame(1, DB::table('siakad_nilai_mahasiswa')->count());
        $this->assertSame('A', $this->nilai('reg-1', 'mk-a')->nilai_huruf);
        $this->assertSame(1, $changed['khs_recalculated']);
    }

    public function test_local_grade_is_never_overwritten_and_trashed_grade_is_not_revived(): void
    {
        DB::table('siakad_nilai_mahasiswa')->insert([
            'krs_detail_id' => $this->details['reg-1|mk-a'], 'nilai_akhir' => 60, 'nilai_huruf' => 'C', 'bobot_mutu' => 2,
            'is_final' => true, 'sumber' => 'lokal', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('siakad_nilai_mahasiswa')->insert([
            'krs_detail_id' => $this->details['reg-1|mk-b'], 'nilai_akhir' => 60, 'nilai_huruf' => 'C', 'bobot_mutu' => 2,
            'is_final' => true, 'sumber' => 'lokal', 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $result = $this->process([$this->nilaiRow('reg-1', 'mk-a'), $this->nilaiRow('reg-1', 'mk-b')]);

        $this->assertSame(0, $result['created'] + $result['updated']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame('C', $this->nilai('reg-1', 'mk-a')->nilai_huruf);
        $this->assertSame(1, count($result['conflicts']));
        $this->assertSame('C', $result['conflicts'][0]['lokal']['nilai_huruf']);
        $this->assertSame('A', $result['conflicts'][0]['feeder']['nilai_huruf']);
        $this->assertSame(2, DB::table('siakad_nilai_mahasiswa')->count(), 'tidak ada baris baru untuk detail bernilai terhapus');
    }

    public function test_duplicate_keys_collapse_to_highest_index(): void
    {
        $result = $this->process([
            $this->nilaiRow('reg-1', 'mk-a', 'B', '3.00', '75.00', 'teori'),
            $this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '90.00', 'praktik'),
        ]);

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['collapsed']);
        $this->assertSame('A', $this->nilai('reg-1', 'mk-a')->nilai_huruf);
    }

    public function test_invalid_and_unmapped_rows_are_skipped_with_counted_reasons_and_scale_difference_is_reported(): void
    {
        $result = $this->process([
            $this->nilaiRow('reg-1', 'mk-a', '', '', ''),
            $this->nilaiRow('reg-1', 'mk-b', 'T', '0', '0'),
            $this->nilaiRow('reg-2', 'mk-a', 'A', '9.00', '90'),
            $this->nilaiRow('reg-2', 'mk-b', 'A', '4.00', '190'),
            $this->nilaiRow('reg-unknown', 'mk-a'),
            $this->nilaiRow('reg-1', 'mk-unknown'),
            $this->nilaiRow('reg-2', 'mk-b', 'Z', '1.00', '20.00'),
        ]);

        $this->assertSame(1, $result['created'], 'hanya baris Z yang valid; huruf Z tidak ada di skala lokal');
        $this->assertSame(1, $result['skala_berbeda']);
        $this->assertSame(6, $result['skipped']);
        $reasons = $result['skipped_by_reason'];
        $this->assertSame(2, $reasons['Nilai belum final di Feeder.']);
        $this->assertSame(2, $reasons['Nilai angka atau indeks tidak valid atau di luar rentang.']);
        $this->assertSame(1, $reasons['Registrasi mahasiswa Feeder belum dipetakan ke siakad_mahasiswa_registrasi (jalankan sync mahasiswa).']);
        $this->assertSame(1, $reasons['Mata kuliah Feeder belum dipetakan ke siakad_mata_kuliah.id_feeder.']);
        $this->assertSame('Z', $this->nilai('reg-2', 'mk-b')->nilai_huruf, 'nilai Feeder dipertahankan walau di luar skala lokal');
    }

    public function test_grade_with_letter_and_index_but_null_angka_is_accepted_and_counted(): void
    {
        // Periode lama Feeder: huruf dan indeks ada, nilai_angka NULL (mis. periode 20111).
        $withNullAngka = $this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '0');
        $withNullAngka['nilai_angka'] = null;
        $withBlankAngka = $this->nilaiRow('reg-2', 'mk-a', 'B', '3.00', '0');
        $withBlankAngka['nilai_angka'] = '';
        $nonNumeric = $this->nilaiRow('reg-2', 'mk-b', 'A', '4.00', 'abc');

        $result = $this->process([$withNullAngka, $withBlankAngka, $nonNumeric]);

        $this->assertSame(2, $result['created']);
        $this->assertSame(2, $result['angka_kosong']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['skipped_by_reason']['Nilai angka atau indeks tidak valid atau di luar rentang.']);
        $a = $this->nilai('reg-1', 'mk-a');
        $this->assertSame('A', $a->nilai_huruf);
        $this->assertEquals(4.00, (float) $a->bobot_mutu);
        $this->assertEquals(0.00, (float) $a->nilai_akhir);
        $this->assertTrue((bool) $a->is_final);
        $this->assertEquals(3.00, (float) $this->nilai('reg-2', 'mk-a')->bobot_mutu);
        $this->assertGreaterThan(0, DB::table('siakad_khs')->where('mahasiswa_id', $this->students['reg-1'])->count());
        $this->assertEquals(4.00, (float) DB::table('siakad_khs')->where('mahasiswa_id', $this->students['reg-1'])->value('ips'));

        $again = $this->process([$withNullAngka, $withBlankAngka, $nonNumeric]);
        $this->assertSame(0, $again['created']);
        $this->assertSame(0, $again['updated']);
        $this->assertSame(2, $again['unchanged']);
    }

    public function test_row_without_historical_krs_detail_is_skipped_and_no_krs_is_created(): void
    {
        DB::table('siakad_krs_detail')->where('id', $this->details['reg-1|mk-a'])->delete();
        $krsBefore = DB::table('siakad_krs')->count();
        $detailBefore = DB::table('siakad_krs_detail')->count();

        $result = $this->process([$this->nilaiRow('reg-1', 'mk-a')]);

        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['skipped_by_reason']['KRS historis belum ditarik untuk mahasiswa/periode/mata kuliah ini.']);
        $this->assertSame($krsBefore, DB::table('siakad_krs')->count());
        $this->assertSame($detailBefore, DB::table('siakad_krs_detail')->count());
    }

    public function test_locked_khs_is_not_changed_and_is_reported(): void
    {
        DB::table('siakad_khs')->insert([
            'mahasiswa_id' => $this->students['reg-1'], 'tahun_akademik_id' => $this->periodId, 'ips' => 1.11,
            'total_sks_semester' => 1, 'sks_kumulatif' => 1, 'ipk' => 1.11, 'is_locked' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $result = $this->process([$this->nilaiRow('reg-1', 'mk-a')]);

        $this->assertSame(1, $result['created'], 'nilai tetap tersimpan');
        $this->assertSame(1, $result['khs_terkunci']);
        $this->assertSame(0, $result['khs_recalculated']);
        $this->assertEqualsWithDelta(1.11, (float) DB::table('siakad_khs')->where('mahasiswa_id', $this->students['reg-1'])->value('ips'), 0.001);
    }

    public function test_preview_writes_nothing_and_reports_would_create_and_would_update(): void
    {
        $this->process([$this->nilaiRow('reg-1', 'mk-b', 'B', '3.00', '75.00')]);
        $nilaiBefore = DB::table('siakad_nilai_mahasiswa')->count();
        $khsBefore = DB::table('siakad_khs')->count();
        $auditBefore = DB::table('core_audit_logs')->count();

        $progressId = 'preview-progress';
        Cache::put('siakad-nilai-pddikti-sync:' . $progressId, ['options' => ['preview' => true], 'requested_by' => 1], 600);
        $result = $this->process([
            $this->nilaiRow('reg-1', 'mk-a'),
            $this->nilaiRow('reg-1', 'mk-b', 'A', '4.00', '90.00'),
            $this->nilaiRow('reg-2', 'mk-a'),
        ], progressId: $progressId);

        $this->assertTrue($result['preview']);
        $this->assertSame(2, $result['would_create']);
        $this->assertSame(1, $result['would_update']);
        $this->assertSame(0, $result['created'] + $result['updated']);
        $this->assertSame($nilaiBefore, DB::table('siakad_nilai_mahasiswa')->count());
        $this->assertSame('B', $this->nilai('reg-1', 'mk-b')->nilai_huruf, 'pratinjau tidak mengubah nilai');
        $this->assertSame($khsBefore, DB::table('siakad_khs')->count());
        $this->assertSame($auditBefore, DB::table('core_audit_logs')->count());
    }

    public function test_period_filter_limits_reading_to_one_period(): void
    {
        DB::table('siakad_tahun_akademik')->insert([
            'kode' => '20212', 'nama' => '20212', 'tahun_mulai' => 2021, 'tahun_selesai' => 2022, 'id_feeder' => '20212',
            'is_active' => false, 'mode_penilaian' => 'persentase', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $progressId = 'periode-progress';
        Cache::put('siakad-nilai-pddikti-sync:' . $progressId, ['options' => ['id_periode' => '20211'], 'requested_by' => 1], 600);
        $requests = [];

        $this->process([$this->nilaiRow('reg-1', 'mk-a')], $requests, $progressId);

        $this->assertSame(["id_semester='20211'"], array_column($requests, 'filter'));
    }

    public function test_each_batch_of_500_is_persisted_before_the_next_request(): void
    {
        $now = now();
        $rows = [];
        for ($n = 1; $n <= 501; $n++) {
            $studentId = DB::table('siakad_mahasiswa')->insertGetId([
                'program_studi_id' => $this->prodiId, 'nim' => "B-{$n}", 'nama_lengkap' => "Bulk {$n}", 'angkatan' => 2021,
                'status' => 'A', 'id_feeder_riwayat' => "bulk-{$n}", 'created_at' => $now, 'updated_at' => $now,
            ]);
            $krsId = DB::table('siakad_krs')->insertGetId([
                'mahasiswa_id' => $studentId, 'tahun_akademik_id' => $this->periodId, 'total_sks_diambil' => 2,
                'status' => 'dikunci', 'locked_by_keuangan' => false, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('siakad_krs_detail')->insert([
                'krs_id' => $krsId, 'kelas_id' => null, 'mata_kuliah_id' => $this->courses['mk-a'], 'status' => 'aktif',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $rows[] = $this->nilaiRow("bulk-{$n}", 'mk-a');
        }
        $offsets = [];
        $persistedAtSecondRequest = null;
        $this->fakeFeeder(function (string $periode, int $offset) use ($rows, &$offsets, &$persistedAtSecondRequest) {
            $offsets[] = $offset;
            if ($offset === 500) {
                $persistedAtSecondRequest = DB::table('siakad_nilai_mahasiswa')->count();
            }

            return array_slice($rows, $offset, 500);
        });

        $result = app(NilaiHistorisIntegrationSyncService::class)->processPddikti($this->integration());

        $this->assertSame([0, 500], $offsets);
        $this->assertSame(500, $persistedAtSecondRequest, 'batch pertama sudah tersimpan sebelum request kedua');
        $this->assertSame(501, $result['created']);
        $this->assertSame(501, $result['processed']);
    }

    /** @return list<array<string, mixed>> 499 baris isian yang dilewati (mahasiswa tidak dikenal) agar baris kunci jatuh tepat di batas halaman 500 */
    private function fillerRows(): array
    {
        $rows = [];
        for ($n = 0; $n < 499; $n++) {
            $rows[] = $this->nilaiRow("tidak-dikenal-{$n}", 'mk-a');
        }

        return $rows;
    }

    public function test_same_key_split_across_batch_boundary_keeps_the_highest_grade_when_higher_comes_first(): void
    {
        $rows = array_merge($this->fillerRows(), [
            $this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '90.00', 'teori'),     // indeks 499 (batch 1)
            $this->nilaiRow('reg-1', 'mk-a', 'B', '3.00', '75.00', 'praktik'),   // indeks 500 (batch 2)
        ]);
        $this->fakeFeeder(fn (string $periode, int $offset) => array_slice($rows, $offset, 500));

        $result = app(NilaiHistorisIntegrationSyncService::class)->processPddikti($this->integration());

        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(1, $result['collapsed']);
        $this->assertSame('A', $this->nilai('reg-1', 'mk-a')->nilai_huruf, 'nilai rendah di batch berikutnya tidak boleh menimpa nilai tinggi');
    }

    public function test_same_key_split_across_batch_boundary_upgrades_to_the_highest_grade_when_higher_comes_later(): void
    {
        $rows = array_merge($this->fillerRows(), [
            $this->nilaiRow('reg-1', 'mk-a', 'B', '3.00', '75.00', 'teori'),     // indeks 499 (batch 1)
            $this->nilaiRow('reg-1', 'mk-a', 'A', '4.00', '90.00', 'praktik'),   // indeks 500 (batch 2)
        ]);
        $this->fakeFeeder(fn (string $periode, int $offset) => array_slice($rows, $offset, 500));

        $result = app(NilaiHistorisIntegrationSyncService::class)->processPddikti($this->integration());

        $this->assertSame('A', $this->nilai('reg-1', 'mk-a')->nilai_huruf);
        $this->assertSame(1, DB::table('siakad_nilai_mahasiswa')->where('krs_detail_id', $this->details['reg-1|mk-a'])->count());
        $this->assertSame(0, $result['collapsed']);
    }

    public function test_unexpected_job_failure_is_logged_with_exception_but_progress_message_stays_generic(): void
    {
        Log::spy();
        $progressId = 'job-gagal';
        Cache::put('siakad-nilai-pddikti-sync:' . $progressId, ['options' => [], 'requested_by' => 1], 600);
        $lock = Cache::lock('siakad-nilai-pddikti-sync:lock', 60);
        $this->assertTrue($lock->get());

        // Integrasi tidak ada: ModelNotFoundException (bukan error terkelola) sehingga pesan teknis tidak boleh ke pengguna.
        (new SyncPddiktiNilaiJob(987654, $progressId, $lock->owner(), 1))->handle();

        Log::shouldHaveReceived('error')->withArgs(function (...$args): bool {
            $context = $args[1] ?? [];

            return ($context['exception'] ?? null) instanceof \Throwable && ($context['progress_id'] ?? null) === 'job-gagal';
        })->once();
        $progress = Cache::get('siakad-nilai-pddikti-sync:' . $progressId);
        $this->assertSame('failed', $progress['status']);
        $this->assertStringContainsString('Periksa log aplikasi', (string) $progress['message']);
        $this->assertStringNotContainsString('987654', (string) $progress['message']);
    }

    public function test_upstream_rejection_fails_clearly(): void
    {
        Http::fake([
            'https://feeder.example.test/ws/live2.php' => function (Request $request) {
                $act = json_decode($request->body(), true)['act'] ?? null;

                return $act === 'GetToken'
                    ? Http::response(['error_code' => 0, 'data' => ['token' => 't']], 200)
                    : Http::response(['error_code' => 100, 'error_desc' => 'Tidak berhak'], 200);
            },
        ]);

        $this->expectException(ApiIntegrationSyncException::class);
        $this->expectExceptionMessage('menolak permintaan GetDetailNilaiPerkuliahanKelas');
        app(NilaiHistorisIntegrationSyncService::class)->processPddikti($this->integration());
    }

    public function test_connection_test_is_read_only_and_validates_action(): void
    {
        $requests = [];
        $this->fakeFeeder(fn () => [$this->nilaiRow('reg-1', 'mk-a')], $requests);
        $service = app(NilaiHistorisIntegrationSyncService::class);

        $result = $service->testPddiktiConnection('GetDetailNilaiPerkuliahanKelas');

        $this->assertTrue($result['read_only']);
        $this->assertSame(1, (int) $requests[0]['limit']);
        $this->assertSame(0, DB::table('siakad_nilai_mahasiswa')->count());
        $this->expectException(ApiIntegrationSyncException::class);
        $service->testPddiktiConnection('GetKRSMahasiswa');
    }

    public function test_sync_is_queued_with_options_blocked_by_running_krs_sync_and_job_completes(): void
    {
        $admin = User::create(['username' => 'admin_nilai', 'email' => 'nilai@test.com', 'password' => bcrypt('password'), 'is_active' => true, 'is_verified' => true]);
        $admin->roles()->syncWithoutDetaching([Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin', 'is_active' => true])->id]);
        $this->setUpPassport();
        config(['queue.default' => 'database']);
        Queue::fake();
        $integration = $this->integration();
        $url = "/api/admin/api-integrations/{$integration->id}/sync";

        $krsLock = Cache::lock('siakad-krs-pddikti-sync:lock', 60);
        $this->assertTrue($krsLock->get());
        $this->actingAs($admin, 'api')->postJson($url)->assertStatus(409);
        $krsLock->release();

        $this->actingAs($admin, 'api')->postJson($url, ['id_periode' => 'bad value!'])->assertStatus(422);

        $queued = $this->actingAs($admin, 'api')->postJson($url, ['preview' => true, 'id_periode' => '20211']);
        $queued->assertStatus(202)->assertJsonStructure(['data' => ['progress_id']]);
        $progressId = $queued->json('data.progress_id');
        Queue::assertPushedOn('default', SyncPddiktiNilaiJob::class, fn ($job): bool => $job->progressId === $progressId);
        $this->actingAs($admin, 'api')->postJson($url)->assertStatus(409);
        $progress = $this->actingAs($admin, 'api')->getJson("/api/admin/api-integrations/student-sync-progress/{$progressId}");
        $progress->assertOk()->assertJsonPath('data.status', 'queued')->assertJsonPath('data.options.preview', true);

        $this->fakeFeeder(fn (string $periode, int $offset) => $offset === 0 ? [$this->nilaiRow('reg-1', 'mk-a')] : []);
        Queue::pushed(SyncPddiktiNilaiJob::class)->first()->handle();

        $done = Cache::get('siakad-nilai-pddikti-sync:' . $progressId);
        $this->assertSame('completed', $done['status']);
        $this->assertSame(1, $done['result']['would_create']);
        $this->assertSame(0, DB::table('siakad_nilai_mahasiswa')->count(), 'pratinjau tidak menulis');
        $this->assertSame('success', $integration->fresh()->last_status);
        $lock = Cache::lock('siakad-nilai-pddikti-sync:lock', 5);
        $this->assertTrue($lock->get(), 'lock dilepas setelah job selesai');
        $lock->release();
    }
}
