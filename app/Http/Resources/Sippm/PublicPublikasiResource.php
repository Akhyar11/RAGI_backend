<?php

namespace App\Http\Resources\Sippm;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whitelist field publikasi untuk konsumsi publik. HANYA metadata:
 * tidak ada berkas/dokumen, catatan verifikasi, atau identitas internal (NIP/NIK/NIM/kontak).
 *
 * @mixin \App\Models\Sippm\PublikasiIlmiah
 */
class PublicPublikasiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $url = (string) $this->url_artikel;
        $penulisUtama = $this->pegawai?->nama_lengkap;

        return [
            'id' => $this->id,
            'judul' => $this->judul_artikel,
            'jenis_publikasi' => $this->jenis_publikasi,
            'nama_jurnal' => $this->nama_jurnal_prosiding,
            'indexing' => $this->indexing,
            'volume_issue_tahun' => $this->volume_issue_tahun,
            'tahun' => $this->resolveTahun(),
            'doi' => $this->doi,
            'url_artikel' => preg_match('#^https?://#i', $url) === 1 ? $url : null,
            'citation_count' => (int) $this->citation_count,
            'publisher' => $this->publisher,
            'sdg_goals' => array_values($this->sdg_goals ?? []),
            'penulis' => $penulisUtama,
            'anggota' => $this->resolveAnggota($penulisUtama),
        ];
    }

    private function resolveTahun(): ?int
    {
        if (preg_match('/\b(19|20)\d{2}\b/', (string) $this->volume_issue_tahun, $m) === 1) {
            return (int) $m[0];
        }

        return $this->created_at?->year;
    }

    /**
     * @return list<array{nama: string, peran: string, jenis_tim: ?string}>
     */
    private function resolveAnggota(?string $penulisUtama): array
    {
        $anggota = $this->proposal?->anggota ?? collect();

        return $anggota
            ->map(function ($a) {
                $nama = $a->pegawai?->nama_lengkap
                    ?? $a->mahasiswa?->nama_lengkap
                    ?? $a->nama_mahasiswa
                    ?? $a->nama_eksternal;

                return [
                    'nama' => $nama ? trim((string) $nama) : '',
                    'peran' => $a->peran_dalam_tim ?: 'Anggota',
                    'jenis_tim' => $a->jenis_tim,
                ];
            })
            ->filter(fn ($a) => $a['nama'] !== '' && $a['nama'] !== $penulisUtama)
            ->unique('nama')
            ->values()
            ->all();
    }
}
