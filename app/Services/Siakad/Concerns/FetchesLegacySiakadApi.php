<?php

namespace App\Services\Siakad\Concerns;

use App\Models\Ruangan;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use Illuminate\Support\Facades\Http;

trait FetchesLegacySiakadApi
{
    public const MAX_API_PAGES = 500;
    public const MAX_PER_PAGE = 100;
    public const AUTH_SCHEMES = ['bearer', 'header_key'];

    /**
     * Memanggil endpoint API sumber SIAKAD Legacy per halaman hingga selesai atau batas max_pages.
     */
    protected function fetchPaginatedFromLegacyApi(
        array $options,
        string $errorContext,
        callable $onPage
    ): array {
        $baseUrl = rtrim((string) ($options['url'] ?? ''), '/');
        $token = (string) ($options['token'] ?? '');
        $authScheme = strtolower((string) ($options['auth_scheme'] ?? ''));

        if ($baseUrl === '') {
            throw new \RuntimeException("URL API {$errorContext} belum dikonfigurasi pada pengaturan integrasi.", 400);
        }
        if ($token === '') {
            throw new \RuntimeException("Token API {$errorContext} belum dikonfigurasi pada pengaturan integrasi.", 400);
        }
        if (!in_array($authScheme, self::AUTH_SCHEMES, true)) {
            throw new \RuntimeException("Skema autentikasi '{$authScheme}' tidak didukung.", 400);
        }

        $perPage = max(1, min(self::MAX_PER_PAGE, (int) ($options['per_page'] ?? self::MAX_PER_PAGE)));
        $maxPages = max(0, min(self::MAX_API_PAGES, (int) ($options['max_pages'] ?? 0)));
        $page = max(1, (int) ($options['page'] ?? 1));
        $pages = 0;
        $fetched = 0;

        do {
            $query = array_filter([
                'page' => $page,
                'per_page' => $perPage,
                'semester' => $options['semester'] ?? null,
                'since' => $options['since'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            try {
                $request = Http::timeout(30)->acceptJson();
                if ($authScheme === 'header_key') {
                    $request = $request->withHeaders(['X-API-KEY' => $token]);
                } else {
                    $request = $request->withToken($token);
                }

                $response = $request->get($baseUrl, $query);
            } catch (\Throwable $e) {
                throw new \RuntimeException("Gagal menghubungi API {$errorContext}.", 502, $e);
            }

            if (!$response->successful()) {
                $upstreamStatus = $response->status();
                $mappedCode = match (true) {
                    $upstreamStatus === 400 => 400,
                    $upstreamStatus === 404 => 404,
                    default => 502,
                };
                throw new \RuntimeException(
                    "API {$errorContext} mengembalikan HTTP {$upstreamStatus}",
                    $mappedCode
                );
            }

            $payload = $response->json();
            if (!is_array($payload)) {
                throw new \RuntimeException("Respons API {$errorContext} bukan JSON yang valid.", 502);
            }

            $items = $payload['data'] ?? null;
            if ($items === null && array_is_list($payload)) {
                $items = $payload;
            }
            if (!is_array($items)) {
                throw new \RuntimeException("Struktur array 'data' pada respons API {$errorContext} tidak valid.", 502);
            }

            $pages++;
            $fetched += count($items);
            $onPage($items);

            if ($items === []) {
                break;
            }

            $pagination = $payload['pagination'] ?? $payload['meta'] ?? [];
            $lastPage = $page;
            if (is_array($pagination) && $pagination !== []) {
                $totalPages = $pagination['total_pages'] ?? $pagination['last_page'] ?? null;
                $currentPage = (int) ($pagination['current_page'] ?? $pagination['page'] ?? $page);
                $hasNext = $pagination['has_next'] ?? null;

                if ($totalPages !== null) {
                    $lastPage = (int) $totalPages;
                } elseif ($hasNext === true) {
                    $lastPage = $page + 1;
                } elseif ($hasNext === false) {
                    $lastPage = $page;
                } else {
                    $lastPage = count($items) < $perPage ? $page : $page + 1;
                }
                if ($currentPage < $page) {
                    break;
                }
                $page = $currentPage + 1;
            } else {
                $lastPage = count($items) < $perPage ? $page : $page + 1;
                $page++;
            }

            if (($maxPages > 0 && $pages >= $maxPages) || $pages >= self::MAX_API_PAGES) {
                break;
            }
        } while ($page <= $lastPage);

        return ['fetched' => $fetched, 'pages' => $pages];
    }

    protected function initSummary(string $baseUrl, bool $preview = false): array
    {
        return [
            'preview' => $preview,
            'read_only' => $preview,
            'fetched' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'pages' => 0,
            'skip_reasons' => [],
            'skipped_items' => [],
            'source_url' => $baseUrl,
        ];
    }

    protected function recordSkip(array &$summary, string $reasonKey, string $detail, mixed $ref = null): void
    {
        $summary['skipped']++;
        $summary['skip_reasons'][$reasonKey] = ($summary['skip_reasons'][$reasonKey] ?? 0) + 1;
        if (count($summary['skipped_items']) < 100) {
            $summary['skipped_items'][] = [
                'ref' => $ref !== null ? (string) $ref : null,
                'reason' => $detail,
            ];
        }
    }

    private function resolveSingleId($query): ?int
    {
        $rows = $query->limit(2)->pluck('id');

        return $rows->count() === 1 ? (int) $rows->first() : null;
    }

    private function resolveSingleModel($query)
    {
        $rows = $query->limit(2)->get();

        return $rows->count() === 1 ? $rows->first() : null;
    }

    protected function resolveProdiId(?string $feederId, ?string $kodeProdi): ?int
    {
        $feeder = $this->cleanString($feederId);
        if ($feeder !== null) {
            $id = $this->resolveSingleId(ProgramStudi::query()->where('id_feeder', $feeder));
            if ($id !== null) {
                return $id;
            }
        }
        $kode = $this->cleanString($kodeProdi);
        if ($kode !== null) {
            $id = $this->resolveSingleId(
                ProgramStudi::query()->where(function ($q) use ($kode): void {
                    $q->where('kode_prodi', $kode)
                        ->orWhere('kode_prodi_dikti', $kode);
                })
            );
            if ($id !== null) {
                return $id;
            }
        }
        return null;
    }

    protected function resolveTahunAkademik(?string $kodeOrFeeder): ?TahunAkademik
    {
        $val = $this->cleanString($kodeOrFeeder);
        if ($val === null) {
            return null;
        }
        return $this->resolveSingleModel(
            TahunAkademik::query()->where(function ($q) use ($val): void {
                $q->where('id_feeder', $val)
                    ->orWhere('kode', $val);
            })
        );
    }

    protected function resolveMataKuliah(?string $feederId, ?string $sourceId, ?string $kodeMk, ?int $prodiId = null): ?MataKuliah
    {
        foreach (array_filter([$this->cleanString($feederId), $this->cleanString($sourceId)]) as $uuidOrSrc) {
            $mk = $this->resolveSingleModel(
                MataKuliah::query()->where(function ($q) use ($uuidOrSrc): void {
                    $q->where('id_feeder', $uuidOrSrc)
                        ->orWhere('source_id', $uuidOrSrc);
                })
            );
            if ($mk !== null) {
                return $mk;
            }
        }
        $kode = $this->cleanString($kodeMk);
        if ($kode !== null && $prodiId !== null) {
            return $this->resolveSingleModel(
                MataKuliah::query()
                    ->where('kode_mk', $kode)
                    ->whereHas('kurikulum', fn ($kq) => $kq->where('program_studi_id', $prodiId))
            );
        }
        return null;
    }

    protected function resolveMahasiswaId(?string $nim, ?string $idRegistrasiFeeder): ?int
    {
        $feeder = $this->cleanString($idRegistrasiFeeder);
        if ($feeder !== null) {
            $id = \App\Models\Siakad\MahasiswaRegistrasi::studentIdsByRegistration([$feeder])[$feeder] ?? null;
            if ($id !== null) {
                return $id;
            }
        }
        $cleanNim = $this->cleanString($nim);
        if ($cleanNim !== null) {
            return $this->resolveSingleId(
                Mahasiswa::query()->where(function ($q) use ($cleanNim): void {
                    $q->where('nim', $cleanNim)
                        ->orWhere('id_registrasi', $cleanNim);
                })
            );
        }
        return null;
    }

    /**
     * Resolusi ruangan hanya via ID eksplisit atau kode ruangan unik (tanpa menebak nama teks bebas).
     */
    protected function resolveRuanganId(?int $ruanganId, ?string $ruanganKode): ?int
    {
        if ($ruanganId !== null && $ruanganId > 0) {
            $id = $this->resolveSingleId(Ruangan::query()->where('id', $ruanganId));
            if ($id !== null) {
                return $id;
            }
        }

        $kode = $this->cleanString($ruanganKode);
        if ($kode === null) {
            return null;
        }
        return $this->resolveSingleId(Ruangan::query()->where('kode', $kode));
    }

    /**
     * Resolusi dosen berdasarkan identifier kuat (id_feeder, source_id, nidn) tanpa tebakan nama.
     */
    protected function resolveDosenId(array $d): ?int
    {
        $sourceId = $this->cleanString($d['dosen_source_id'] ?? null);
        $feederId = $this->cleanString($d['dosen_id_feeder'] ?? null);
        $nidn = $this->cleanString($d['nidn'] ?? null);

        foreach (array_filter([$feederId, $sourceId]) as $key) {
            $id = $this->resolveSingleId(
                Dosen::query()->where(function ($q) use ($key): void {
                    $q->where('id_feeder', $key)
                        ->orWhere('source_id', $key);
                })
            );
            if ($id !== null) {
                return $id;
            }
        }
        if ($nidn !== null) {
            return $this->resolveSingleId(Dosen::query()->where('nidn', $nidn));
        }

        return null;
    }

    /**
     * Resolusi rombel secara deterministik via ID eksplisit atau kunci unik (prodi, nama_kelas, tahun_angkatan).
     */
    protected function findMasterKelasId(int $prodiId, ?int $masterKelasId, ?string $namaKelas, ?int $tahunAngkatan = null): ?int
    {
        if ($masterKelasId !== null && $masterKelasId > 0) {
            $id = $this->resolveSingleId(
                MasterKelas::query()
                    ->where('id', $masterKelasId)
                    ->where('program_studi_id', $prodiId)
            );
            if ($id !== null) {
                return $id;
            }
        }

        $label = $this->cleanString($namaKelas);
        if ($label === null || $tahunAngkatan === null || $tahunAngkatan <= 0) {
            return null;
        }

        return $this->resolveSingleId(
            MasterKelas::query()
                ->where('program_studi_id', $prodiId)
                ->where('nama_kelas', substr($label, 0, 50))
                ->where('tahun_angkatan', $tahunAngkatan)
        );
    }

    protected function resolveKelasId(?string $sourceId, ?string $feederId): ?int
    {
        $src = $this->cleanString($sourceId);
        if ($src !== null) {
            $id = $this->resolveSingleId(Kelas::query()->where('source_id', $src));
            if ($id !== null) {
                return $id;
            }
        }
        $fdr = $this->cleanString($feederId);
        if ($fdr !== null) {
            return $this->resolveSingleId(Kelas::query()->where('id_feeder', $fdr));
        }
        return null;
    }

    protected function cleanString(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }
}
