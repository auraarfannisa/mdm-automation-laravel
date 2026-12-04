<?php

namespace App\Services;

class NamaCleaner
{
    private const SEGMENT_SUFFIX = [
        'APT' => 'APT',
        'APOTEK' => 'APT',
        'KFA' => 'APT',
        'INSTANSI' => 'PT',
        'PMI' => 'PMI',
        'RS.PEM' => 'RS',
        'RS PEM' => 'RS',
        'RSUD' => 'RSUD',
        'RSUP' => 'RSUP',
        'RS.SWA' => 'RS',
        'RS.SWASTA' => 'RS',
        'RS IHC' => 'RS',
        'RS.TNI-POL' => 'RS',
        'RS.UNIV' => 'RS UNIV',
        'MMR' => 'MART',
        'TENDER' => 'TENDER',
        'PKM' => 'PKM',
        'RET' => 'TOKO',
        'LAB' => 'LAB',
        'POL' => 'KLINIK',
        'TOB' => 'TO',
        'INS' => 'INS',
        'PBF' => 'PT',
        'DINKES' => 'DINKES',
        'USE' => 'USE',
    ];

    private const SPECIAL_SUFFIX = [
        'RSAD',
        'RSAL',
        'RSAU',
        'RSPOL',
    ];

    /**
     * Bersihkan nama outlet dan segment.
     *
     * Return:
     * [
     *   'name' => nama dasar,
     *   'segment' => segment hasil,
     *   'suffix' => suffix khusus
     * ]
     */
    public function cleanNameParts(
        ?string $rawName,
        ?string $rawSegment
    ): array {
        if ($rawName === null || trim($rawName) === '') {
            return [
                'name' => '',
                'segment' => '',
                'suffix' => null,
            ];
        }

        $name = strtoupper(trim($rawName));
        $segment = strtoupper(trim($rawSegment ?? ''));

        // Normalisasi format Excel
        $name = preg_replace('/"{2,}/', '"', $name);
        $name = preg_replace('/\s+/', ' ', $name);
        $name = preg_replace('/\bK\s*-\s*24\b/', 'K24', $name);

        // PT di awal nama
        $hasPT = preg_match('/^PT\b/', $name) === 1;
        $name = preg_replace('/^PT\b\.?[\s,]*/', '', $name);

        // DINKES / DINAS KESEHATAN
        if (preg_match(
            '/^(DINAS\s+KESEHATAN|DINKES)\b\.?[\s,:-]*/',
            $name
        )) {
            $remaining = preg_replace(
                '/^(DINAS\s+KESEHATAN|DINKES)\b\.?[\s,:-]*/',
                '',
                $name
            );

            $remaining = preg_replace(
                '/\s*,\s*(DINKES|TDR)\.?\s*$/',
                '',
                $remaining
            );

            $remaining = $this->removeTrailingParentheses(trim($remaining));
            $base = $this->removeRegionPrefix($remaining);

            return [
                'name' => $base ?: 'DINAS KESEHATAN',
                'segment' => 'TDR',
                'suffix' => 'DINKES',
            ];
        }

        // PUTRI APT, BT SANGKAR -> PUTRI
        $name = preg_replace(
            '/^(.+?)\s+(APT|APOTEK|APOTIK)\.?\s*,.*$/',
            '$1',
            $name
        );

        // Deskriptor fasilitas setelah koma
        $name = preg_replace(
            '/\s*,\s*(?:KLINIK\s+(?:PRATAMA|UTAMA)\b.*|'
            . '(?:UTAMA|PRATAMA)\s+KLINIK\b.*|'
            . 'KLINIK\.?\s*|'
            . '(?:PUSKESMAS|PKM|PKU|APOTEK|APOTIK|APT|'
            . 'RUMAH\s+SAKIT|RS[A-Z]{0,5})\b.*)$/i',
            '',
            $name
        );

        // Kata layanan
        $name = preg_replace(
            '/\bRAWAT\s+(INAP|JALAN)\b/',
            ' ',
            $name
        );

        $name = preg_replace(
            '/\s+KLINIK\s+(PRATAMA|UTAMA)\b/',
            ' ',
            $name
        );

        $name = preg_replace('/\s+/', ' ', $name);
        $name = trim($name);

        $originalAfterPrefix = $name;

        // Buang lokasi setelah slash
        $name = preg_replace(
            '/\s*,?\s*(?:APT|APOTEK|APOTIK|'
            . 'KLINIK(?:\s+(?:PRATAMA|UTAMA))?|'
            . 'RSU?\.?|RSUD|RSUP|RSIA|RSAD|RSAL|RSAU|RSPOL)?'
            . '\s*\/\s*[A-Z0-9][A-Z0-9 .\'-]*$/i',
            '',
            $name
        );

        $name = preg_replace(
            '/\s*\/\s*[A-Z0-9][A-Z0-9 .\'-]*$/i',
            '',
            $name
        );

        // Keterangan lokasi dalam kurung di ujung nama
        $name = $this->removeTrailingParentheses($name);

        // // Buang embedded Kabupaten
        // $name = preg_replace(
        //     '/\s+KAB(?:UPATEN)?\.?\s+[A-Z][A-Z .\'-]*'
        //     . '(?:\s+\([A-Z0-9]+\))?$/',
        //     '',
        //     $name
        // );

        $name = preg_replace(
            '/\s+\(PML\)\s*$/',
            '',
            $name
        );

        // Konteks rumah sakit
        $hospitalContext =
            str_starts_with($segment, 'RS')
            || preg_match(
                '/^RS\b|\b(RS|RSU|RSUD|RSUP|RSIA|RSAD|RSAL|RSAU|RSB|RSJ|RUMAH SAKIT)\b/',
                $name
            );

        $specialSuffix = null;

        if ($hospitalContext) {
            $specialRules = [
                '/\bTNI\s*-?\s*AD\b/' => 'RSAD',
                '/\bTNI\s*-?\s*AL\b/' => 'RSAL',
                '/\bTNI\s*-?\s*AU\b/' => 'RSAU',
                '/\bBHAYANGKARA\b/' => 'RSPOL',
            ];

            foreach ($specialRules as $pattern => $suffix) {
                if (preg_match($pattern, $name)) {
                    $specialSuffix = $suffix;
                    break;
                }
            }
        }

        // Universitas / rumah sakit pendidikan
        $university = preg_match(
            '/\b(UNIVERSITAS|UNIV|FAKULTAS|FKUI|UGM)\b/',
            $name
        );

        if (
            $university
            && (
                str_starts_with($segment, 'RS')
                || preg_match('/\bRS\b/', $name)
            )
        ) {
            $segment = 'RS.UNIV';

            if ($specialSuffix === null) {
                $specialSuffix = 'RS UNIV';
            }
        }

        // Prefix RS khusus
        $specialPrefixes = [
            '/^RSIA\b\.?[\s,:-]*/' => 'IBU DAN ANAK ',
            '/^RSI\b\.?[\s,:-]*/' => 'ISLAM ',
            '/^RUMKIT\b[\s,:-]*/' => '',
        ];

        foreach ($specialPrefixes as $pattern => $replacement) {
            if (preg_match($pattern, $name)) {
                $remaining = trim(
                    preg_replace($pattern, '', $name)
                );

                if ($remaining !== '') {
                    $name = trim($replacement . $remaining);
                }

                break;
            }
        }

        // Prefix fasilitas generik, maksimal 3 pass

        // Prefix fasilitas generik, maksimal 3 pass
        $facilityPrefix =
            '/^(UPTD|UPT|PUSKESMAS|PKM|RUMAH\s+SAKIT|'
            . 'RSUD|RSUP|RSIA|RSAD|RSAL|RSAU|RSPOL|RSU?\.?|'
            . 'APOTEK|APOTIK|APT|AP|'
            . 'KLINIK\s+(PRATAMA|UTAMA)|KLINIK)\b'
            . '\.?\s*[,:-]?\s*/i';

        for ($i = 0; $i < 3; $i++) {
            $withoutPrefix = preg_replace(
                $facilityPrefix,
                '',
                $name,
                1
            );

            if (
                $withoutPrefix === $name
                || trim($withoutPrefix) === ''
            ) {
                break;
            }

            $name = trim($withoutPrefix);
        }

        // Buang prefix wilayah dari nama hasil cleansing
        $name = $this->removeRegionPrefix($name);

        // Deskriptor di akhir
        $name = preg_replace(
            '/(?:,\s*|\s+)KLINIK\s+(PRATAMA|UTAMA)\s*$/i',
            '',
            $name
        );

        $name = preg_replace(
            '/(?:,\s*)RSU\.?\s+APBD\s*$/i',
            '',
            $name
        );

        $name = preg_replace(
            '/(?:,\s*|\s+)(KLINIK|APOTEK|APOTIK|APT|'
            . 'RSU|RSUD|RSUP|RSIA)\.?\s*$/i',
            '',
            $name
        );

        $name = preg_replace(
            '/\s+APBD\s*$/i',
            '',
            $name
        );

        // Buang suffix segment dari nama
        $suffixes = array_unique(array_merge(
            array_values(self::SEGMENT_SUFFIX),
            self::SPECIAL_SUFFIX
        ));

        usort($suffixes, function ($a, $b) {
            return strlen($b) <=> strlen($a);
        });

        foreach ($suffixes as $suffix) {
            $quoted = preg_quote($suffix, '/');

            $name = preg_replace(
                '/,\s*' . $quoted . '\.?\s*$/i',
                '',
                $name
            );

            $name = preg_replace(
                '/\s+' . $quoted . '\.?\s*$/i',
                '',
                $name
            );
        }

        $name = preg_replace('/\s+/', ' ', $name);
        $name = trim($name, " ,.-");

        // Jika nama habis, gunakan nama wilayah dari nama awal
        if ($name === '') {
            $fallback = preg_replace(
                $facilityPrefix,
                '',
                $originalAfterPrefix,
                1
            );

            $fallback = $this->removeTrailingParentheses($fallback);
            $name = $this->removeRegionPrefix($fallback);
        }

        // DINKES pada segment input
        if ($segment === 'DINKES') {
            $segment = 'TDR';
            $specialSuffix = $specialSuffix ?? 'DINKES';
        }

        // PT sebagai suffix khusus
        if ($hasPT && $specialSuffix === null) {
            $specialSuffix = 'PT';
        }

        return [
            'name' => $name,
            'segment' => $segment,
            'suffix' => $specialSuffix,
        ];
    }

    /**
     * Susun nama akhir: NAMA (KOTA), SUFFIX
     */
    public function buildName(
        ?string $baseName,
        ?string $city,
        ?string $segment,
        ?string $specialSuffix = null
    ): string {
        $segment = strtoupper(trim($segment ?? ''));

        $suffix = (
            $specialSuffix !== null
            && trim($specialSuffix) !== ''
        )
            ? trim($specialSuffix)
            : (self::SEGMENT_SUFFIX[$segment] ?? '');

        $name = trim($baseName ?? '');

        if ($name === '') {
            return '';
        }

        if ($city !== null && trim($city) !== '') {
            $name .= ' (' . trim($city) . ')';
        }

        return $suffix !== ''
            ? $name . ', ' . $suffix
            : $name;
    }

    /**
     * Cleaner utama untuk nama + segment.
     */
    public function cleanNameAndSegment(
        ?string $rawName,
        ?string $rawSegment,
        ?string $city = null
    ): array {
        $parts = $this->cleanNameParts(
            $rawName,
            $rawSegment
        );

        return [
            'name_final' => $this->buildName(
                $parts['name'],
                $city,
                $parts['segment'],
                $parts['suffix']
            ),
            'name_base' => $parts['name'],
            'segment' => $parts['segment'],
            'suffix' => $parts['suffix'],
        ];
    }

    /**
     * Buang parenthetical trailing.
     * Kurung yang berisi angka atau corporate term dipertahankan.
     */
    private function removeTrailingParentheses(string $name): string
    {
        $preserved = [
            'PERSERO',
            'TBK',
            'PERSERO TBK',
            'PERSERO, TBK',
        ];

        while (true) {
            if (!preg_match('/\s*\(([^()]*)\)\s*$/', $name, $match)) {
                return $name;
            }

            $inside = trim($match[1]);

            if (
                preg_match('/\d/', $inside)
                || in_array($inside, $preserved, true)
            ) {
                return $name;
            }

            $name = trim(
                substr($name, 0, -strlen($match[0]))
            );
        }
    }

    /**
     * Hilangkan awalan wilayah.
     */
    private function removeRegionPrefix(string $name): string
    {
        $name = trim($name, " ,.-");

        $pattern =
            '/^(KABUPATEN|KAB|KOTA|PROVINSI|PROV)\b\.?\s+/i';

        while (preg_match($pattern, $name)) {
            $name = preg_replace($pattern, '', $name, 1);
            $name = trim($name, " ,.-");
        }

        return $name;
    }

    /**
     * Suffix segment yang tersedia.
     */
    public function getSegmentSuffixes(): array
    {
        return self::SEGMENT_SUFFIX;
    }

    /**
     * Daftar suffix khusus RS.
     */
    public function getSpecialSuffixes(): array
    {
        return self::SPECIAL_SUFFIX;
    }
}
