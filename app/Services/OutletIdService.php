<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ID_STR_OUTLET = KodeSegmen.KodeProvinsi.KodeKabKota.NomorUrut (mis. 3.12.45.678)
 * Prefix dari pedoman, nomor urut = tertinggi di master + 1. ID yang kosong TIDAK diisi ulang.
 */
class OutletIdService
{
    private ?array $segMap = null;
    private ?array $wilMap = null;
    private array $amb = [];

    public function __construct(
        private PedomanService $pedoman,
        private MasterOutletService $master,
        private BatchHistoryService $history,
    ) {
    }

    // ------------------------------------------------------------------
    // Kode pedoman
    // ------------------------------------------------------------------

    private function loadCodes(): void
    {
        if ($this->segMap !== null) {
            return;
        }
        $this->segMap = [];
        foreach (DB::table('pedoman_segment')->get() as $r) {
            $this->segMap[strtoupper(trim($r->SEGMENT))] = (int) $r->KODE_SEGMENT;
        }
        $this->wilMap = [];
        foreach (DB::table('pedoman_wilayah')->get() as $r) {
            $key = $this->pedoman->normalizeOfficial($r->KAB_KOTA);
            $kode = [(int) $r->KODE_PROVINSI, (int) $r->KODE_KAB_KOTA];
            if (isset($this->wilMap[$key]) && $this->wilMap[$key] !== $kode) {
                $this->amb[$key] = true;
            }
            $this->wilMap[$key] ??= $kode;
        }
    }

    public function hasPedoman(): bool
    {
        $this->loadCodes();

        return $this->segMap !== [] && $this->wilMap !== [];
    }

    public function segmentKnown(?string $seg): bool
    {
        $this->loadCodes();

        return isset($this->segMap[MasterOutletService::up($seg)]);
    }

    public function kotaKnown(?string $kota): bool
    {
        $this->loadCodes();

        return isset($this->wilMap[MasterOutletService::normKab($kota)]);
    }

    /** Prefix ID dari pedoman; cadangan: prefix yang sudah dipakai master untuk (kota, segmen). */
    public function prefixId(mixed $kota, mixed $seg, ?array $prefixMap = null): ?string
    {
        $this->loadCodes();
        $sc = $this->segMap[MasterOutletService::up($seg)] ?? null;
        $wc = $this->wilMap[MasterOutletService::normKab($kota)] ?? null;
        if ($sc !== null && $wc !== null) {
            return "{$sc}.{$wc[0]}.{$wc[1]}";
        }

        return ($prefixMap ?? [])[MasterOutletService::str($kota) . '|' . MasterOutletService::str($seg)] ?? null;
    }

    public function prefixFromId(mixed $id): ?string
    {
        return preg_match('/^(.*)\.(\d+)$/', MasterOutletService::str($id), $m) ? $m[1] : null;
    }

    /** Ambil nomor berikutnya untuk prefix; $seq dibawa sebagai referensi selama satu proses. */
    public function nextId(string $prefix, array &$seq): string
    {
        $seq[$prefix] = ($seq[$prefix] ?? 0) + 1;

        return $prefix . '.' . $seq[$prefix];
    }

    // ------------------------------------------------------------------
    // Validasi nama
    // ------------------------------------------------------------------

    /** Masalah pada PNAMLANG_AKHIR. Pola yang diharapkan: NAMA (KOTA), SEGMENT. */
    public function namaKotor(mixed $nama): array
    {
        $t = trim(MasterOutletService::str($nama));
        if ($t === '') {
            return [];
        }
        $m = [];
        if (str_contains($t, '-')) {
            $m[] = "ada tanda '-'";
        }
        if (substr_count($t, ',') > 1) {
            $m[] = "tanda ',' " . substr_count($t, ',') . ' kali';
        }
        if (str_contains($t, '/') || str_contains($t, '\\')) {
            $m[] = "ada tanda '/'";
        }
        if (preg_match('/[;:`@#*+=\[\]{}|<>?!~^_%$]/', $t)) {
            $m[] = 'ada simbol tidak lazim';
        }
        if (substr_count($t, '"') % 2) {
            $m[] = 'tanda petik tidak berpasangan';
        }
        if (substr_count($t, '(') !== substr_count($t, ')') || substr_count($t, '(') > 1 || preg_match('/\(\s*\)/', $t)) {
            $m[] = 'tanda kurung tidak wajar';
        }
        if (preg_match('/\s{2,}/', $t) || preg_match('/\.{2,}/', $t)) {
            $m[] = 'spasi/titik ganda';
        }
        if (preg_match('/^[\s,.\-]|[\s,\-]$/', $t)) {
            $m[] = 'diawali/diakhiri tanda baca';
        }
        if ($t !== strtoupper($t)) {
            $m[] = 'ada huruf kecil';
        }
        if (!preg_match('/,\s*[A-Z0-9][A-Z0-9 .]*$/', $t)) {
            $m[] = "belum ada ', SEGMENT' di akhir";
        }

        return $m;
    }

    // ------------------------------------------------------------------
    // Pemberian ID (pratinjau) + catatan pemeriksaan
    // ------------------------------------------------------------------

    /** {base nama kota => [jenis...]} dari tabel wilayah, untuk cek "Kota tidak ada di master_wilayah". Ter-cache. */
    public function knownFromWilayah(): ?array
    {
        return Cache::remember('mdm.known_wilayah', 86400, function () {
            $peta = [];
            try {
                foreach (DB::table('wilayah')->select('provinsi', 'kabupaten', 'kecamatan', 'kelurahan')->cursor() as $r) {
                    foreach ((array) $r as $v) {
                        if ($v === null || $v === '') {
                            continue;
                        }
                        [$j, $b] = MasterOutletService::kunciWilayah($v);
                        if ($b !== '') {
                            $peta[$b][$j] = true;
                        }
                    }
                }
            } catch (\Throwable) {
                return null;
            }

            return $peta ? array_map('array_keys', $peta) : null;
        });
    }

    public function kotaDikenal(string $kota, array $known): bool
    {
        [$j, $b] = MasterOutletService::kunciWilayah($kota);
        if (!isset($known[$b])) {
            return false;
        }

        return $j === '' || in_array('', $known[$b], true) || in_array($j, $known[$b], true);
    }

    /**
     * Beri ID_STR_OUTLET (pratinjau) + CATATAN_CEK + NAMA_KOTOR. Urutan: kota, segmen, nama.
     * Baris BUANG dilewati; baris GABUNG mengikuti ID outlet master (ID_MASTER_SAMA).
     *
     * @param array $maxSeq    prefix => nomor tertinggi (tidak diubah; salinan dipakai)
     * @param array $prefixMap "kota|segmen" => prefix (cadangan)
     */
    public function assign(array $rows, array $maxSeq, array $prefixMap, ?array $known = null): array
    {
        $this->loadCodes();
        $rows = array_values($rows);
        $nm = $kt = $sg = $idm = $gab = $aktif = [];
        foreach ($rows as $i => $r) {
            $rows[$i]['BUANG'] = (bool) ($r['BUANG'] ?? false);
            $rows[$i]['GABUNG'] = (bool) ($r['GABUNG'] ?? false);
            $nm[$i] = MasterOutletService::up($r['PNAMLANG_AKHIR'] ?? '');
            $kt[$i] = MasterOutletService::normKab($r['KOTA_BARU'] ?? '');
            $sg[$i] = MasterOutletService::up($r['SEGMENT_BARU'] ?? '');
            $idm[$i] = trim(MasterOutletService::str($r['ID_MASTER_SAMA'] ?? ''));
            $gab[$i] = $rows[$i]['GABUNG'] && $idm[$i] !== '' && !$rows[$i]['BUANG'];
            $aktif[$i] = !$rows[$i]['BUANG'] && !$gab[$i];
        }
        $hitung = [];
        foreach ($rows as $i => $_) {
            if ($aktif[$i]) {
                $k = "{$nm[$i]}|{$kt[$i]}|{$sg[$i]}";
                $hitung[$k] = ($hitung[$k] ?? 0) + 1;
            }
        }
        $order = array_keys(array_filter($aktif));
        usort($order, fn ($a, $b) => [$kt[$a] === '', $kt[$a], $sg[$a], $nm[$a]] <=> [$kt[$b] === '', $kt[$b], $sg[$b], $nm[$b]]);

        $seq = $maxSeq;
        $ambil = $this->amb;
        foreach ($rows as $i => $_) {
            $rows[$i]['ID_STR_OUTLET'] = '';
            $rows[$i]['CATATAN_CEK'] = '';
            $rows[$i]['NAMA_KOTOR'] = '';
        }
        foreach ($order as $i) {
            $notes = [];
            $k = $kt[$i];
            $s = $sg[$i];
            $sc = $this->segMap[$s] ?? null;
            $wc = $this->wilMap[$k] ?? null;
            if ($this->segMap && $this->wilMap) {
                if ($s === '') {
                    $notes[] = 'Segmen kosong';
                } elseif ($sc === null) {
                    $notes[] = "Segmen '{$s}' tidak ada di pedoman";
                }
                if ($k === '') {
                    $notes[] = 'Kota kosong';
                } elseif ($wc === null) {
                    $kand = $this->pedoman->candidates($k);
                    $notes[] = count($kand) > 1
                        ? "Kota '{$k}' ada sebagai " . implode(' dan ', $kand) . ' di pedoman; pilih salah satu di kolom KOTA_BARU'
                        : "Kota '{$k}' tidak ada di pedoman";
                } elseif (isset($ambil[$k])) {
                    $notes[] = 'Nama kota ganda di pedoman (pastikan provinsinya)';
                }
            } else {
                $notes[] = 'Pedoman ID belum diunggah';
            }
            $mp = $prefixMap[MasterOutletService::str($rows[$i]['KOTA_BARU'] ?? '') . '|' . MasterOutletService::str($rows[$i]['SEGMENT_BARU'] ?? '')] ?? null;
            $prefix = null;
            if ($sc !== null && $wc !== null) {
                $prefix = "{$sc}.{$wc[0]}.{$wc[1]}";
                if ($mp && $mp !== $prefix) {
                    $notes[] = "Prefix pedoman ({$prefix}) berbeda dari master ({$mp})";
                }
            } elseif ($mp) {
                $prefix = $mp;
                $notes[] = 'Prefix diambil dari master (tidak lengkap di pedoman)';
            }
            if ($prefix === null) {
                $notes[] = 'ID belum bisa dibuat (kode tidak ditemukan)';
            } else {
                $rows[$i]['ID_STR_OUTLET'] = $this->nextId($prefix, $seq);
            }
            if ($nm[$i] === '') {
                $notes[] = 'Nama kosong';
            }
            if ($s === 'RS.TNI-POL' && !preg_match('/,\s*(RSAD|RSAL|RSAU|RSPOL)\s*$/', strtoupper(MasterOutletService::str($rows[$i]['PNAMLANG_AKHIR'] ?? '')))) {
                $notes[] = 'Segmen RS.TNI-POL: suffix di belakang koma (RSAD/RSAL/RSAU/RSPOL) tidak bisa dipastikan; isi manual di PNAMLANG_AKHIR';
            }
            $kotor = $this->namaKotor($rows[$i]['PNAMLANG_AKHIR'] ?? '');
            if ($kotor) {
                $rows[$i]['NAMA_KOTOR'] = implode('; ', $kotor);
                $notes[] = 'Nama masih kotor: ' . $rows[$i]['NAMA_KOTOR'];
            }
            if ($rows[$i]['GABUNG'] && $idm[$i] === '') {
                $notes[] = 'GABUNG dipilih tetapi tidak ada outlet master yang cocok';
            }
            if ($nm[$i] !== '' && ($hitung["{$nm[$i]}|{$kt[$i]}|{$sg[$i]}"] ?? 0) > 1) {
                $notes[] = 'Muncul lebih dari sekali di file data baru';
            }
            if ($known && $k !== '' && !$this->kotaDikenal($k, $known)) {
                $notes[] = 'Kota tidak ada di master_wilayah';
            }
            $cd = $rows[$i]['_CATATAN_DUP'] ?? '';
            if (is_string($cd) && $cd !== '') {
                $notes[] = $cd;
            }
            $rows[$i]['CATATAN_CEK'] = implode('; ', $notes);
        }
        foreach ($rows as $i => $_) {
            if ($gab[$i]) {
                $rows[$i]['ID_STR_OUTLET'] = $idm[$i];
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Laporan ID (menu Riwayat > Riwayat ganti ID)
    // ------------------------------------------------------------------

    /** ID lengkap yang kosong (nomor urut 1..tertinggi per prefix yang tidak dipakai). */
    public function gapIds(): array
    {
        $per = [];
        foreach (DB::table(MasterOutletService::TABLE)->whereNotNull('ID_STR_OUTLET')->distinct()->pluck('ID_STR_OUTLET') as $id) {
            if (preg_match('/^(.*)\.(\d+)$/', (string) $id, $m)) {
                $per[$m[1]][(int) $m[2]] = true;
            }
        }
        ksort($per);
        $lama = $this->history->mapIdLama();
        $out = [];
        foreach ($per as $kode => $ada) {
            for ($n = 1, $max = max(array_keys($ada)); $n <= $max; $n++) {
                if (!isset($ada[$n])) {
                    $id = "{$kode}.{$n}";
                    $out[] = ['KODE_ID' => $id, 'KETERANGAN' => isset($lama[$id])
                        ? "ID lama, sudah diganti menjadi {$lama[$id]}" : 'Tidak ada riwayat penggantian'];
                }
            }
        }

        return $out;
    }

    /** Outlet yang kode ID-nya berbeda dari hasil SEGMENT_BARU + KOTA_BARU saat ini. ID_STR_SEHARUSNYA = kode sesuai + nomor berikutnya. */
    public function mismatchedIds(): array
    {
        if (!$this->hasPedoman()) {
            return [];
        }
        $rows = DB::select('SELECT DISTINCT ON ("ID_STR_OUTLET") "ID_STR_OUTLET" AS id, "KOTA_BARU" AS kota, "SEGMENT_BARU" AS seg, "PNAMLANG_AKHIR" AS nama '
            . 'FROM ' . MasterOutletService::TABLE . ' WHERE "ID_STR_OUTLET" IS NOT NULL ORDER BY "ID_STR_OUTLET"');
        $salah = [];
        foreach ($rows as $r) {
            $kini = $this->prefixFromId($r->id);
            $harus = $this->prefixId($r->kota, $r->seg);
            if ($harus !== null && $kini !== null && $kini !== $harus) {
                $salah[] = ['ID_STR_OUTLET' => $r->id, 'KOTA_BARU' => $r->kota, 'SEGMENT_BARU' => $r->seg,
                            'PNAMLANG_AKHIR' => $r->nama, '_kode' => $harus, '_kini' => $kini,
                            '_urut' => (int) substr(strrchr($r->id, '.'), 1)];
            }
        }
        usort($salah, fn ($a, $b) => [$a['_kode'], $a['_kini'], $a['_urut']] <=> [$b['_kode'], $b['_kini'], $b['_urut']]);
        $seq = $this->master->maxSeqByPrefix();
        foreach ($salah as &$s) {
            $s['ID_STR_SEHARUSNYA'] = $this->nextId($s['_kode'], $seq);
            unset($s['_kode'], $s['_kini'], $s['_urut']);
        }

        return $salah;
    }
}