<?php

namespace App\Services\Sippm;

use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;

/**
 * Klasifikasi awal & katalog referensi 17 Tujuan Pembangunan Berkelanjutan (SDGs)
 * untuk Proposal, Publikasi Ilmiah, serta HKI/Paten SIPPM.
 */
class SdgClassifierService
{
    /**
     * @var list<array{number: int, code: string, name: string, name_en: string, color: string, keywords: list<string>}>
     */
    private const CATALOG = [
        [
            'number' => 1,
            'code' => 'SDG 1',
            'name' => 'Tanpa Kemiskinan',
            'name_en' => 'No Poverty',
            'color' => '#e5243b',
            'keywords' => ['kemiskinan', 'miskin', 'poverty', 'prasejahtera', 'bansos', 'bantuan sosial', 'microfinance', 'kesejahteraan sosial', 'subsidi', 'rentan ekonomi'],
        ],
        [
            'number' => 2,
            'code' => 'SDG 2',
            'name' => 'Tanpa Kelaparan',
            'name_en' => 'Zero Hunger',
            'color' => '#dda63a',
            'keywords' => ['pangan', 'kelaparan', 'hunger', 'food security', 'stunting', 'gizi', 'nutrisi', 'malnutrisi', 'pertanian', 'agriculture', 'agribisnis', 'padi', 'tanaman', 'hidroponik', 'perkebunan', 'peternakan', 'budidaya ikan'],
        ],
        [
            'number' => 3,
            'code' => 'SDG 3',
            'name' => 'Kehidupan Sehat dan Sejahtera',
            'name_en' => 'Good Health and Well-Being',
            'color' => '#4c9f38',
            'keywords' => ['kesehatan', 'health', 'rekam medis', 'medical record', 'rmik', 'rumah sakit', 'hospital', 'puskesmas', 'klinik', 'clinical', 'pasien', 'patient', 'penyakit', 'disease', 'keperawatan', 'nursing', 'kebidanan', 'farmasi', 'pharmacy', 'obat', 'terapi', 'diagnosis', 'icd', 'radiologi', 'telemedicine', 'bpjs', 'kesejahteraan mental', 'imunisasi', 'keselamatan pasien', 'epidemiologi'],
        ],
        [
            'number' => 4,
            'code' => 'SDG 4',
            'name' => 'Pendidikan Berkualitas',
            'name_en' => 'Quality Education',
            'color' => '#c5192d',
            'keywords' => ['pendidikan', 'education', 'pembelajaran', 'learning', 'mahasiswa', 'student', 'siswa', 'sekolah', 'school', 'kampus', 'perguruan tinggi', 'universitas', 'akademik', 'perkuliahan', 'kurikulum', 'curriculum', 'e-learning', 'lms', 'literasi', 'literacy', 'guru', 'dosen', 'vokasi', 'vocational', 'politeknik', 'media pembelajaran', 'modul ajar', 'buku ajar', 'pedagogi'],
        ],
        [
            'number' => 5,
            'code' => 'SDG 5',
            'name' => 'Kesetaraan Gender',
            'name_en' => 'Gender Equality',
            'color' => '#ff3a21',
            'keywords' => ['gender', 'perempuan', 'wanita', 'women', 'female', 'kesetaraan', 'pemberdayaan perempuan', 'kekerasan seksual', 'perlindungan ibu', 'maternal'],
        ],
        [
            'number' => 6,
            'code' => 'SDG 6',
            'name' => 'Air Bersih dan Sanitasi Layak',
            'name_en' => 'Clean Water and Sanitation',
            'color' => '#26bde2',
            'keywords' => ['air bersih', 'clean water', 'sanitasi', 'sanitation', 'limbah cair', 'wastewater', 'kualitas air', 'water quality', 'air minum', 'pencemaran air', 'drainase'],
        ],
        [
            'number' => 7,
            'code' => 'SDG 7',
            'name' => 'Energi Bersih dan Terjangkau',
            'name_en' => 'Affordable and Clean Energy',
            'color' => '#fcc30b',
            'keywords' => ['energi terbarukan', 'renewable energy', 'panel surya', 'solar', 'photovoltaic', 'tenaga surya', 'listrik', 'biomassa', 'biogas', 'efisiensi energi', 'energy efficiency', 'baterai', 'kendaraan listrik', 'electric vehicle', 'hybrid'],
        ],
        [
            'number' => 8,
            'code' => 'SDG 8',
            'name' => 'Pekerjaan Layak dan Pertumbuhan Ekonomi',
            'name_en' => 'Decent Work and Economic Growth',
            'color' => '#a21942',
            'keywords' => ['umkm', 'msme', 'sme', 'kewirausahaan', 'entrepreneurship', 'ekonomi', 'economic', 'pariwisata', 'tourism', 'perhotelan', 'hospitality', 'kuliner', 'tenaga kerja', 'workforce', 'produktivitas', 'bisnis', 'pemasaran', 'marketing', 'e-commerce', 'fintech', 'akuntansi', 'keuangan', 'koperasi', 'ekspor', 'sdm', 'karyawan'],
        ],
        [
            'number' => 9,
            'code' => 'SDG 9',
            'name' => 'Industri, Inovasi dan Infrastruktur',
            'name_en' => 'Industry, Innovation and Infrastructure',
            'color' => '#fd6925',
            'keywords' => ['ai', 'kecerdasan buatan', 'artificial intelligence', 'machine learning', 'deep learning', 'sistem informasi', 'information system', 'aplikasi', 'mobile app', 'web', 'presensi', 'absensi', 'biometrik', 'face recognition', 'rfid', 'informatika', 'komputer', 'computer', 'digital', 'digitalisasi', 'smart', 'iot', 'internet of things', 'otomasi', 'automation', 'manufaktur', 'industri', 'industry', 'teknologi', 'technology', 'inovasi', 'innovation', 'jaringan', 'cloud', 'algoritma', 'perangkat lunak', 'software', 'otomotif', 'mesin', 'rekayasa', 'robotik', 'data mining', 'blockchain', 'sim', 'erp', 'framework'],
        ],
        [
            'number' => 10,
            'code' => 'SDG 10',
            'name' => 'Berkurangnya Kesenjangan',
            'name_en' => 'Reduced Inequalities',
            'color' => '#dd1367',
            'keywords' => ['kesenjangan', 'inequality', 'disabilitas', 'disability', 'difabel', 'inklusi', 'inclusion', 'inklusif', 'daerah tertinggal', 'kelompok rentan', 'aksesibilitas', 'accessibility'],
        ],
        [
            'number' => 11,
            'code' => 'SDG 11',
            'name' => 'Kota dan Permukiman yang Berkelanjutan',
            'name_en' => 'Sustainable Cities and Communities',
            'color' => '#fd9d24',
            'keywords' => ['smart city', 'kota pintar', 'tata kota', 'urban', 'transportasi', 'transportation', 'lalu lintas', 'traffic', 'permukiman', 'desa wisata', 'mitigasi bencana', 'bencana', 'disaster', 'kebakaran', 'arsitektur', 'budaya lokal', 'warisan budaya', 'heritage'],
        ],
        [
            'number' => 12,
            'code' => 'SDG 12',
            'name' => 'Konsumsi dan Produksi yang Bertanggung Jawab',
            'name_en' => 'Responsible Consumption and Production',
            'color' => '#bf8b2e',
            'keywords' => ['sampah', 'waste', 'limbah', 'daur ulang', 'recycling', 'ekonomi sirkular', 'circular economy', 'ramah lingkungan', 'kemasan', 'produksi bersih', 'zero waste', 'kompos', 'sustainability'],
        ],
        [
            'number' => 13,
            'code' => 'SDG 13',
            'name' => 'Penanganan Perubahan Iklim',
            'name_en' => 'Climate Action',
            'color' => '#3f7e44',
            'keywords' => ['perubahan iklim', 'climate change', 'emisi', 'emission', 'karbon', 'carbon', 'pemanasan global', 'global warming', 'banjir', 'kekeringan', 'greenhouse', 'cuaca ekstrem'],
        ],
        [
            'number' => 14,
            'code' => 'SDG 14',
            'name' => 'Ekosistem Lautan',
            'name_en' => 'Life Below Water',
            'color' => '#0a97d9',
            'keywords' => ['laut', 'marine', 'ocean', 'pesisir', 'coastal', 'mangrove', 'terumbu karang', 'kelautan', 'perikanan laut', 'nelayan', 'maritim'],
        ],
        [
            'number' => 15,
            'code' => 'SDG 15',
            'name' => 'Ekosistem Daratan',
            'name_en' => 'Life on Land',
            'color' => '#56c02b',
            'keywords' => ['hutan', 'forest', 'kehutanan', 'keanekaragaman hayati', 'biodiversity', 'konservasi', 'conservation', 'tanah', 'soil', 'flora', 'fauna', 'reboisasi', 'ekosistem darat'],
        ],
        [
            'number' => 16,
            'code' => 'SDG 16',
            'name' => 'Perdamaian, Keadilan dan Kelembagaan yang Tangguh',
            'name_en' => 'Peace, Justice and Strong Institutions',
            'color' => '#00689d',
            'keywords' => ['hukum', 'law', 'legal', 'keadilan', 'justice', 'tata kelola', 'governance', 'pelayanan publik', 'public service', 'pemerintahan', 'korupsi', 'keamanan siber', 'cybersecurity', 'privasi data', 'arsip', 'regulasi', 'kebijakan publik', 'hak kekayaan intelektual', 'paten', 'hak cipta'],
        ],
        [
            'number' => 17,
            'code' => 'SDG 17',
            'name' => 'Kemitraan untuk Mencapai Tujuan',
            'name_en' => 'Partnerships for the Goals',
            'color' => '#19486a',
            'keywords' => ['kemitraan', 'partnership', 'kolaborasi', 'collaboration', 'kerjasama', 'triple helix', 'sinergi', 'jejaring', 'stakeholder', 'pengabdian kepada masyarakat'],
        ],
    ];

    /**
     * Daftar lengkap 17 SDGs untuk API referensi & dropdown UI.
     *
     * @return list<array{id: int, number: int, code: string, name: string, name_en: string, color: string}>
     */
    public function catalog(): array
    {
        return array_map(
            static fn (array $item) => [
                'id' => $item['number'],
                'number' => $item['number'],
                'code' => $item['code'],
                'name' => $item['name'],
                'name_en' => $item['name_en'],
                'color' => $item['color'],
            ],
            self::CATALOG
        );
    }

    /**
     * Melakukan klasifikasi awal SDGs berdasarkan judul, abstrak/keterangan, nama jurnal, atau rumpun ilmu.
     * Mengembalikan hingga 3 nomor SDG yang paling relevan.
     *
     * @return list<int>
     */
    public function classify(?string ...$texts): array
    {
        $combined = mb_strtolower(trim(implode(' ', array_filter($texts, fn ($t) => is_string($t) && trim($t) !== ''))));
        if ($combined === '') {
            return [];
        }

        $scores = [];
        foreach (self::CATALOG as $sdg) {
            $score = 0;
            foreach ($sdg['keywords'] as $kw) {
                $pattern = '/\b' . preg_quote($kw, '/') . '\b/iu';
                if (preg_match_all($pattern, $combined, $matches)) {
                    $score += count($matches[0]) * (str_contains($kw, ' ') ? 3 : 2);
                } elseif (mb_strlen($kw) >= 5 && str_contains($combined, $kw)) {
                    $score += 1;
                }
            }

            if ($score > 0) {
                $scores[$sdg['number']] = $score;
            }
        }

        if ($scores === []) {
            return [];
        }

        arsort($scores, SORT_NUMERIC);
        $top = array_slice(array_keys($scores), 0, 3);
        sort($top, SORT_NUMERIC);

        return array_values($top);
    }

    /**
     * Menormalisasi input `sdg_goals` (array integer, array string, atau JSON string).
     *
     * @return list<int>
     */
    public function normalizeGoals(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $trimmed);
        }

        if (! is_array($raw)) {
            return [];
        }

        $valid = [];
        foreach ($raw as $item) {
            $num = (int) $item;
            if ($num >= 1 && $num <= 17) {
                $valid[$num] = $num;
            }
        }

        $list = array_values($valid);
        sort($list, SORT_NUMERIC);

        return $list;
    }

    /**
     * Mengklasifikasikan ulang record existing yang belum memiliki `sdg_goals`.
     *
     * @return array{proposal_updated: int, publikasi_updated: int, hki_updated: int}
     */
    public function backfillMissing(bool $force = false): array
    {
        $proposalUpdated = 0;
        ProposalKegiatan::query()->orderBy('id')->chunkById(200, function ($rows) use ($force, &$proposalUpdated) {
            foreach ($rows as $row) {
                if (! $force && ! empty($row->sdg_goals)) {
                    continue;
                }
                $classified = $this->classify($row->judul, $row->abstrak, $row->rumpun_ilmu, $row->jenis_kegiatan);
                if ($classified !== []) {
                    $row->sdg_goals = $classified;
                    $row->saveQuietly();
                    $proposalUpdated++;
                }
            }
        });

        $publikasiUpdated = 0;
        PublikasiIlmiah::query()->orderBy('id')->chunkById(200, function ($rows) use ($force, &$publikasiUpdated) {
            foreach ($rows as $row) {
                if (! $force && ! empty($row->sdg_goals)) {
                    continue;
                }
                $classified = $this->classify($row->judul_artikel, $row->nama_jurnal_prosiding, $row->keterangan, $row->publisher);
                if ($classified !== []) {
                    $row->sdg_goals = $classified;
                    $row->saveQuietly();
                    $publikasiUpdated++;
                }
            }
        });

        $hkiUpdated = 0;
        HkiDanBuku::query()->orderBy('id')->chunkById(200, function ($rows) use ($force, &$hkiUpdated) {
            foreach ($rows as $row) {
                if (! $force && ! empty($row->sdg_goals)) {
                    continue;
                }
                $classified = $this->classify($row->judul, $row->jenis_luaran, $row->penerbit_lembaga, $row->keterangan);
                if ($classified !== []) {
                    $row->sdg_goals = $classified;
                    $row->saveQuietly();
                    $hkiUpdated++;
                }
            }
        });

        return [
            'proposal_updated' => $proposalUpdated,
            'publikasi_updated' => $publikasiUpdated,
            'hki_updated' => $hkiUpdated,
        ];
    }
}
