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
            ->select('PROVINSI', 'KAB_KOTA', 'KODE_PROVINSI', 'KODE_KAB_KOTA')
            ->get();

        foreach ($rows as $row) {
            $official = $this->normalizeOfficial($row->KAB_KOTA);
            $base = $this->baseName($official);

            if ($base === '') {
                continue;
            }

            $this->byBase[$base][] = $official;
            $this->officialNames[$official] = true;
        }
    }

    /**
     * Normalisasi prefix administratif.
     */
    public function normalizeOfficial(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $s = strtoupper(trim(preg_replace('/\s+/', ' ', $value)));

        $s = preg_replace(
            '/^KOTA (ADMINISTRASI|ADM\.?) /',
            'KOTA ',
            $s
        );

        $s = preg_replace(
            '/^(KABUPATEN|KAB)(\.\s*|\s+)/',
            'KAB. ',
            $s
        );

        return trim($s);
    }

    /**
     * Mengambil prefix jenis wilayah.
     * Return: KAB, KOTA, atau string kosong.
     */
    public function prefixType(string $value): string
    {
        $s = $this->normalizeOfficial($value);

        if (preg_match('/^(KAB|KOTA)\.?\s+/', $s, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Mengambil nama dasar tanpa prefix/tanda baca.
     * Contoh: KAB. BOGOR -> BOGOR
     */
    public function baseName(string $value): string
    {
        $s = $this->normalizeOfficial($value);

        $s = preg_replace('/^(KAB|KOTA)\.?\s+/', '', $s);

        return preg_replace('/[^A-Z0-9]/', '', $s);
    }

    /**
     * Mengembalikan kandidat wilayah dari database berdasarkan nama dasar.
     */
    public function candidates(string $value): array
    {
        $base = $this->baseName($value);

        return $this->byBase[$base] ?? [];
    }

    /**
     * Kanonisasi wilayah berdasarkan pedoman database.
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

        // Jika hanya ada satu kandidat, gunakan nama resmi.
        if (count($candidates) === 1) {
            $candidate = $candidates[0];

            if ($prefix === '' || str_starts_with($candidate, $prefix)) {
                return $candidate;
            }

            // Prefix input bertentangan dengan data pedoman.
            return $normalized;
        }

        // Jika nama ambigu, gunakan prefix untuk menentukan jenis wilayah.
        if ($prefix !== '') {
            foreach ($candidates as $candidate) {
                if (str_starts_with($candidate, $prefix)) {
                    return $candidate;
                }
            }
        }

        // Ambigu dan tidak memiliki prefix: jangan menebak.
        return $normalized;
    }

    /**
     * Apakah nama wilayah exact match terhadap pedoman?
     */
    public function isOfficial(string $value): bool
    {
        return isset($this->officialNames[$this->normalizeOfficial($value)]);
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
                array_filter($this->byBase, fn ($items) => count($items) > 1)
            ),
        ];
    }
}