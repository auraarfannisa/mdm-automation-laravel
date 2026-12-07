<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SegmentService
{
    /**
     * Pilihan segment dari aplikasi Python lama.
     * Nilai di luar daftar tetap dipertahankan jika ditemukan di database.
     */
    private const SEGMENT_OPTIONS = [
        'APT',
        'HANDOVER',
        'INS',
        'INS.PST',
        'KFA',
        'MMR',
        'PBF',
        'PKM',
        'PMI',
        'POL',
        'RET',
        'RS.PEM',
        'RS.SWA',
        'RS.TNI-POL',
        'RS.UNIV',
        'TDR',
        'TDR.PST',
        'TOB',
        'USE',
        'LAB',
        'PEHA',
    ];

    /**
     * CHANNEL OUTLET -> SEGMENT
     * Hanya channel yang pasti dikonversi.
     * Urutan mapping mengikuti Python lama.
     */
    private const CHANNEL_MAPPING = [
        [
            'pattern' => '/^PHARMACY REGULAR \(REG\)$/',
            'segment' => 'APT',
        ],
        [
            'pattern' => '/^HOSPITAL PRIVATE \(PVT\)$/',
            'segment' => 'RS.SWA',
        ],
        [
            'pattern' => '/^PUSKESMAS\b/',
            'segment' => 'PKM',
        ],
        [
            'pattern' => '/^APOTEK\b/',
            'segment' => 'APT',
        ],
        [
            'pattern' => '/^DINKES\b/',
            'segment' => 'TDR',
        ],
        [
            'pattern' => '/^PBF (REGULAR|SUBDIST)\b/',
            'segment' => 'PBF',
        ],
        [
            'pattern' => '/^KLINIK\b/',
            'segment' => 'POL',
        ],
        [
            'pattern' => '/^HEALTH PUBLIC CENTRE \(PUSKESMAS\)$/',
            'segment' => 'PKM',
        ],
        [
            'pattern' => '/^RUMAH SAKIT SWASTA\b/',
            'segment' => 'RS.SWA',
        ],
    ];

    /**
     * Segment yang diperlakukan setara.
     */
    private const SEGMENT_EQUIVALENTS = [
        'DINKES' => 'TDR',
    ];

    /**
     * Normalisasi nilai segment.
     */
    public function normalize(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = strtoupper(trim($value));

        // Normalisasi whitespace, tanpa mengubah struktur kode segment.
        $value = preg_replace('/[\s_]+/', ' ', $value);

        return trim($value);
    }

    /**
     * Normalisasi channel sebelum pencocokan.
     */
    public function normalizeChannel(?string $channel): string
    {
        if ($channel === null) {
            return '';
        }

        $channel = strtoupper(trim($channel));

        return preg_replace('/[\s_]+/', ' ', $channel);
    }

    /**
     * Konversi channel ke segment.
     *
     * Return null apabila channel tidak termasuk mapping pasti.
     */
    public function segmentFromChannel(?string $channel): ?string
    {
        $normalized = $this->normalizeChannel($channel);

        if ($normalized === '') {
            return null;
        }

        foreach (self::CHANNEL_MAPPING as $mapping) {
            if (preg_match($mapping['pattern'], $normalized)) {
                return $mapping['segment'];
            }
        }

        return null;
    }

    /**
     * Segment yang ekuivalen secara bisnis.
     * DINKES dianggap sama dengan TDR.
     */
    public function canonical(?string $segment): string
    {
        $segment = $this->normalize($segment);

        return self::SEGMENT_EQUIVALENTS[$segment] ?? $segment;
    }

    /**
     * Periksa kesetaraan dua segment.
     */
    public function isEquivalent(
        ?string $segmentA,
        ?string $segmentB
    ): bool {
        $a = $this->canonical($segmentA);
        $b = $this->canonical($segmentB);

        if ($a === '' || $b === '') {
            return false;
        }

        return $a === $b;
    }

    /**
     * Ambil seluruh segment resmi dari database.
     */
    public function officialSegments(): array
    {
        return DB::table('pedoman_segment')
            ->orderBy('SEGMENT')
            ->pluck('SEGMENT')
            ->map(fn ($value) => $this->normalize($value))
            ->filter(fn ($value) => $value !== '')
            ->unique()
            ->values()
            ->toArray();
    }

    /**
     * Periksa apakah segment terdaftar pada pedoman.
     */
    public function isOfficial(?string $segment): bool
    {
        $segment = $this->normalize($segment);

        if ($segment === '') {
            return false;
        }

        return DB::table('pedoman_segment')
            ->whereRaw('UPPER(TRIM("SEGMENT")) = ?', [$segment])
            ->exists();
    }

    /**
     * Ambil kode segment dari pedoman.
     */
    public function codeFor(?string $segment): ?int
    {
        $segment = $this->normalize($segment);

        if ($segment === '') {
            return null;
        }

        $result = DB::table('pedoman_segment')
            ->whereRaw('UPPER(TRIM("SEGMENT")) = ?', [$segment])
            ->value('KODE_SEGMENT');

        return $result === null ? null : (int) $result;
    }

    /**
     * Opsi dropdown:
     * opsi default + nilai database + nilai tambahan yang sedang digunakan.
     *
     * Nilai tidak dikenal tidak dibuang.
     */
    public function options(array $additional = []): array
    {
        $databaseSegments = $this->officialSegments();

        $extra = array_map(
            fn ($value) => $this->normalize((string) $value),
            $additional
        );

        $all = array_merge(
            self::SEGMENT_OPTIONS,
            $databaseSegments,
            $extra
        );

        $all = array_filter(
            $all,
            fn ($value) => $value !== ''
        );

        $all = array_unique($all);

        return array_values($all);
    }

    /**
     * Validasi segment dan berikan detail status.
     */
    public function validate(?string $segment): array
    {
        $normalized = $this->normalize($segment);
        $canonical = $this->canonical($normalized);

        if ($normalized === '') {
            return [
                'segment' => '',
                'canonical' => '',
                'valid' => false,
                'code' => null,
                'status' => 'EMPTY',
            ];
        }

        $official = $this->isOfficial($canonical);

        return [
            'segment' => $normalized,
            'canonical' => $canonical,
            'valid' => $official,
            'code' => $official ? $this->codeFor($canonical) : null,
            'status' => $official ? 'VALID' : 'UNKNOWN',
        ];
    }
    /**
     * Daftar segment ekuivalen.
     */
    public function equivalents(): array
    {
        return self::SEGMENT_EQUIVALENTS;
    }

    /**
     * Mapping channel yang tersedia.
     */
    public function channelMappings(): array
    {
        return self::CHANNEL_MAPPING;
    }

    /**
     * Opsi default yang digunakan UI.
     */
    public function defaultOptions(): array
    {
        return self::SEGMENT_OPTIONS;
    }
}
