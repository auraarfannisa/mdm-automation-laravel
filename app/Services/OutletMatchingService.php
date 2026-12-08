<?php

namespace App\Services;

use RuntimeException;

/**
 * TAHAP 2: pencocokan data baru dengan master.
 *  - matchCust        : CUST_ID / tail CUST_ID sama dengan master -> keputusan per baris
 *  - detectDuplicates : nama+kota+segmen sama dengan master tetapi CUST_ID berbeda
 *  - process          : menjalankan semua tahap (setara run_mdm), TIDAK menulis ke database
 *  - applyReviewEdits : edit user di tabel review -> nama & ID dihitung ulang
 *  - buildPlan        : rencana simpan (setara selesaikan) untuk MasterOutletService::applyBatch
 */
class OutletMatchingService
{
    private const STOP_NAMA = ['APOTEK', 'APOTIK', 'APT', 'KLINIK', 'RS', 'RSU', 'RUMAH', 'SAKIT', 'TOKO', 'PT', 'CV', 'UD'];
    private const STOP_ALAMAT = ['JL', 'JALAN', 'NO', 'NOMOR', 'RT', 'RW', 'KEL', 'KELURAHAN', 'KEC', 'KECAMATAN', 'KAB', 'KOTA'];

    public const LABEL_AKSI = [
        'BARU' => 'ID BARU',
        'ELIMINASI' => 'HAPUS (duplikat)',
        'TIMPA' => 'PERBARUI NAMA MASTER',
        'TIMPA_GABUNG' => 'PERBARUI NAMA MASTER + GABUNG ROW',
        'GABUNG_LAMA' => 'GABUNG ROW (NAMA LAMA)',
    ];

    public const KOLOM_SAMA = [
        'ID_MASTER_SAMA', 'PNAMLANG_MASTER_SAMA', 'ALAMAT_MASTER_SAMA', 'SKOR_ALAMAT_SAMA',
        'CUST_ID_MASTER_SAMA', 'JML_ROW_MASTER_SAMA', '_NAMA_MASTER_SAMA', '_KOTA_MASTER_SAMA', '_SEG_MASTER_SAMA',
    ];

    public function __construct(
        private MasterOutletService $master,
        private OutletIdService $ids,
        private NamaCleaner $cleaner,
        private BatchHistoryService $history,
    ) {
    }

    // ------------------------------------------------------------------
    // Kemiripan teks
    // ------------------------------------------------------------------

    private function tokens(string $s, array $stop): array
    {
        $s = preg_replace('/[^A-Z0-9 ]/', ' ', strtoupper($s));
        $t = preg_split('/\s+/', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($t, fn ($x) => !in_array($x, $stop, true)));
    }

    private function ratio(string $a, string $b): float
    {
        if ($a === '' && $b === '') {
            return 1.0;
        }
        similar_text($a, $b, $p);

        return $p / 100;
    }

    /** Skor 0..1; null bila salah satu kosong. (similar_text sedikit berbeda dari difflib; kalibrasi ambang bila perlu.) */
    public function sim(mixed $a, mixed $b, array $stop = []): ?float
    {
        if ($a === null || $b === null || MasterOutletService::str($a) === '' || MasterOutletService::str($b) === '') {
            return null;
        }
        $ta = $this->tokens(MasterOutletService::str($a), $stop);
        $tb = $this->tokens(MasterOutletService::str($b), $stop);
        if (!$ta || !$tb) {
            return null;
        }
        $r1 = $this->ratio(implode(' ', $ta), implode(' ', $tb));
        sort($ta);
        sort($tb);

        return max($r1, $this->ratio(implode(' ', $ta), implode(' ', $tb)));
    }

    /** cust_id sama persis: tidak ada 'gabung'. Tail saja: 'timpa' selalu diikuti gabung row. */
    public function aksiSah(string $aksi, string $via): string
    {
        if ($aksi === 'SAMA') {
            $aksi = 'ELIMINASI';
        }
        if ($via === 'CUST_ID') {
            return ['TIMPA_GABUNG' => 'TIMPA', 'GABUNG_LAMA' => 'ELIMINASI'][$aksi] ?? $aksi;
        }

        return $aksi === 'TIMPA' ? 'TIMPA_GABUNG' : $aksi;
    }

    // ------------------------------------------------------------------
    // Pencocokan cust_id / tail
    // ------------------------------------------------------------------

    private function emptyMatch(): array
    {
        return ['eliminasi' => [], 'manual' => [], 'update' => [], 'gabung' => [], 'semua' => [],
                'paksa_baru' => [], 'info' => [], 'master_rows' => []];
    }

    /**
     * @param array $cfg {kol_baru:{cust_id,alamat,distributor}, kol_master:{...}, ambang_nama, ambang_alamat,
     *                    lingkup_distributor, min_tail, distributor_khusus[]}
     * @param array $keputusan [BARIS_EXCEL => 'BARU'|'ELIMINASI'|'TIMPA'|'GABUNG_LAMA'|'TIMPA_GABUNG']
     */
    public function matchCust(array $rows, array $cfg, array $keputusan): array
    {
        $h = $this->emptyMatch();
        $kb = $cfg['kol_baru'] ?? [];
        $km = $cfg['kol_master'] ?? [];
        if (empty($kb['cust_id']) || empty($km['cust_id'])) {
            $h['info'][] = 'Pencocokan cust_id dilewati: kolom cust_id tidak ada di ' . (empty($kb['cust_id']) ? 'data baru' : 'master') . '.';

            return $h;
        }
        $khusus = array_values(array_filter(array_map(fn ($t) => strtoupper(trim($t)), $cfg['distributor_khusus'] ?? [])));
        $adaDist = !empty($kb['distributor']) && !empty($km['distributor']);
        $pakaiDist = !empty($cfg['lingkup_distributor']) && $adaDist;
        $tailAktif = $adaDist && $khusus;
        $minTail = $cfg['min_tail'] ?? 3;
        if (!$adaDist) {
            $h['info'][] = 'Kolom distributor tidak ada di data baru/master: cust_id dicocokkan tanpa lingkup distributor, '
                . 'dan pencocokan tail cust_id tidak dijalankan.';
        }
        $an = $cfg['ambang_nama'] ?? 0.80;
        $aa = $cfg['ambang_alamat'] ?? 0.70;
        $adaAlamat = !empty($kb['alamat']) && !empty($km['alamat']);
        if (!$adaAlamat) {
            $h['info'][] = 'Kolom alamat tidak ada di data baru/master: kemiripan dinilai dari nama saja.';
        }

        $isKhusus = function ($d) use ($khusus) {
            $dn = MasterOutletService::normDist($d);
            if ($dn === '') {
                return false;
            }
            foreach ($khusus as $t) {
                if (preg_match('/\b' . preg_quote($t, '/') . '\b/', $dn)) {
                    return true;
                }
            }

            return false;
        };
        $tailOf = fn (string $c) => trim(substr(strrchr($c, '-'), 1));

        // --- indeks master via query terarah ---
        $custs = [];
        $tails = [];
        foreach ($rows as $r) {
            $c = MasterOutletService::normId($r[$kb['cust_id']] ?? null);
            if ($c === null) {
                continue;
            }
            $custs[] = $c;
            if ($tailAktif && str_contains($c, '-') && $isKhusus($r[$kb['distributor']] ?? '')) {
                $t = $tailOf($c);
                if (strlen($t) >= $minTail) {
                    $tails[] = $t;
                }
            }
        }
        $idx1 = [];
        $idx2 = [];
        foreach ($this->master->rowsByCustIds($km['cust_id'], $custs) as $m) {
            $c = MasterOutletService::normId($m[$km['cust_id']] ?? null);
            if ($c !== null) {
                $idx1[($pakaiDist ? MasterOutletService::normDist($m[$km['distributor']] ?? '') : '') . '|' . $c][] = $m;
            }
        }
        if ($tails) {
            foreach ($this->master->rowsByTails($km['cust_id'], $tails) as $m) {
                $c = MasterOutletService::normId($m[$km['cust_id']] ?? null);
                if ($c === null || !str_contains($c, '-') || !$isKhusus($m[$km['distributor']] ?? '')) {
                    continue;
                }
                $t = $tailOf($c);
                if (strlen($t) >= $minTail) {
                    $idx2[($pakaiDist ? MasterOutletService::normDist($m[$km['distributor']] ?? '') : '') . '|' . $t][] = $m;
                }
            }
        }

        // --- pass 1: pilih kandidat terbaik ---
        $pend = [];
        foreach ($rows as $row) {
            $c = MasterOutletService::normId($row[$kb['cust_id']] ?? null);
            if ($c === null) {
                continue;
            }
            $dRaw = !empty($kb['distributor']) ? ($row[$kb['distributor']] ?? '') : '';
            $dn = $pakaiDist ? MasterOutletService::normDist($dRaw) : '';
            $cand = $idx1[$dn . '|' . $c] ?? [];
            $via = 'CUST_ID';
            if (!$cand && $tailAktif && str_contains($c, '-') && $isKhusus($dRaw)) {
                $t = $tailOf($c);
                if (strlen($t) >= $minTail) {
                    $cand = $idx2[$dn . '|' . $t] ?? [];
                    $via = 'TAIL CUST_ID';
                }
            }
            if (!$cand) {
                continue;
            }
            $alamatB = !empty($kb['alamat']) ? ($row[$kb['alamat']] ?? null) : null;
            $best = null;
            foreach ($cand as $m) {
                $sn = $this->sim(MasterOutletService::tanpaKota($row['PNAMLANG_AKHIR'] ?? ''), MasterOutletService::tanpaKota($m['PNAMLANG_AKHIR'] ?? ''), self::STOP_NAMA);
                $sa = $adaAlamat ? $this->sim($alamatB, $m[$km['alamat']] ?? null, self::STOP_ALAMAT) : null;
                $okN = $sn !== null && $sn >= $an;
                $okA = $sa === null || $sa >= $aa;
                $skor = [$okN && $okA, ($sn ?? 0) + ($sa ?? 0)];
                if ($best === null || $skor > $best[0]) {
                    $best = [$skor, $m, $sn, $sa, $okN, $okA];
                }
            }
            $pend[] = [$row, $via, $dRaw, $alamatB, count($cand), $best];
        }
        $h['master_rows'] = $this->master->rowsGroupedById(array_map(fn ($p) => (string) $p[5][1]['ID_STR_OUTLET'], $pend));

        // --- pass 2: susun record ---
        foreach ($pend as [$row, $via, $dRaw, $alamatB, $nCand, $best]) {
            [, $m, $sn, $sa, $okN, $okA] = $best;
            $sebab = (!$okN && !$okA) ? 'NAMA & ALAMAT BERUBAH' : (!$okN ? 'NAMA BERUBAH' : (!$okA ? 'ALAMAT BERUBAH' : 'MIRIP'));
            $idM = (string) $m['ID_STR_OUTLET'];
            $grup = $h['master_rows'][$idM] ?? [$m];
            $lain = [];
            foreach ($grup as $x) {
                $v = $x[$km['cust_id']] ?? null;
                if ($v !== null && $v !== '' && !in_array((string) $v, $lain, true)) {
                    $lain[] = (string) $v;
                }
            }
            $jenis = $via === 'CUST_ID' ? 'CUST_ID' : 'TAIL';
            $baris = $row['BARIS_EXCEL'];
            $rec = [
                'BARIS_EXCEL' => $baris, 'JENIS_MATCH' => $jenis, 'MATCH_PADA' => $via,
                'CUST_ID_BARU' => $row[$kb['cust_id']] ?? null, 'DISTRIBUTOR_BARU' => !empty($kb['distributor']) ? $dRaw : '',
                'PNAMLANG_ASAL' => $row['PNAMLANG_ASAL'] ?? null, 'PNAMLANG_BARU' => $row['PNAMLANG_AKHIR'] ?? null,
                'ALAMAT_BARU' => $alamatB, 'KOTA_BARU' => $row['KOTA_BARU'] ?? null, 'SEGMENT_BARU' => $row['SEGMENT_BARU'] ?? null,
                'ID_STR_OUTLET_MASTER' => $idM, 'CUST_ID_MASTER' => $m[$km['cust_id']] ?? null,
                'DISTRIBUTOR_MASTER' => !empty($km['distributor']) ? ($m[$km['distributor']] ?? '') : '',
                'PNAMLANG_MASTER' => $m['PNAMLANG_AKHIR'] ?? null,
                'ALAMAT_MASTER' => !empty($km['alamat']) ? ($m[$km['alamat']] ?? null) : null,
                'KOTA_MASTER' => $m['KOTA_BARU'] ?? null, 'SEGMENT_MASTER' => $m['SEGMENT_BARU'] ?? null,
                'JML_ROW_ID_STR_MASTER' => count($grup),
                'CUST_ID_DI_ID_STR' => implode(', ', array_slice($lain, 0, 8)) . (count($lain) > 8 ? ' ...' : ''),
                'JML_KANDIDAT' => $nCand,
                'SKOR_NAMA' => $sn === null ? null : round($sn, 2), 'SKOR_ALAMAT' => $sa === null ? null : round($sa, 2),
                'KEMIRIPAN' => $sebab, 'SARAN' => ($okN && $okA) ? '' : $sebab . ': periksa, bisa outlet berbeda',
                'NAMA_KOTOR' => implode('; ', $this->ids->namaKotor($row['PNAMLANG_AKHIR'] ?? '')),
                '_KOTA' => $row['KOTA_BARU'] ?? null, '_SEG' => $row['SEGMENT_BARU'] ?? null,
            ];
            $kep = $keputusan[$baris] ?? null;
            $aksi = !$kep ? null : ($kep === 'BARU' ? 'BARU' : $this->aksiSah($kep, $jenis));
            $rec['AKSI'] = $aksi;
            $h['semua'][] = $rec;
            if ($aksi === null) {
                $h['manual'][] = $rec;
            } elseif ($aksi === 'BARU') {
                $h['paksa_baru'][$baris] = true;
            } elseif ($aksi === 'ELIMINASI') {
                $h['eliminasi'][] = $rec;
            } else {
                if (in_array($aksi, ['TIMPA', 'TIMPA_GABUNG'], true)) {
                    $h['update'][] = $rec;
                }
                if (in_array($aksi, ['GABUNG_LAMA', 'TIMPA_GABUNG'], true)) {
                    $h['gabung'][] = $rec;
                }
            }
        }

        return $h;
    }

    // ------------------------------------------------------------------
    // Duplikat nama+kota+segmen (CUST_ID berbeda)
    // ------------------------------------------------------------------

    private function detectDuplicates(array $rows, array $cfg, array $state, array $paksaBaru, array $mrows): array
    {
        if (!$rows) {
            return $rows;
        }
        $idx = $this->master->nameIndex();
        $overlay = [];
        foreach ($state as $orig => $st) {
            $overlay[MasterOutletService::nameKey($st['nama'], $st['kota'], $st['segmen'])][] = (string) $orig;
        }
        $keys = [];
        $need = [];
        foreach ($rows as $i => $r) {
            $k = MasterOutletService::nameKey($r['PNAMLANG_AKHIR'] ?? '', $r['KOTA_BARU'] ?? '', $r['SEGMENT_BARU'] ?? '');
            $keys[$i] = $k;
            $c = array_values(array_unique(array_merge(
                array_filter($idx[$k] ?? [], fn ($id) => !isset($state[$id])),
                $overlay[$k] ?? []
            )));
            if ($c) {
                $need[$i] = $c;
            }
        }
        $perlu = array_diff(array_unique(array_merge(...array_values($need) ?: [[]])), array_keys($mrows));
        $mrows += $perlu ? $this->master->rowsGroupedById($perlu) : [];

        $kolAB = ($cfg['kol_baru']['alamat'] ?? null) ?: MasterOutletService::detectColumn(array_keys($rows[0]), 'alamat');
        $kolCM = ($cfg['kol_master']['cust_id'] ?? null) ?: null;
        $kolAM = ($cfg['kol_master']['alamat'] ?? null) ?: null;
        $contoh = reset($mrows);
        if (!$kolAM && $contoh) {
            $kolAM = MasterOutletService::detectColumn(array_keys($contoh[0]), 'alamat');
        }
        $pakaiAlamat = $kolAB && $kolAM;

        foreach ($rows as $i => $r) {
            $rows[$i]['_CATATAN_DUP'] = '';
            foreach (self::KOLOM_SAMA as $c) {
                $rows[$i][$c] = null;
            }
            if (!isset($need[$i])) {
                continue;
            }
            $cand = $need[$i];
            if ($this->ids->namaKotor($r['PNAMLANG_AKHIR'] ?? '')) {
                $cur = $state[$cand[0]]['id_baru'] ?? $cand[0];
                $rows[$i]['_CATATAN_DUP'] = "Nama masih kotor, sehingga belum dicocokkan dengan master; setelah dibersihkan kemungkinan sama dengan outlet master {$cur}. "
                    . 'Perbaiki nama (tahap 1) lalu jalankan ulang pencocokan';
                continue;
            }
            if (isset($paksaBaru[$r['BARIS_EXCEL']])) {
                continue;
            }
            $skor = null;
            $best = $cand[0];
            if ($pakaiAlamat) {
                foreach ($cand as $id) {
                    foreach ($mrows[$id] ?? [] as $m) {
                        $s = $this->sim($r[$kolAB] ?? null, $m[$kolAM] ?? null, self::STOP_ALAMAT);
                        if ($s !== null && ($skor === null || $s > $skor)) {
                            $skor = $s;
                            $best = $id;
                        }
                    }
                }
            }
            $st = $state[$best] ?? null;
            $idNow = $st['id_baru'] ?? $best;
            $grup = $mrows[$best] ?? [];
            $first = $grup[0] ?? [];
            $info = $skor !== null ? 'alamat mirip ' . number_format($skor, 2) : 'alamat tidak dapat dibandingkan';
            $rows[$i]['_CATATAN_DUP'] = "Nama+kota+segmen sama dengan outlet master {$idNow} ({$info}), tetapi CUST_ID berbeda; "
                . "wajib diputuskan: centang GABUNG (jadi row baru ber-ID {$idNow}) jika outlet yang sama, setujui jika outlet berbeda (jadi ID baru), atau HAPUS";
            $namaM = $st['nama'] ?? ($first['PNAMLANG_AKHIR'] ?? '');
            $rows[$i]['ID_MASTER_SAMA'] = $idNow;
            $rows[$i]['ALAMAT_MASTER_SAMA'] = $pakaiAlamat ? ($first[$kolAM] ?? null) : null;
            $rows[$i]['_NAMA_MASTER_SAMA'] = $namaM;
            $rows[$i]['_KOTA_MASTER_SAMA'] = $st['kota'] ?? ($first['KOTA_BARU'] ?? null);
            $rows[$i]['_SEG_MASTER_SAMA'] = $st['segmen'] ?? ($first['SEGMENT_BARU'] ?? null);
            $rows[$i]['PNAMLANG_MASTER_SAMA'] = $namaM;
            $rows[$i]['SKOR_ALAMAT_SAMA'] = $skor === null ? null : round($skor, 2);
            $rows[$i]['JML_ROW_MASTER_SAMA'] = count($grup);
            if ($kolCM) {
                $cl = [];
                foreach ($grup as $x) {
                    $v = $x[$kolCM] ?? null;
                    if ($v !== null && $v !== '' && !in_array((string) $v, $cl, true)) {
                        $cl[] = (string) $v;
                    }
                }
                $rows[$i]['CUST_ID_MASTER_SAMA'] = implode(', ', array_slice($cl, 0, 8)) . (count($cl) > 8 ? ' ...' : '');
            }
        }

        return $rows;
    }

    /** Semua baris master ber-ID_STR tertentu, diurutkan dari yang paling mirip (panel perbandingan). */
    public function masterSerupa(string $idStr, mixed $namaBaru, mixed $alamatBaru, ?array $rowsMaster = null): array
    {
        $sub = $rowsMaster ?? $this->master->rowsByIds([$idStr]);
        $kolA = $sub ? MasterOutletService::detectColumn(array_keys($sub[0]), 'alamat') : null;
        foreach ($sub as &$r) {
            $n = $this->sim(MasterOutletService::tanpaKota($namaBaru), MasterOutletService::tanpaKota($r['PNAMLANG_AKHIR'] ?? ''), self::STOP_NAMA);
            $a = $kolA ? $this->sim($alamatBaru, $r[$kolA] ?? null, self::STOP_ALAMAT) : null;
            $r['SKOR_NAMA'] = $n === null ? null : round($n, 2);
            $r['SKOR_ALAMAT'] = $a === null ? null : round($a, 2);
        }
        unset($r);
        usort($sub, fn ($x, $y) => [$y['SKOR_ALAMAT'] ?? -1, $y['SKOR_NAMA'] ?? -1] <=> [$x['SKOR_ALAMAT'] ?? -1, $x['SKOR_NAMA'] ?? -1]);

        return $sub;
    }

    // ------------------------------------------------------------------
    // Orkestrasi tahap 2 (setara run_mdm) — tidak menulis ke database
    // ------------------------------------------------------------------

    private function applyOverrides(array $rows, array $o): array
    {
        foreach ($rows as $i => $r) {
            $b = $r['BARIS_EXCEL'] ?? null;
            $k = $o['kota_override'][$b] ?? null;
            $s = $o['segmen_override'][$b] ?? null;
            $n = $o['nama_override'][$b] ?? null;
            if ($k || $s) {
                if ($k) {
                    $r['KOTA_BARU'] = $k;
                }
                if ($s) {
                    $r['SEGMENT_BARU'] = $s;
                }
                $r['PNAMLANG_AKHIR'] = $this->cleaner->buildName($r['_NAMA_DASAR'] ?? '', $r['KOTA_BARU'] ?? null, $r['SEGMENT_BARU'] ?? null, $r['_SUFIKS'] ?? null);
            }
            if ($n) {
                $r['PNAMLANG_AKHIR'] = $n;
            }
            $rows[$i] = $r;
        }

        return $rows;
    }

    private function copyCustColumns(array $rows, ?array $cfg): array
    {
        if (!$cfg) {
            return $rows;
        }
        foreach (['cust_id', 'alamat', 'distributor'] as $j) {
            $a = $cfg['kol_baru'][$j] ?? null;
            $b = $cfg['kol_master'][$j] ?? null;
            if ($a && $b && $a !== $b) {
                foreach ($rows as $i => $r) {
                    if (!array_key_exists($b, $r)) {
                        $rows[$i][$b] = $r[$a] ?? null;
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * @param array $cleaned hasil tahap 1 (sudah diperiksa user)
     * @param array $opts    cust_cfg, keputusan, kota_override, nama_override, segmen_override, master_nama_override, ganti_id, known
     */
    public function process(array $cleaned, array $opts): array
    {
        $cfg = $opts['cust_cfg'] ?? null;
        $keputusan = $opts['keputusan'] ?? [];
        $gantiId = (bool) ($opts['ganti_id'] ?? false);
        $known = $opts['known'] ?? null;
        $log = [];
        $idBerubah = [];
        $idTetap = [];
        $S = fn ($v) => MasterOutletService::str($v);
        $U = fn ($v) => MasterOutletService::up($v);

        $rows = $this->copyCustColumns($this->applyOverrides($cleaned, $opts), $cfg);
        $byBaris = [];
        foreach ($rows as $r) {
            $byBaris[$r['BARIS_EXCEL']] = $r;
        }
        $L = function (string $jenis, string $id, string $detail, ?array $row = null) use (&$log) {
            $e = ['JENIS' => $jenis, 'ID_STR_OUTLET' => $id, 'DETAIL' => $detail];
            if ($row !== null) {
                $e += $this->history->snap($row);
            }
            $log[] = $e;
        };

        $seq = $this->master->maxSeqByPrefix();
        $prefixMap = $this->master->prefixMap();
        $hc = $cfg ? $this->matchCust($rows, $cfg, $keputusan) : $this->emptyMatch();
        foreach ($hc['info'] as $t) {
            $L('INFO', '', $t);
        }
        $mrows = $hc['master_rows'];
        $state = [];
        $touch = function (string $id) use (&$state, &$mrows) {
            if (isset($state[$id])) {
                return;
            }
            if (!isset($mrows[$id])) {
                $mrows[$id] = $this->master->rowsByIds([$id]);
            }
            $g = $mrows[$id];
            $f = $g[0] ?? [];
            $state[$id] = [
                'id_lama' => $id, 'id_baru' => $id, 'nama' => MasterOutletService::str($f['PNAMLANG_AKHIR'] ?? ''),
                'kota' => $f['KOTA_BARU'] ?? null, 'segmen' => $f['SEGMENT_BARU'] ?? null, 'jml_row' => count($g),
                'lama' => [MasterOutletService::str($f['PNAMLANG_AKHIR'] ?? ''), $f['KOTA_BARU'] ?? null, $f['SEGMENT_BARU'] ?? null],
            ];
        };

        // 1. nama master yang diedit user
        $petaRec = [];
        foreach ($hc['semua'] as $r) {
            $petaRec[$r['BARIS_EXCEL']] = $r;
        }
        foreach ($opts['master_nama_override'] ?? [] as $b => $n) {
            if (!isset($petaRec[$b])) {
                continue;
            }
            $id = (string) $petaRec[$b]['ID_STR_OUTLET_MASTER'];
            $touch($id);
            $lama = $state[$id]['nama'];
            $state[$id]['nama'] = $n;
            $L('EDIT NAMA MASTER', $state[$id]['id_baru'], "{$state[$id]['jml_row']} baris ber-ID_STR sama: '{$lama}' -> '{$n}'", $byBaris[$b] ?? null);
        }

        // 2. eliminasi
        foreach ($hc['eliminasi'] as $r) {
            $L('CUST_ID SAMA (DIHAPUS)', (string) $r['ID_STR_OUTLET_MASTER'],
                "[{$r['MATCH_PADA']}] '{$r['PNAMLANG_BARU']}' ~ '{$r['PNAMLANG_MASTER']}' (nama {$S($r['SKOR_NAMA'])}, alamat {$S($r['SKOR_ALAMAT'])}) - {$r['KEMIRIPAN']}",
                $byBaris[$r['BARIS_EXCEL']] ?? null);
        }

        // 3. TIMPA: nama (dan kota/segmen/ID) master diperbarui
        foreach ($hc['update'] as $r) {
            $id = (string) $r['ID_STR_OUTLET_MASTER'];
            $touch($id);
            $st = &$state[$id];
            $curId = $st['id_baru'];
            [$lamaN, $lamaK, $lamaS] = [$st['nama'], $st['kota'], $st['segmen']];
            $st['nama'] = $r['PNAMLANG_BARU'];
            $kotaB = $r['_KOTA'];
            $segB = $r['_SEG'];
            $kotaBeda = $S($kotaB) !== '' && $U($lamaK) !== $U($kotaB);
            $segBeda = $S($segB) !== '' && $U($lamaS) !== $U($segB);
            if ($S($kotaB) !== '') {
                $st['kota'] = $kotaB;
            }
            $catKota = $kotaBeda ? "; KOTA {$lamaK} -> {$kotaB}" : '';
            $kotaT = $kotaBeda ? $kotaB : $lamaK;
            $segT = $segBeda ? $segB : $lamaS;
            $sebab = implode('; ', array_filter([$kotaBeda ? "kota {$lamaK} -> {$kotaB}" : '', $segBeda ? "segmen {$lamaS} -> {$segB}" : '']));
            if ($kotaBeda || $segBeda) {
                $prefBaru = $this->ids->prefixId($kotaT, $segT, $prefixMap);
                $prefKini = $this->ids->prefixFromId($curId);
                $rec = ['ID_LAMA' => $curId, 'PNAMLANG_LAMA' => $lamaN, 'PNAMLANG_BARU' => $r['PNAMLANG_BARU'],
                        'KOTA_LAMA' => $lamaK, 'KOTA_BARU' => $kotaT, 'SEGMENT_LAMA' => $lamaS, 'SEGMENT_BARU' => $segT,
                        'SEBAB' => $sebab, 'JML_ROW' => $st['jml_row'], 'CUST_ID_BARU' => $r['CUST_ID_BARU'] ?? null,
                        'BARIS_EXCEL' => $r['BARIS_EXCEL']];
                if ($gantiId && $prefBaru === null) {
                    $idTetap[] = $rec + ['ID_STR_OUTLET' => $curId, 'ALASAN' => 'Kode wilayah/segmen tidak ditemukan di pedoman; ID tidak diganti'];
                } elseif ($gantiId && $prefBaru !== $prefKini) {
                    $idBaru = $this->ids->nextId($prefBaru, $seq);
                    $st['id_baru'] = $idBaru;
                    if ($segBeda) {
                        $st['segmen'] = $segB;
                    }
                    $idBerubah[] = $rec + ['ID_BARU' => $idBaru];
                    $L('GANTI ID', $idBaru, "{$curId} -> {$idBaru} ({$sebab}); {$st['jml_row']} baris master ber-ID sama", $byBaris[$r['BARIS_EXCEL']] ?? null);
                } else {
                    if ($gantiId && $segBeda) {
                        $st['segmen'] = $segB;
                    }
                    if ($prefBaru !== null && $prefBaru !== $prefKini) {
                        $idTetap[] = $rec + ['ID_STR_OUTLET' => $curId,
                            'ALASAN' => "ID tidak diganti (opsi ganti ID mati); kode ID sesuai data baru: {$prefBaru}, kode ID sekarang: {$prefKini}"];
                    } elseif ($segBeda && !$gantiId) {
                        $idTetap[] = $rec + ['ID_STR_OUTLET' => $curId, 'ALASAN' => 'Segmen di data baru berbeda; segmen master tidak diubah (opsi ganti ID mati)'];
                    }
                }
            }
            $L('PERBARUI PNAMLANG', $curId,
                "[{$r['MATCH_PADA']}] {$st['jml_row']} baris ber-ID_STR sama: '{$lamaN}' -> '{$r['PNAMLANG_BARU']}'{$catKota}"
                . (($kotaBeda && !$gantiId) ? '; periksa ID_STR_OUTLET' : ''), $byBaris[$r['BARIS_EXCEL']] ?? null);
            unset($st);
        }

        // 4. GABUNG ROW: baris baru ditambahkan ke master dengan ID outlet yang cocok
        $gabung = [];
        foreach ($hc['gabung'] as $r) {
            $id = (string) $r['ID_STR_OUTLET_MASTER'];
            $touch($id);
            $g = $byBaris[$r['BARIS_EXCEL']];
            $g['ID_STR_OUTLET'] = $state[$id]['id_baru'];
            $g['PNAMLANG_AKHIR'] = $state[$id]['nama'];
            $g['KOTA_BARU'] = $state[$id]['kota'];
            $g['SEGMENT_BARU'] = $state[$id]['segmen'];
            $g['_NEW_ID'] = false;
            $gabung[] = $g;
            $L('GABUNG ROW', $g['ID_STR_OUTLET'],
                "[{$r['MATCH_PADA']}] cust_id {$S($r['CUST_ID_BARU'])} ditambahkan ke outlet '{$g['PNAMLANG_AKHIR']}' ("
                . ($r['AKSI'] === 'TIMPA_GABUNG' ? 'nama ditimpa' : 'nama master lama dipertahankan') . ')', $byBaris[$r['BARIS_EXCEL']] ?? null);
        }

        // 5. calon ID baru = baris yang belum tertangani keputusan cust_id
        $hapus = [];
        foreach (['eliminasi', 'manual', 'update', 'gabung'] as $k) {
            foreach ($hc[$k] as $r) {
                $hapus[$r['BARIS_EXCEL']] = true;
            }
        }
        $calon = array_values(array_filter($rows, fn ($r) => !isset($hapus[$r['BARIS_EXCEL']])));
        $calon = $this->detectDuplicates($calon, $cfg ?? [], $state, $hc['paksa_baru'], $mrows);
        $hit = [];
        foreach ($calon as $r) {
            $k = MasterOutletService::nameKey($r['PNAMLANG_AKHIR'] ?? '', $r['KOTA_BARU'] ?? '', $r['SEGMENT_BARU'] ?? '');
            $hit[$k] = ($hit[$k] ?? 0) + 1;
        }
        foreach ($calon as $r) {
            $k = MasterOutletService::nameKey($r['PNAMLANG_AKHIR'] ?? '', $r['KOTA_BARU'] ?? '', $r['SEGMENT_BARU'] ?? '');
            if (($hit[$k] ?? 0) > 1) {
                $L('PERINGATAN', '', 'Muncul lebih dari sekali di file data baru: ' . $r['PNAMLANG_AKHIR']);
                $hit[$k] = 0;
            }
        }
        usort($calon, fn ($a, $b) => [$S($a['KOTA_BARU'] ?? '') === '', $S($a['KOTA_BARU'] ?? ''), $S($a['SEGMENT_BARU'] ?? ''), $S($a['PNAMLANG_AKHIR'] ?? '')]
            <=> [$S($b['KOTA_BARU'] ?? '') === '', $S($b['KOTA_BARU'] ?? ''), $S($b['SEGMENT_BARU'] ?? ''), $S($b['PNAMLANG_AKHIR'] ?? '')]);

        // 6. siapkan review + ID pratinjau
        $rv = $calon;
        foreach ($rv as $i => $r) {
            $rv[$i]['_KOTA_AWAL'] = $r['KOTA_BARU'] ?? null;
            $rv[$i]['_AKHIR_AWAL'] = $r['PNAMLANG_AKHIR'] ?? null;
            $rv[$i]['_SEG_AWAL'] = $r['SEGMENT_BARU'] ?? null;
            $rv[$i]['SETUJU'] = false;
            $rv[$i]['BUANG'] = false;
            $rv[$i]['GABUNG'] = false;
            $rv[$i]['_NEW_ID'] = true;
        }
        $rv = $this->ids->assign($rv, $seq, $prefixMap, $known);

        $manual = array_map(fn ($r) => array_filter($r, fn ($k) => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY), $hc['manual']);
        $semua = array_map(fn ($r) => array_filter($r, fn ($k) => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY), $hc['semua']);

        return [
            'calon' => $rv,
            'cust_match' => $semua,
            'cek_manual' => $manual,
            'gabung' => $gabung,
            'state' => $state,
            'master_rows' => $mrows,
            'id_berubah' => $idBerubah,
            'id_tetap' => $idTetap,
            'log' => $log,
            'max_seq' => $seq,
            'prefix_map' => $prefixMap,
            'stats' => [
                'Data master' => $this->master->count(),
                'CUST_ID duplikat (tereliminasi)' => count($hc['eliminasi']),
                'PNAMLANG diperbarui' => count($hc['update']),
                'Duplikat lintas distributor' => count($hc['gabung']),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Edit di tabel review
    // ------------------------------------------------------------------

    /** Pecah 'NAMA (KOTA), SUFFIX' hasil edit manual agar nama dasar & akhiran ikut terbawa. */
    public function sinkronDasar(array $row): array
    {
        if (preg_match('/^(.*?)(?:\s*\([^()]*\))?\s*,\s*([A-Z0-9][A-Z0-9 .]*)$/', strtoupper(trim(MasterOutletService::str($row['PNAMLANG_AKHIR'] ?? ''))), $m)
            && trim($m[1], ' ,') !== '') {
            $suffixBawaan = $this->cleaner->getSegmentSuffixes()[MasterOutletService::up($row['SEGMENT_BARU'] ?? '')] ?? '';
            $row['_NAMA_DASAR'] = trim($m[1], ' ,');
            $row['_SUFIKS'] = trim($m[2]) === $suffixBawaan ? null : trim($m[2]);
        }

        return $row;
    }

    /**
     * Terapkan edit user lalu hitung ulang ID & catatan.
     *
     * @param array $edits [indeks rv => {KOTA_BARU?, SEGMENT_BARU?, PNAMLANG_AKHIR?, SETUJU?, BUANG?, GABUNG?}]
     */
    public function applyReviewEdits(array $rv, array $edits, array $res, ?array $known = null): array
    {
        foreach ($edits as $i => $e) {
            if (!isset($rv[$i])) {
                continue;
            }
            $r = $rv[$i];
            $kOld = MasterOutletService::up($r['KOTA_BARU'] ?? '');
            $sOld = MasterOutletService::up($r['SEGMENT_BARU'] ?? '');
            $nOld = MasterOutletService::str($r['PNAMLANG_AKHIR'] ?? '');
            foreach (['SETUJU', 'BUANG', 'GABUNG'] as $c) {
                if (array_key_exists($c, $e)) {
                    $r[$c] = (bool) $e[$c];
                }
            }
            if (array_key_exists('KOTA_BARU', $e)) {
                $r['KOTA_BARU'] = MasterOutletService::up($e['KOTA_BARU']) === '' ? null : $e['KOTA_BARU'];
            }
            if (array_key_exists('SEGMENT_BARU', $e)) {
                $r['SEGMENT_BARU'] = MasterOutletService::up($e['SEGMENT_BARU']) === '' ? null : MasterOutletService::up($e['SEGMENT_BARU']);
            }
            $nNew = array_key_exists('PNAMLANG_AKHIR', $e) ? MasterOutletService::str($e['PNAMLANG_AKHIR']) : $nOld;
            if ($nNew !== $nOld) {
                $r['PNAMLANG_AKHIR'] = $nNew;
                $r = $this->sinkronDasar($r);
            } elseif (MasterOutletService::up($r['KOTA_BARU'] ?? '') !== $kOld || MasterOutletService::up($r['SEGMENT_BARU'] ?? '') !== $sOld) {
                $r['PNAMLANG_AKHIR'] = $this->cleaner->buildName($r['_NAMA_DASAR'] ?? '', $r['KOTA_BARU'] ?? null, $r['SEGMENT_BARU'] ?? null, $r['_SUFIKS'] ?? null);
            }
            // tidak pernah dua keputusan sekaligus; yang terakhir ditekan menang: BUANG > GABUNG > SETUJU
            if (!empty($r['BUANG'])) {
                $r['GABUNG'] = $r['SETUJU'] = false;
            } elseif (!empty($r['GABUNG'])) {
                $r['SETUJU'] = false;
            }
            $rv[$i] = $r;
        }

        return $this->ids->assign($rv, $res['max_seq'], $res['prefix_map'], $known);
    }

    // ------------------------------------------------------------------
    // Rencana simpan (setara selesaikan)
    // ------------------------------------------------------------------

    /**
     * @return array updates[], inserts[], log[], id_changes[], perlu_cek[], cust_match[], stats[]
     * @throws RuntimeException bila masih ada baris tanpa ID
     */
    public function buildPlan(array $res, array $rv): array
    {
        $calon = array_values(array_filter($rv, fn ($r) => empty($r['BUANG'])));
        foreach ($calon as $r) {
            if (MasterOutletService::str($r['ID_STR_OUTLET'] ?? '') === '') {
                throw new RuntimeException('Masih ada baris tanpa ID_STR_OUTLET. Perbaiki kota/segmen atau centang HAPUS.');
            }
        }
        usort($calon, fn ($a, $b) => strcmp((string) $a['ID_STR_OUTLET'], (string) $b['ID_STR_OUTLET']));

        $inserts = [];
        $nGab = 0;
        foreach ($calon as $r) {
            $gab = !empty($r['GABUNG']) && trim(MasterOutletService::str($r['ID_MASTER_SAMA'] ?? '')) !== '';
            if ($gab) {
                $r['PNAMLANG_AKHIR'] = $r['_NAMA_MASTER_SAMA'];
                $r['KOTA_BARU'] = $r['_KOTA_MASTER_SAMA'];
                $r['SEGMENT_BARU'] = $r['_SEG_MASTER_SAMA'];
                $r['ID_STR_OUTLET'] = $r['ID_MASTER_SAMA'];
                $nGab++;
            }
            $r['_NEW_ID'] = !$gab;
            $inserts[] = $r;
        }
        foreach ($res['gabung'] ?? [] as $g) {
            $inserts[] = $g;
        }

        $updates = [];
        foreach ($res['state'] ?? [] as $orig => $st) {
            if ($st['nama'] !== $st['lama'][0] || MasterOutletService::up($st['kota']) !== MasterOutletService::up($st['lama'][1])
                || MasterOutletService::up($st['segmen']) !== MasterOutletService::up($st['lama'][2]) || $st['id_baru'] !== $orig) {
                $updates[] = ['id_lama' => (string) $orig, 'id_baru' => (string) $st['id_baru'], 'nama' => $st['nama'],
                              'kota' => $st['kota'], 'segmen' => $st['segmen']];
            }
        }

        $perlu = [];
        foreach ($rv as $r) {
            if (empty($r['BUANG']) && trim(MasterOutletService::str($r['CATATAN_CEK'] ?? '')) !== '') {
                $perlu[] = ['MASALAH' => $r['CATATAN_CEK'], 'ID_STR_OUTLET' => $r['ID_STR_OUTLET'], 'DETAIL' => $r['PNAMLANG_AKHIR'],
                            'DISETUJUI' => !empty($r['SETUJU']) ? 'YA' : 'BELUM'];
            }
        }
        $cnt = [];
        foreach ($inserts as $r) {
            if (!empty($r['_NEW_ID'])) {
                $cnt[$r['ID_STR_OUTLET']] = ($cnt[$r['ID_STR_OUTLET']] ?? 0) + 1;
            }
        }
        foreach ($cnt as $id => $n) {
            if ($n > 1) {
                $perlu[] = ['MASALAH' => 'ID baru bentrok dengan ID lain', 'ID_STR_OUTLET' => $id, 'DETAIL' => '', 'DISETUJUI' => 'BELUM'];
            }
        }

        $custBaru = [];
        foreach ($res['cust_match'] ?? [] as $c) {
            if (($c['AKSI'] ?? null) === 'BARU') {
                $custBaru[] = $c['BARIS_EXCEL'];
            }
        }
        $stats = $res['stats'];
        $stats += ['ID baru dibuat' => count($calon) - $nGab, 'Digabung ke outlet master (Review)' => $nGab,
                   'Perlu dicek' => count($perlu)];

        return [
            'updates' => $updates,
            'inserts' => $inserts,
            'log' => $this->history->composeLog($res['log'] ?? [], $rv, $custBaru),
            'id_changes' => $res['id_berubah'] ?? [],
            'perlu_cek' => $perlu,
            'cust_match' => $res['cust_match'] ?? [],
            'stats' => $stats,
        ];
    }
}