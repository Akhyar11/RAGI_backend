<?php

namespace App\Http\Controllers\Sinapra\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

trait ResolvesSinapraListParams
{
    /**
     * Membaca jumlah item per halaman dari query `per_page` maupun `limit`.
     */
    protected function resolvePerPage(Request $request, int $default = 15, int $max = 100): int
    {
        $raw = $request->filled('per_page')
            ? $request->integer('per_page', $default)
            : ($request->filled('limit') ? $request->integer('limit', $default) : $default);

        return max(1, min($max, $raw));
    }

    /**
     * Membaca arah pengurutan dari `sort_order` maupun `sort_dir`.
     */
    protected function resolveSortDirection(Request $request, string $default = 'desc'): string
    {
        $raw = strtolower(trim((string) ($request->input('sort_order') ?? $request->input('sort_dir') ?? $default)));

        return $raw === 'asc' ? 'asc' : 'desc';
    }

    /**
     * Format metadata pagination seragam untuk komponen DataTable Frontend.
     *
     * @return array{current_page: int, per_page: int, total: int, last_page: int, from: ?int, to: ?int}
     */
    protected function formatPaginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
