<?php

namespace App\Services;

use App\Models\PedomanWilayah;

class KotaService
{
    /**
     * Alias kota populer / ibu kota kabupaten.
     * Port dari KAMUS_17_DAERAH pada aplikasi Python.
     */
    private const ALIAS_KOTA = [
        'SAMPIT' => 'KAB. KOTAWARINGIN TIMUR',
        'BATURAJA' => 'KAB. OGAN KOMERING ULU',
        'SUNGGUMINASA' => 'KAB. GOWA',
        'MUARABUNGO' => 'KAB. BUNGO',
        'MUARA BUNGO' => 'KAB. BUNGO',
        'TONDANO' => 'KAB. MINAHASA',
        'WATAMPONE' => 'KAB. BONE',
        'PADANGSIDEMPUAN' => 'KOTA PADANGSIDEMPUAN',
        'SEMARAPURA' => 'KAB. KLUNGKUNG',
        'SENGKANG' => 'KAB. WAJO',
        'TANJUNGTABALONG' => 'KAB. TABALONG',
        'TANJUNG TABALONG' => 'KAB. TABALONG',
        'BIAK' => 'KAB. BIAK NUMFOR',
        'AMBOINA' => 'KOTA AMBON',
        'LHOSEUMAWE' => 'KOTA LHOKSEUMAWE',
        'LHOKSEUMAWE' => 'KOTA LHOKSEUMAWE',
        'TANJUNG UBAN' => 'KAB. BINTAN',
        'TANJUNGUBAN' => 'KAB. BINTAN',
        'KUALATUNGKAL' => 'KAB. TANJUNG JABUNG BARAT',
        'KUALA TUNGKAL' => 'KAB. TANJUNG JABUNG BARAT',
        'MATARAM BARAT' => 'KOTA MATARAM',
        'MATARAMBARAT' => 'KOTA MATARAM',
        'SURABAYA BARAT' => 'KOTA SURABAYA',
        'SURABAYABARAT' => 'KOTA SURABAYA',
        'SOLO' => 'KOTA SURAKARTA',
        'PURWOKERTO' => 'KAB. BANYUMAS',
        'SERPONG' => 'KOTA TANGERANG SELATAN',
        'AMUNTAI' => 'KAB. HULU SUNGAI UTARA',
        'LIMBOTO' => 'KAB. GORONTALO',
        'LUBUKBASUNG' => 'KAB. AGAM',
        'LUBUK BASUNG' => 'KAB. AGAM',
        'POLEWALI' => 'KAB. POLEWALI MANDAR',
        'PLEIHARI' => 'KAB. TANAH LAUT',
        'PELAIHARI' => 'KAB. TANAH LAUT',
        'RANGKASBITUNG' => 'KAB. LEBAK',
        'TAHUNA' => 'KAB. KEPULAUAN SANGIHE',
        'TAKENGON' => 'KAB. ACEH TENGAH',
        'TANGGERONG' => 'KAB. KUTAI KARTANEGARA',
        'TENGGARONG' => 'KAB. KUTAI KARTANEGARA',
        'PUTUSSIBAU' => 'KAB. KAPUAS HULU',
        'KUALAKAPUAS' => 'KAB. KAPUAS',
        'KUALA KAPUAS' => 'KAB. KAPUAS',
        'PANYABUNGAN' => 'KAB. MANDAILING NATAL',
        'CIBINONG' => 'KAB. BOGOR',
        'CIPUTAT' => 'KOTA TANGERANG SELATAN',
        'BATUSANGKAR' => 'KAB. TANAH DATAR',
        'BATU SANGKAR' => 'KAB. TANAH DATAR',
    ];

    /**
     * Prefix wilayah yang dibersihkan dari input.
     */
    private const PREFIX_WILAYAH = [
        'KABUPATEN ADMINISTRASI ',
        'KOTA ADMINISTRASI ',
        'KABUPATEN ',
        'KAB. ',
        'KAB ',
        'KOTA ',
        'KECAMATAN ',
        'KEC. ',
        'KEC ',
        'KODYA ',
        'KODYA. ',
        'ADM. ',
        'KAB/KOTA ',
    ];

    /**
     * Membersihkan noise umum pada nama kota.
     */
    public function cleanRawNoise(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = trim($value);

        // Prefix nama distributor / apotek VIVA
        $value = preg_replace(
            '/^(VIVA\s+(APOTEK|APT\.?|FARMA)\b|APOTEK\s+VIVA\b)[\s\-:.]*/i',
            '',
            $value
        );

        // Variasi Pematangsiantar
        $value = preg_replace(
            '/\bP[\.\s]*SIANTAR[\.]*\b/i',
            'PEMATANG SIANTAR',
            $value
        );

        // Surakarta (Solo)
        $value = preg_replace(
            '/SURAKARTA\s*\(\s*SOLO\s*\)/i',
            'SURAKARTA',
            $value
        );

        // Noise cabang / depot
        $value = preg_replace(
            '/\b(DEPO|DC|CABANG|CAB\.?)\b/i',
            '',
            $value
        );

        // Hapus suffix angka
        $value = preg_replace('/-\s*\d+.*$/', '', $value);
        $value = preg_replace('/\s+\d+\s*$/', '', $value);

        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /**
     * Menghapus prefix wilayah.
     */
    public function stripPrefix(string $value): string
    {
        $value = $this->cleanRawNoise($value);

        foreach (self::PREFIX_WILAYAH as $prefix) {
            $result = preg_replace(
                '/^' . preg_quote($prefix, '/') . '/i',
                '',
                $value
            );

            if ($result !== $value) {
                return trim($result);
            }
        }

        return $value;
    }

    /**
     * Normalisasi nama kota: uppercase + whitespace.
     */
    public function normalize(string $value): string
    {
        $value = $this->stripPrefix($value);

        return strtoupper(trim(preg_replace('/\s+/', ' ', $value)));
    }

    /**
     * Key tanpa spasi dan tanda baca.
     */
    public function cleanZeroSpace(string $value): string
    {
        return preg_replace(
            '/[^A-Z]/',
            '',
            strtoupper($this->stripPrefix($value))
        );
    }

    /**
     * Mengambil hasil alias kota.
     */
    public function getAlias(string $value): ?string
    {
        $normalized = $this->normalize($value);
        $zeroSpace = $this->cleanZeroSpace($value);

        foreach (self::ALIAS_KOTA as $alias => $official) {
            if (
                $normalized === $alias ||
                $zeroSpace === preg_replace('/[^A-Z]/', '', $alias)
            ) {
                return $official;
            }
        }

        return null;
    }

    /**
     * Memisahkan prefix KAB / KOTA dari nama wilayah.
     */
    public function detectPrefixType(string $value): ?string
    {
        $value = strtoupper(trim($value));

        if (preg_match('/^(KOTA|KODYA)\b/', $value)) {
            return 'KOTA';
        }

        if (preg_match('/^(KABUPATEN|KAB\.?)\b/', $value)) {
            return 'KAB.';
        }

        return null;
    }

    /**
     * Format nama kabupaten/kota sesuai standar pedoman.
     */
    public function formatOfficial(string $value): string
    {
        $value = strtoupper(trim($value));

        $value = preg_replace('/\bADMINISTRASI\b/', '', $value);
        $value = preg_replace('/\bADM\.?\b/', '', $value);
        $value = trim(preg_replace('/\s+/', ' ', $value));

        if (str_starts_with($value, 'KOTA')) {
            $core = preg_replace('/^KOTA\s+/', '', $value);
            return 'KOTA ' . trim($core);
        }

        $core = preg_replace('/^KABUPATEN\s+/', '', $value);
        $core = preg_replace('/^KAB\.?\s+/', '', $core);

        return 'KAB. ' . trim($core);
    }

    /**
     * Standardisasi awal input kota.
     *
     * Output:
     * kota   : hasil standardisasi
     * status : CLEAN / RESOLVED_AUTO / REVIEW_MANUAL / EMPTY
     * note   : alasan hasil
     */

    public function standardize(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [
                'kota' => $value,
                'status' => 'EMPTY',
                'note' => 'Kolom kota kosong',
            ];
        }

        // Simpan tipe wilayah sebelum prefix dihapus.
        $prefixType = $this->detectPrefixType($value);

        // 1. Alias populer.
        $alias = $this->getAlias($value);

        if ($alias !== null) {
            return [
                'kota' => $alias,
                'status' => 'RESOLVED_AUTO',
                'note' => "Alias kota: {$value} -> {$alias}",
            ];
        }

        // 2. Bersihkan nama tanpa kehilangan tipe wilayah.
        $cleaned = $this->cleanRawNoise($value);
        $cleaned = strtoupper(trim(preg_replace('/\s+/', ' ', $cleaned)));

        // 3. Pertahankan prefix KOTA/KAB jika tersedia.
        if ($prefixType !== null) {
            $core = $this->stripPrefix($cleaned);

            $formatted = $prefixType . ' ' . $core;

            return [
                'kota' => $formatted,
                'status' => 'REVIEW_MANUAL',
                'note' => 'Prefix dipertahankan, perlu validasi pedoman wilayah',
            ];
        }

        // 4. Input tanpa prefix belum dapat dipastikan.
        return [
            'kota' => $this->normalize($cleaned),
            'status' => 'REVIEW_MANUAL',
            'note' => 'Jenis wilayah belum dapat dipastikan',
        ];
    }


    public function standardizeWithPedoman(
        ?string $value,
        PedomanService $pedoman
    ): array {
        if ($value === null || trim($value) === '') {
            return [
                'kota' => $value,
                'status' => 'EMPTY',
                'note' => 'Kolom kota kosong',
                'candidates' => [],
            ];
        }

        // 1. Cleaning input awal
        $cleaned = $this->cleanRawNoise($value);

        // 2. Resolusi alias eksplisit
        $alias = $this->getAlias($cleaned);

        if ($alias !== null) {
            $canonical = $pedoman->canonicalize($alias);

            return [
                'kota' => $canonical,
                'status' => 'RESOLVED_ALIAS',
                'note' => "Alias kota: {$value} -> {$canonical}",
                'candidates' => $pedoman->candidates($alias),
            ];
        }

        // 3. Lookup langsung ke pedoman wilayah
        $canonical = $pedoman->canonicalize($cleaned);
        $candidates = $pedoman->candidates($cleaned);

        // 4. Identifikasi apakah hasil sudah resmi
        if ($pedoman->isOfficial($canonical)) {
            return [
                'kota' => $canonical,
                'status' => 'RESOLVED_AUTO',
                'note' => 'Wilayah ditemukan dalam pedoman resmi',
                'candidates' => $candidates,
            ];
        }

        // 5. Nama ambigu atau belum dikenal
        return [
            'kota' => $canonical,
            'status' => 'REVIEW_MANUAL',
            'note' => count($candidates) > 1
                ? 'Nama wilayah ambigu, perlu verifikasi'
                : 'Wilayah tidak ditemukan dalam pedoman',
            'candidates' => $candidates,
        ];
    }
}