<?php

namespace App\Services\Spmb;

use App\Models\Spmb\GelombangPenerimaan;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Menentukan gelombang pendaftaran berdasarkan jalur masuk dan program studi pilihan 1.
 *
 * Pemetaan jalur/prodi yang kosong berarti berlaku untuk semua. Dari gelombang aktif yang
 * cocok, diambil kelompok paling spesifik: jalur+prodi, lalu jalur saja, lalu prodi saja,
 * lalu gelombang umum.
 */
class SpmbGelombangResolver
{
    public const KONTEKS_MANUAL = 'manual';

    public const KONTEKS_ONLINE = 'online';

    public const MODE_OTOMATIS = 'otomatis';

    public const MODE_PILIH = 'pilih';

    public const MODE_TIDAK_TERSEDIA = 'tidak_tersedia';

    /**
     * @param  bool  $requireOpen  true untuk pendaftaran online (harus dalam periode buka).
     * @param  ?int  $programStudiId  null = pemetaan prodi belum diperhitungkan.
     * @return array{mode: string, gelombang: ?GelombangPenerimaan, options: Collection<int, GelombangPenerimaan>, sumber: string}
     */
    public function forJalur(int $jalurMasukId, bool $requireOpen = false, ?int $programStudiId = null): array
    {
        $score = fn (GelombangPenerimaan $g) => ($g->isUmum() ? 0 : 2)
            + ($programStudiId !== null && $g->prodiIds() !== [] ? 1 : 0);

        $tiers = $this->candidates($jalurMasukId, $requireOpen)
            ->filter(fn (GelombangPenerimaan $g) => $programStudiId === null || $g->isBerlakuUntukProdi($programStudiId))
            ->groupBy($score);

        if ($tiers->isEmpty()) {
            return ['mode' => self::MODE_TIDAK_TERSEDIA, 'gelombang' => null, 'options' => collect(), 'sumber' => 'umum'];
        }

        $best = $tiers->keys()->max();
        $matches = $tiers->get($best)->values();

        if ($best > 0 && $matches->count() === 1) {
            return ['mode' => self::MODE_OTOMATIS, 'gelombang' => $matches->first(), 'options' => collect(), 'sumber' => 'terpetakan'];
        }

        return ['mode' => self::MODE_PILIH, 'gelombang' => null, 'options' => $matches, 'sumber' => $best > 0 ? 'terpetakan' : 'umum'];
    }

    /**
     * Prodi yang punya gelombang aktif untuk jalur ini.
     *
     * @return array{semua: bool, program_studi_ids: list<int>}
     */
    public function availableProdi(int $jalurMasukId, bool $requireOpen = false): array
    {
        $candidates = $this->candidates($jalurMasukId, $requireOpen);

        if ($candidates->contains(fn (GelombangPenerimaan $g) => $g->prodiIds() === [])) {
            return ['semua' => true, 'program_studi_ids' => []];
        }

        return [
            'semua' => false,
            'program_studi_ids' => $candidates->flatMap(fn (GelombangPenerimaan $g) => $g->prodiIds())->unique()->values()->all(),
        ];
    }

    /**
     * Gelombang boleh dipakai bila pemetaan jalur dan prodinya kosong atau memuat pilihan pendaftar.
     *
     * @throws ValidationException
     */
    public function assertCompatible(?GelombangPenerimaan $gelombang, ?int $jalurMasukId, string $field = 'gelombang_id', ?int $programStudiId = null): void
    {
        if (! $gelombang) {
            return;
        }

        if ($jalurMasukId && ! $gelombang->isUmum() && ! $gelombang->isDipetakanKeJalur($jalurMasukId)) {
            throw ValidationException::withMessages([
                $field => 'Gelombang yang dipilih tidak berlaku untuk jalur ini. Pilih gelombang umum atau gelombang yang dipetakan ke jalur ini.',
            ]);
        }

        if ($programStudiId && ! $gelombang->isBerlakuUntukProdi($programStudiId)) {
            throw ValidationException::withMessages([
                $field => 'Gelombang yang dipilih tidak berlaku untuk program studi pilihan 1.',
            ]);
        }
    }

    /** Gelombang aktif yang berlaku untuk jalur (terpetakan ke jalur itu, atau tanpa jalur). */
    private function candidates(int $jalurMasukId, bool $requireOpen): Collection
    {
        return GelombangPenerimaan::query()
            ->with(['jalurMasuk', 'daftarJalur', 'daftarProdi'])
            ->where('status', GelombangPenerimaan::STATUS_AKTIF)
            ->when($requireOpen, fn ($q) => $q->pendaftaranDibuka())
            ->orderBy('id')
            ->get()
            ->filter(fn (GelombangPenerimaan $g) => $g->isUmum() || $g->isDipetakanKeJalur($jalurMasukId))
            ->values();
    }
}
