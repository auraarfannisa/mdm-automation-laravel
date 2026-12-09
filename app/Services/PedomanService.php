<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PedomanService
{
    private array $byBase = [];
    private array $officialNames = [];

    public function __construct()
    {
        $rows = DB::table('pedoman_wilayah')
            ->select(
                'PROVINSI',
                'KAB_KOTA',
                'KODE_PROVINSI',
                'KODE_KAB_KOTA'
            )
            ->whereNotNull('KAB_KOTA')
            ->get();

        foreach ($rows as $row) {
            $official = $this->normalizeOfficial($row->KAB_KOTA);

            if ($official === '') {
                continue;
            }

            $this->officialNames[$official] = [
                'provinsi' => $row->PROVINSI,
                'kab_kota' => $official,
                'kode_provinsi' => $row->KODE_PROVINSI,
                'kode_kab_kota' => $row->KODE_KAB_KOTA,
            ];

            $base = $this->baseName($official);

            if ($base !== '') {
                $this->byBase[$base][] = $official;
            }
        }

        foreach ($this->byBase as $base => $names) {
            $this->byBase[$base] = array_values(array_unique($names));
        }
    }

    /**
     * Normalisasi nama kabupaten/kota.
     */
    public function normalizeOfficial(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $s = strtoupper(trim($value));

        $s = preg_replace('/\s+/', ' ', $s);

        $s = preg_replace('/^KOTA (ADMINISTRASI|ADM\.?)\s+/', 'KOTA ', $s);

        $s = preg_replace('/^(KABUPATEN|KAB)(\.\s*|\s+)/', 'KAB. ', $s);

        $s = preg_replace('/^KOTA\s+/', 'KOTA ', $s);

        return trim($s);
    }

    /**
     * Mengambil jenis prefix wilayah.
     */
    private function prefixType(string $value): string
    {
        if (preg_match('/^(KAB|KOTA)\.?\s+/', $value, $matches)) {
            return str_replace('.', '', $matches[1]);
        }

        return '';
    }

    /**
     * Mengambil nama dasar wilayah tanpa prefix.
     * Dapat dipanggil oleh service lain.
     */
    public function baseName(string $value): string
    {
        return trim(
            preg_replace('/^(KAB|KOTA)\.?\s+/', '', $value)
        );
    }

    /**
     * Mencari kandidat nama wilayah dari master.
     */
    public function candidates(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $normalized = $this->normalizeOfficial($value);
        $base = $this->baseName($normalized);

        return $this->byBase[$base] ?? [];
    }

    /**
     * Mengubah nama wilayah menjadi nama resmi jika cocok.
     */
    public function canonicalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return $value;
        }

        $normalized = $this->normalizeOfficial($value);

        if ($normalized === '') {
            return $value;
        }

        $prefix = $this->prefixType($normalized);
        $base = $this->baseName($normalized);
        $candidates = $this->byBase[$base] ?? [];

        if (empty($candidates)) {
            return $normalized;
        }

        if (count($candidates) === 1) {
            $candidate = $candidates[0];

            if ($prefix === '' || str_starts_with($candidate, $prefix)) {
                return $candidate;
            }

            return $normalized;
        }

        if ($prefix !== '') {
            foreach ($candidates as $candidate) {
                if (str_starts_with($candidate, $prefix)) {
                    return $candidate;
                }
            }
        }

        return $normalized;
    }

    /**
     * Memastikan nama wilayah terdaftar di master.
     */
    public function isOfficial(string $value): bool
    {
        return isset(
            $this->officialNames[$this->normalizeOfficial($value)]
        );
    }

    /**
     * Mengambil seluruh nama kabupaten/kota resmi.
     */
    public function allOfficialNames(): array
    {
        $names = array_keys($this->officialNames);

        sort($names);

        return $names;
    }

    /**
     * Statistik lookup pedoman.
     */
    public function stats(): array
    {
        return [
            'total_wilayah' => count($this->officialNames),
            'total_base' => count($this->byBase),
            'ambiguous_base' => count(
                array_filter(
                    $this->byBase,
                    fn ($items) => count($items) > 1
                )
            ),
        ];
    }
}
