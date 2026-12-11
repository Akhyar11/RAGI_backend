<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;

/**
 * Memeriksa apakah field yang dikirim sumber cocok dengan kontrak integrasi (seeder).
 * Dipakai oleh semua uji koneksi (custom API, PDDikti, SISTER), bukan hanya mengecek HTTP berhasil.
 */
class ApiIntegrationFieldChecker
{
    public const COCOK = 'cocok';
    public const SEBAGIAN = 'sebagian';
    public const TIDAK_COCOK = 'tidak_cocok';
    public const TIDAK_ADA_DATA = 'tidak_ada_data';

    /** Nama field dari satu baris/objek sampel (list -> baris pertama, objek asosiatif -> kuncinya). */
    public static function sampleFields(mixed $data): array
    {
        if (!is_array($data) || $data === []) {
            return [];
        }
        if (array_is_list($data)) {
            return isset($data[0]) && is_array($data[0]) && !array_is_list($data[0]) ? array_keys($data[0]) : [];
        }

        return array_keys($data);
    }

    /** Ambil daftar baris dari respons custom API ({data:[...]}, {data:{data:[...]}}, atau list langsung). */
    public static function extractRows(mixed $json): array
    {
        if (!is_array($json)) {
            return [];
        }
        if (array_is_list($json)) {
            return $json;
        }
        $data = $json['data'] ?? null;
        if (is_array($data) && array_is_list($data)) {
            return $data;
        }
        if (is_array($data) && isset($data['data']) && is_array($data['data']) && array_is_list($data['data'])) {
            return $data['data'];
        }

        return [];
    }

    /**
     * @param array $rows baris sampel penuh (untuk cek tipe), dipakai bila tersedia
     * @param array $fieldNames hanya nama field (PDDikti/SISTER; tanpa cek tipe)
     */
    public function check(IamApiIntegration $integration, string $source, array $rows = [], array $fieldNames = []): array
    {
        [$expected, $required, $types] = $this->expectation($integration, $source);

        $rows = array_values(array_filter($rows, 'is_array'));
        $present = $fieldNames;
        foreach ($rows as $row) {
            $present = array_merge($present, array_keys($row));
        }
        $present = array_values(array_unique(array_map('strval', $present)));

        $base = [
            'status' => self::TIDAK_ADA_DATA,
            'rows_checked' => count($rows),
            'expected_fields' => $expected,
            'required_fields' => $required,
            'matched_fields' => [],
            'missing_required' => [],
            'missing_optional' => [],
            'extra_fields' => [],
            'type_mismatches' => [],
            'message' => 'Sumber tidak mengembalikan data sampel, kecocokan field belum dapat diperiksa.',
        ];

        if ($expected === []) {
            $base['message'] = 'Kontrak field integrasi ini belum didefinisikan, kecocokan field tidak dapat diperiksa.';

            return $base;
        }
        if ($present === []) {
            return $base;
        }

        $matched = array_values(array_intersect($expected, $present));
        $missing = array_values(array_diff($expected, $present));
        $missingRequired = array_values(array_intersect($missing, $required));
        $missingOptional = array_values(array_diff($missing, $required));
        $extra = array_values(array_diff($present, $expected));

        $mismatches = [];
        foreach ($types as $field => $type) {
            foreach ($rows as $row) {
                if (!array_key_exists($field, $row)) {
                    continue;
                }
                $value = $row[$field];
                if ($value === null) {
                    if (in_array($field, $required, true)) {
                        $mismatches[$field] = ['field' => $field, 'expected' => $type, 'actual' => 'null'];
                        break;
                    }
                    continue;
                }
                if (!$this->typeMatches($type, $value)) {
                    $mismatches[$field] = ['field' => $field, 'expected' => $type, 'actual' => $this->jsonType($value)];
                    break;
                }
            }
        }

        $status = self::COCOK;
        if ($missingRequired !== [] || $matched === []) {
            $status = self::TIDAK_COCOK;
        } elseif ($missingOptional !== [] || $mismatches !== []) {
            $status = self::SEBAGIAN;
        }

        $message = match ($status) {
            self::COCOK => 'Semua field wajib dan field yang diharapkan sudah cocok dengan kontrak.',
            self::SEBAGIAN => 'Field wajib lengkap, tetapi ada field opsional yang tidak dikirim atau tipe data yang tidak sesuai.',
            default => $matched === [] && $missingRequired === []
                ? 'Tidak ada satu pun field sumber yang cocok dengan kontrak.'
                : 'Field wajib belum dikirim sumber: ' . implode(', ', $missingRequired) . '.',
        };

        return array_merge($base, [
            'status' => $status,
            'matched_fields' => $matched,
            'missing_required' => $missingRequired,
            'missing_optional' => $missingOptional,
            'extra_fields' => $extra,
            'type_mismatches' => array_values($mismatches),
            'message' => $message,
        ]);
    }

    /** @return array{0: array<int,string>, 1: array<int,string>, 2: array<string,string>} expected, required, types */
    private function expectation(IamApiIntegration $integration, string $source): array
    {
        $fromSchema = (array) ($integration->source_schemas[$source]['fields'] ?? []);
        $expected = array_map('strval', array_keys($fromSchema));
        $required = [];
        $types = [];

        // Hanya kontrak custom API yang punya expected_schema bertipe (payload ditetapkan sistem ini).
        if ($source === 'custom_api') {
            $items = $this->itemsSchema((array) $integration->expected_schema);
            $props = (array) ($items['properties'] ?? []);
            if ($props !== []) {
                $expected = array_values(array_unique(array_merge(array_map('strval', array_keys($props)), $expected)));
                $required = array_map('strval', (array) ($items['required'] ?? []));
                foreach ($props as $name => $def) {
                    if (isset($def['type']) && is_string($def['type'])) {
                        $types[(string) $name] = $def['type'];
                    }
                }
            }
        }

        return [$expected, $required, $types];
    }

    private function itemsSchema(array $schema): array
    {
        if (isset($schema['properties']['data']['items'])) {
            return (array) $schema['properties']['data']['items'];
        }
        if (isset($schema['items'])) {
            return (array) $schema['items'];
        }

        return $schema;
    }

    private function typeMatches(string $type, mixed $value): bool
    {
        return match ($type) {
            'string' => is_string($value) || is_int($value) || is_float($value),
            'integer' => is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1),
            'number' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)),
            'boolean' => is_bool($value) || in_array($value, [0, 1, '0', '1', 'true', 'false'], true),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value),
            default => true,
        };
    }

    private function jsonType(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => array_is_list($value) ? 'array' : 'object',
            default => 'null',
        };
    }
}
