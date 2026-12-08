<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Semua data MASUK ke aplikasi:
 *  - baca Excel (streaming, OpenSpout) + persiapan data baru (Tahap 0)
 *  - orkestrasi cleansing kota + nama + segmen (Tahap 1) dan pengelompokan catatan untuk review
 *  - pedoman penamaan ID, master wilayah, master awal
 */
class ImportDataService
{
    public const TAG_OTO = '[OTO] ';

    /** True: semua kota diperiksa (kecamatan di alamat harus ada di kota itu). False: hanya KOTA_PUSAT. */
    public const PERIKSA_SEMUA_KOTA = true;
    /** True: kota diganti otomatis bila buktinya kuat. False: hanya catatan. */
    public const KOREKSI_OTOMATIS_KOTA = true;

    private const ALIAS_KOLOM_BARU = [
        'NAMAGROUPCHAIN' => 'NAMA_GROUP_CHAIN',
        'GROUPRSSWASTACHAINOTHERS' => 'GROUP_RS_SWASTA_CHAIN_OTHERS',
    ];

    private const KOTA_PUSAT = [
        'AMBON', 'BALIKPAPAN', 'BANDA ACEH', 'BANDUNG', 'BANJARMASIN', 'BATAM', 'BEKASI', 'BENGKULU', 'BOGOR', 'CIREBON',
        'DENPASAR', 'JAKARTA', 'JAMBI', 'JAYAPURA', 'JEMBER', 'KEDIRI', 'KENDARI', 'KUPANG', 'LAMPUNG', 'MADIUN', 'MAKASSAR',
        'MALANG', 'MANADO', 'MATARAM', 'YOGYAKARTA', 'TERNATE', 'TEGAL', 'TASIKMALAYA', 'TANGERANG', 'SURAKARTA', 'SURABAYA',
        'SORONG', 'SIDOARJO', 'SERANG', 'SEMARANG', 'SAMARINDA', 'PURWOKERTO', 'PONTIANAK', 'PEMATANG SIANTAR', 'PEKANBARU',
        'PANGKAL PINANG', 'PALU', 'PALEMBANG', 'PALANGKARAYA', 'PADANG', 'MEDAN',
    ];
    private const ALIAS_KOTA_PUSAT = ['PURWOKERTO' => 'BANYUMAS'];

    private const RX_KEC = '~\bKEC(?:AMATAN)?\.?\s+([A-Z0-9][A-Z0-9 .\']*?)(?=\s+(?:KAB(?:UPATEN)?|KOTA|KEL(?:URAHAN)?|DESA|PROV(?:INSI)?|RT|RW|NO|KODE)\b|\s*[,;()/]|$)~';
    private const RX_KEL = '~\b(?:KEL(?:URAHAN)?|DESA)\.?\s+([A-Z0-9][A-Z0-9 .\']*?)(?=\s+(?:KEC(?:AMATAN)?|KAB(?:UPATEN)?|KOTA|PROV(?:INSI)?|RT|RW|NO)\b|\s*[,;()/]|$)~';
    private const RX_KAB_ALAMAT = '~\b(KAB(?:UPATEN)?|KOTA)\.?\s+([A-Z][A-Z\' ]*)~';

    /** [skor prioritas, label, potongan teks pemicu]; yang pertama cocok menentukan kategori. */
    public const KATEGORI_MASALAH = [
        [3, 'Kota diubah otomatis', ['kota diubah dari']],
        [3, 'Kota diduga salah ketik', ['salah ketik']],
        [2, 'Alamat tidak sesuai kota', ['(ada di ', 'kecamatan di alamat']],
        [2, 'CUST_ID kembar di file (isi berbeda)', ['CUST_ID kembar']],
        [2, 'CUST_ID sudah ada di master dengan kota lain', ['sudah ada di master']],
        [2, 'Kota harus dipilih manual', ['pilih salah satu antara', 'pilih KAB. atau KOTA']],
        [2, 'Riwayat koreksi kota', ['riwayat koreksi']],
        [2, 'Segmen tidak sesuai CHANNEL OUTLET', ['tidak sesuai CHANNEL']],
        [1, 'Nama kosong', ['Nama kosong']],
        [1, 'Nama masih kotor', ['Nama masih kotor']],
        [1, 'Segmen kosong / tidak ada di pedoman', ['Segmen']],
        [1, 'Kota ditentukan dari alamat', ['Kota ditentukan']],
        [1, 'Kota kosong / bukan nama resmi pedoman', ['Kota']],
    ];
    public const GRUP_OTO = 'Kota diubah otomatis (bukti kuat, info saja)';
    public const GRUP_BERSIH = 'Data bersih (tanpa catatan)';
    /** Catatan yang hanya informasi (bukan anomali) tidak ditampilkan sebagai peringatan. */
    private const CATATAN_INFO_SAJA = ['Kota ditentukan dari', 'Segmen kosong, diisi dari CHANNEL OUTLET'];

    private ?array $byBase = null;

    public function __construct(
        private KotaService $kota,
        private NamaCleaner $cleaner,
        private SegmentService $segment,
        private PedomanService $pedoman,
        private MasterOutletService $master,
        private OutletIdService $ids,
        private BatchHistoryService $history,
    ) {
    }

    // ==================================================================
    // 1. Baca Excel (streaming)
    // ==================================================================

    private function openReader(string $path): Reader
    {
        $o = new Options();
        $o->SHOULD_PRESERVE_EMPTY_ROWS = true; // nomor baris Excel asli harus terjaga
        $r = new Reader($o);
        $r->open($path);

        return $r;
    }

    public function sheetNames(string $path): array
    {
        $r = $this->openReader($path);
        $n = [];
        foreach ($r->getSheetIterator() as $s) {
            $n[] = $s->getName();
        }
        $r->close();

        return $n;
    }

    /** Yield [nomor baris Excel (1-based), nilai baris]. $sheet = nama atau indeks (0-based); null = sheet pertama. */
    public function iterateSheet(string $path, string|int|null $sheet = null): \Generator
    {
        $r = $this->openReader($path);
        try {
            $i = 0;
            foreach ($r->getSheetIterator() as $s) {
                if ($sheet === null || $sheet === $i || $sheet === $s->getName()) {
                    $n = 0;
                    foreach ($s->getRowIterator() as $row) {
                        $n++;
                        yield [$n, array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v, $row->toArray())];
                    }

                    return;
                }
                $i++;
            }
        } finally {
            $r->close();
        }
    }

    private function headerFrom(array $vals): array
    {
        $h = [];
        $seen = [];
        foreach ($vals as $i => $v) {
            $n = trim(MasterOutletService::str($v));
            if ($n === '') {
                $n = 'Unnamed: ' . $i;
            }
            if (isset($seen[$n])) {
                $seen[$n]++;
                $n .= '.' . $seen[$n];
            } else {
                $seen[$n] = 0;
            }
            $h[] = $n;
        }

        return $h;
    }

    public function sheetHeader(string $path, string|int|null $sheet = null): array
    {
        foreach ($this->iterateSheet($path, $sheet) as [, $vals]) {
            return $this->headerFrom($vals);
        }

        return [];
    }

    /** @return array{header:array, rows:array} baris = assoc + BARIS_EXCEL (nomor baris Excel asli). */
    public function readSheet(string $path, string|int|null $sheet = null): array
    {
        $header = null;
        $rows = [];
        foreach ($this->iterateSheet($path, $sheet) as [$n, $vals]) {
            if ($header === null) {
                $header = $this->headerFrom($vals);
                continue;
            }
            $r = [];
            foreach ($header as $i => $h) {
                $v = $vals[$i] ?? null;
                $r[$h] = ($v === '' ? null : $v);
            }
            $r['BARIS_EXCEL'] = $n;
            $rows[] = $r;
        }

        return ['header' => $header ?? [], 'rows' => $rows];
    }

    /** Semua sheet: nama => rows. Dipakai untuk pilihan sheet di UI. */
    public function readWorkbook(string $path): array
    {
        $out = [];
        foreach ($this->sheetNames($path) as $i => $nama) {
            $out[$nama] = $this->readSheet($path, $i)['rows'];
        }

        return $out;
    }

    // ==================================================================
    // 2. Tahap 0 — persiapan data baru
    // ==================================================================

    /** @return array{rows:array, info:array{0:int,1:int,2:int}} info = [baris kosong, header ganda, baris persis sama digabung] */
    public function prepare(array $rows): array
    {
        if (!$rows) {
            throw new InvalidArgumentException('Sheet data baru kosong.');
        }
        $rows = $this->samakanNamaKolom($rows);
        [$rows, $nKosong, $nHeader] = $this->buangHeaderGandaDanKosong($rows);
        [$rows, $nDup] = $this->gabungDuplikatPersis($rows);
        $cols = $rows ? array_keys($rows[0]) : [];
        foreach (['nama' => ['PNAMLANG_CLEAN', 'PNAMLANG'], 'kota' => ['KOTA_CLEAN', 'KOTA']] as $k => $kand) {
            if (!array_intersect($kand, $cols)) {
                throw new InvalidArgumentException("Sheet tidak memiliki kolom {$k} (" . implode(' / ', $kand) . '). Kolom yang ada: ' . implode(', ', $cols));
            }
        }

        return ['rows' => $rows, 'info' => [$nKosong, $nHeader, $nDup]];
    }

    private function samakanNamaKolom(array $rows): array
    {
        $ren = [];
        foreach (array_keys($rows[0]) as $c) {
            $baku = self::ALIAS_KOLOM_BARU[MasterOutletService::keyAlnum($c)] ?? null;
            if ($baku && $baku !== $c) {
                $ren[$c] = $baku;
            }
        }
        if (!$ren) {
            return $rows;
        }

        return array_map(function ($r) use ($ren) {
            $o = [];
            foreach ($r as $k => $v) {
                $o[$ren[$k] ?? $k] = $v;
            }

            return $o;
        }, $rows);
    }

    /** Buang baris kosong dan header yang berulang di tengah data. */
    private function buangHeaderGandaDanKosong(array $rows): array
    {
        $cols = array_values(array_diff(array_keys($rows[0]), ['BARIS_EXCEL', '_CAT_DUP']));
        $nama = [];
        foreach ($cols as $c) {
            $k = str_starts_with($c, 'Unnamed') ? '' : MasterOutletService::keyAlnum($c);
            if ($k !== '') {
                $nama[$k] = true;
            }
        }
        $batas = max(2, (int) ceil(count($nama) * 0.5));
        $out = [];
        $nKosong = $nHeader = 0;
        foreach ($rows as $r) {
            $vals = array_map(fn ($c) => trim(MasterOutletService::str($r[$c] ?? '')), $cols);
            if (!array_filter($vals, fn ($v) => $v !== '')) {
                $nKosong++;
                continue;
            }
            $cocok = 0;
            foreach ($vals as $v) {
                if ($v !== '' && isset($nama[MasterOutletService::keyAlnum($v)])) {
                    $cocok++;
                }
            }
            if ($cocok >= $batas) {
                $nHeader++;
                continue;
            }
            $out[] = $r;
        }

        return [$out, $nKosong, $nHeader];
    }

    /** Baris yang SELURUH isinya sama persis digabung. CUST_ID+distributor sama tetapi isi beda ditandai _CAT_DUP. */
    private function gabungDuplikatPersis(array $rows): array
    {
        $cols = array_keys($rows[0]);
        $kc = MasterOutletService::detectColumn($cols, 'cust_id');
        $kd = MasterOutletService::detectColumn($cols, 'distributor');
        foreach ($rows as $i => $_) {
            $rows[$i]['_CAT_DUP'] = '';
        }
        if (!$kc || !$rows) {
            return [$rows, 0];
        }
        $cmp = array_values(array_diff(array_keys($rows[0]), ['BARIS_EXCEL', '_CAT_DUP']));
        $seen = [];
        $keep = [];
        $nDup = 0;
        foreach ($rows as $r) {
            $ada = MasterOutletService::normId($r[$kc] ?? null) !== null;
            $sig = md5(json_encode(array_map(fn ($c) => trim(MasterOutletService::str($r[$c] ?? '')), $cmp)));
            if ($ada && isset($seen[$sig])) {
                $nDup++;
                continue;
            }
            $seen[$sig] = true;
            $keep[] = $r;
        }
        $grup = [];
        foreach ($keep as $i => $r) {
            $c = MasterOutletService::normId($r[$kc] ?? null);
            if ($c !== null) {
                $grup[($kd ? MasterOutletService::normDist($r[$kd] ?? '') : '') . '|' . $c][] = $i;
            }
        }
        foreach ($grup as $idxs) {
            if (count($idxs) < 2) {
                continue;
            }
            $beda = [];
            foreach ($cmp as $c) {
                $u = [];
                foreach ($idxs as $i) {
                    $u[trim(MasterOutletService::str($keep[$i][$c] ?? ''))] = true;
                }
                if (count($u) > 1) {
                    $beda[] = $c;
                }
            }
            foreach ($idxs as $i) {
                $lain = [];
                foreach ($idxs as $j) {
                    if ($j !== $i) {
                        $lain[] = (string) $keep[$j]['BARIS_EXCEL'];
                    }
                }
                $keep[$i]['_CAT_DUP'] = 'CUST_ID kembar dengan baris ' . implode(', ', array_slice($lain, 0, 4)) . (count($lain) > 4 ? ' ...' : '')
                    . '; beda di: ' . implode(', ', array_slice($beda, 0, 4)) . (count($beda) > 4 ? ' ...' : '');
            }
        }

        return [$keep, $nDup];
    }

    /** Pasangan kolom data baru <-> master untuk cust_id/alamat/distributor. Pesan non-kosong = peringatan untuk UI. */
    public function matchColumns(array $kolomBaru): array
    {
        $kolMaster = $this->master->ready() ? $this->master->columns() : [];
        $cfg = ['kol_baru' => [], 'kol_master' => []];
        $pesan = [];
        foreach (['cust_id', 'alamat', 'distributor'] as $j) {
            $km = MasterOutletService::detectColumn($kolMaster, $j);
            $kb = MasterOutletService::detectColumn($kolomBaru, $j);
            if ($kb === null && $km !== null) {
                $norm = MasterOutletService::keyAlnum($km);
                foreach ($kolomBaru as $c) {
                    similar_text($norm, MasterOutletService::keyAlnum($c), $p);
                    if ($p >= 70) {
                        $kb = $c;
                        break;
                    }
                }
            }
            if ($km === null) {
                $pesan[] = "Kolom {$j} tidak ditemukan pada data master.";
            } elseif ($kb === null) {
                $pesan[] = "Kolom {$j} tidak ditemukan pada data baru (master: '{$km}'). Pencocokan yang memerlukan kolom ini dilewati.";
            } elseif (MasterOutletService::keyAlnum($kb) !== MasterOutletService::keyAlnum($km)) {
                $pesan[] = "Kolom {$j} berbeda: data baru '{$kb}', data master '{$km}'. Pastikan kedua kolom memuat data yang sama.";
            }
            $cfg['kol_baru'][$j] = $kb;
            $cfg['kol_master'][$j] = $km;
        }
        $cfg += ['ambang_nama' => 0.80, 'ambang_alamat' => 0.70, 'lingkup_distributor' => true, 'min_tail' => 3,
                 'distributor_khusus' => ['KFTD', 'AAM']];

        return ['cfg' => $cfg, 'pesan' => $pesan];
    }

    // ==================================================================
    // 3. Tahap 1 — cleansing kota + segmen + nama
    // ==================================================================

    private function pick(array $r, array $cols): ?string
    {
        foreach ($cols as $c) {
            $v = $r[$c] ?? null;
            if ($v !== null && trim(MasterOutletService::str($v)) !== '') {
                return MasterOutletService::str($v);
            }
        }

        return null;
    }

    /**
     * @param array $opts kol_alamat, kec (indeks kecamatan atau null), riwayat, cust_kota
     */
    public function cleanse(array $rows, array $opts = []): array
    {
        if (!$rows) {
            return [];
        }
        $cols = array_keys($rows[0]);
        $kolA = $opts['kol_alamat'] ?? MasterOutletService::detectColumn($cols, 'alamat');
        $kolC = MasterOutletService::detectColumn($cols, 'cust_id');
        $kolD = MasterOutletService::detectColumn($cols, 'distributor');
        $kolCh = MasterOutletService::detectColumn($cols, 'channel');
        $kec = array_key_exists('kec', $opts) ? $opts['kec'] : $this->kecIndex();
        $riwayat = $opts['riwayat'] ?? $this->history->riwayatKota();
        $custKota = $opts['cust_kota'] ?? null;
        if ($custKota === null) {
            $custKota = [];
            if ($this->master->ready() && $kolC) {
                $mc = $this->master->columns();
                $custIds = array_filter(array_map(fn ($r) => MasterOutletService::normId($r[$kolC] ?? null), $rows));
                $custKota = $this->master->custKotaFor(MasterOutletService::detectColumn($mc, 'cust_id'),
                    MasterOutletService::detectColumn($mc, 'distributor'), $custIds);
            }
        }
        $punyaPedoman = $this->ids->hasPedoman();
        $memoTypo = [];

        foreach ($rows as $i => $r) {
            // --- kota ---
            $r['KOTA_ASAL'] = $this->pick($r, ['KOTA', 'KOTA_CLEAN']);
            $std = $this->kota->standardizeWithPedoman($this->pick($r, ['KOTA_CLEAN', 'KOTA']), $this->pedoman);
            $k = $std['kota'];
            $cat = $oto = [];
            if ($punyaPedoman && $kolA) {
                [$k, $cat, $oto] = $this->verifikasiKota($r, $k, $std['status'] === 'RESOLVED_ALIAS', $kolA, $kolC, $kolD, $kec, $riwayat, $custKota, $memoTypo);
            }
            $r['KOTA_BARU'] = $k;
            $r['_KOTA_OTO'] = $k; // hasil otomatis (setelah verifikasi alamat); dasar riwayat koreksi manual
            $r['_CAT_KEC'] = implode(' | ', $cat);
            $r['_CAT_OTO'] = implode(' | ', $oto);

            // --- segmen (dari CHANNEL OUTLET bila kosong) ---
            $ch = $kolCh ? ($r[$kolCh] ?? null) : null;
            $nama = $this->pick($r, ['PNAMLANG_CLEAN', 'PNAMLANG']);
            $r['PNAMLANG_ASAL'] = $this->pick($r, ['PNAMLANG', 'PNAMLANG_CLEAN']);
            [$seg, $catSeg] = $this->segmenDariChannel($this->pick($r, ['SEGMENT_CLEAN', 'SEGMENT']), $ch);
            if ($seg === '' && $nama !== null && preg_match('/\b(?:RSUD|RSUP)\b/', strtoupper($nama))) {
                $seg = 'RS.PEM';
                $catSeg = 'Segmen kosong, diisi RS.PEM dari nama RSUD/RSUP';
            }
            $r['_CAT_SEG'] = $catSeg;

            // --- nama ---
            $n = $this->buangLokasiNama($nama);
            $p = $this->cleaner->cleanNameParts($n, $seg);
            $dasar = $this->buangKotaDiAkhir($p['name'], $k);
            $sfx = $p['suffix'];
            if ($p['segment'] === 'TDR' && $sfx === null
                && preg_match('/^DINKES\b/', preg_replace('/[\s_]+/', ' ', strtoupper(trim(MasterOutletService::str($ch)))))) {
                $sfx = 'DINKES';
            }
            $r['_NAMA_DASAR'] = $dasar;
            $r['SEGMENT_BARU'] = $p['segment'];
            $r['_SUFIKS'] = $sfx;
            $r['PNAMLANG_AKHIR'] = $this->cleaner->buildName($dasar, $k, $p['segment'], $sfx);
            $rows[$i] = $r;
        }

        return $rows;
    }

    /** [segmen, catatan]. Segmen kosong diisi dari channel; segmen yang ada dicek kecocokannya. */
    private function segmenDariChannel(?string $segRaw, mixed $channel): array
    {
        $s = $this->segment->normalize($segRaw);
        $chT = trim(MasterOutletService::str($channel));
        $sk = $this->segment->segmentFromChannel($channel === null ? null : MasterOutletService::str($channel));
        if ($sk) {
            if ($s === '') {
                return [$sk, "Segmen kosong, diisi dari CHANNEL OUTLET ({$chT} -> {$sk})"];
            }
            if (!$this->segment->isEquivalent($s, $sk)) {
                return [$segRaw ?? '', "Segmen {$s} tidak sesuai CHANNEL OUTLET ({$chT} -> {$sk})"];
            }

            return [$segRaw ?? '', ''];
        }
        if ($s === '' && $chT !== '') {
            return ['', "Segmen kosong, CHANNEL OUTLET '{$chT}' tidak bisa dikonversi"];
        }

        return [$segRaw ?? '', ''];
    }

    private function officialByBase(): array
    {
        if ($this->byBase === null) {
            $this->byBase = [];
            foreach (DB::table('pedoman_wilayah')->pluck('KAB_KOTA') as $kab) {
                $o = $this->pedoman->normalizeOfficial($kab);
                $b = $this->pedoman->baseName($o);
                if ($b !== '') {
                    $this->byBase[$b][$o] = $o;
                }
            }
            $this->byBase = array_map('array_values', $this->byBase);
        }

        return $this->byBase;
    }

    /** Buang lokasi di ujung nama bila lokasi itu kab/kota di pedoman: 'AP.AMPUH - PATI' -> 'AP.AMPUH'. */
    private function buangLokasiNama(?string $nama): ?string
    {
        $by = $this->officialByBase();
        if ($nama === null || !$by) {
            return $nama;
        }
        $t = strtoupper(trim($nama));
        foreach (['/^(.*\S)\s+-\s+([A-Z][A-Z .\']*)$/', '/^(.*\S)\s*,\s*([A-Z][A-Z .\']*)$/'] as $rx) {
            if (preg_match($rx, $t, $m) && isset($by[MasterOutletService::keyAlnum($m[2])])) {
                $t = trim($m[1]);
            }
        }

        return $t;
    }

    /** Buang nama kota yang menempel di ujung nama dasar. Nama tidak boleh sampai kosong. */
    private function buangKotaDiAkhir(string $dasar, ?string $kota): string
    {
        if ($dasar === '' || $kota === null || trim($kota) === '') {
            return $dasar;
        }
        $k = preg_replace('/^(?:KAB|KOTA)\.?\s+/', '', MasterOutletService::normKab($kota));
        if ($k !== '' && str_ends_with(strtoupper($dasar), ' ' . $k) && strlen($dasar) > strlen($k) + 1) {
            return rtrim(substr($dasar, 0, -(strlen($k) + 1)), ' ,.-');
        }

        return $dasar;
    }

    // ------------------------------------------------------------------
    // Verifikasi kota terhadap alamat
    // ------------------------------------------------------------------

    /** Indeks kecamatan dari tabel wilayah (ter-cache). Null bila tabel belum ada. */
    public function kecIndex(): ?array
    {
        return Cache::remember('mdm.kec_index', 86400, function () {
            if (!Schema::hasTable('wilayah')) {
                return null;
            }
            $kec = $prov = $kel = $kelkab = [];
            foreach (DB::table('wilayah')->select('provinsi', 'kabupaten', 'kecamatan', 'kelurahan')->cursor() as $r) {
                $key = MasterOutletService::keyAlnum($r->kecamatan);
                if ($key === '' || $r->kabupaten === null) {
                    continue;
                }
                $kn = MasterOutletService::normKab($r->kabupaten);
                $kec[$key][$kn] = true;
                if ($r->provinsi !== null && $r->provinsi !== '') {
                    $prov[$kn][MasterOutletService::keyAlnum($r->provinsi)] = true;
                }
                if ($r->kelurahan !== null && $r->kelurahan !== '') {
                    $kl = MasterOutletService::keyAlnum($r->kelurahan);
                    $kel[$key . '|' . $kn][$kl] = true;
                    $kelkab[$kl][$kn] = true;
                }
            }

            return $kec ? ['kec' => $kec, 'prov' => $prov, 'kel' => $kel, 'kelkab' => $kelkab] : null;
        });
    }

    private function kotaPusat(?string $kota): ?string
    {
        if ($kota === null || trim($kota) === '') {
            return null;
        }
        $base = MasterOutletService::kunciWilayah($kota)[1];
        if ($base === '') {
            return null;
        }
        foreach (self::KOTA_PUSAT as $n) {
            if (str_contains($base, MasterOutletService::keyAlnum($n))) {
                return self::ALIAS_KOTA_PUSAT[$n] ?? $n;
            }
        }

        return null;
    }

    private function perbaikiTypo(string $k, float $cutoff = 0.86): ?string
    {
        $by = $this->officialByBase();
        [$j, $base] = MasterOutletService::kunciWilayah($k);
        if (!$by || strlen($base) < 5 || isset($by[$base])) {
            return null;
        }
        foreach (array_keys($by) as $b) {
            if (str_starts_with($b, $base) || str_starts_with($base, $b)) {
                return null;
            }
        }
        $skor = [];
        foreach (array_keys($by) as $b) {
            similar_text($base, $b, $p);
            if ($p / 100 >= $cutoff && abs(strlen($b) - strlen($base)) <= 2) {
                $skor[$b] = $p / 100;
            }
        }
        if (!$skor) {
            return null;
        }
        arsort($skor);
        $top = array_keys($skor);
        if (count($top) > 1 && $skor[$top[1]] > $skor[$top[0]] - 0.04) {
            return null; // dua kandidat sama dekat: ambigu
        }
        $kand = $by[$top[0]];
        if (count($kand) === 1) {
            return ($j === '' || str_starts_with($kand[0], $j)) ? $kand[0] : null;
        }
        foreach ($kand as $c) {
            if ($j !== '' && str_starts_with($c, $j)) {
                return $c;
            }
        }

        return null;
    }

    private function kotaEksplisit(string $alamat): ?string
    {
        $a = preg_replace('/\s+/', ' ', strtoupper($alamat));
        if (!preg_match_all(self::RX_KAB_ALAMAT, $a, $ms, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($ms as $m) {
            $jenis = str_starts_with($m[1], 'KAB') ? 'KAB.' : 'KOTA';
            $kata = preg_split('/\s+/', trim($m[2]), -1, PREG_SPLIT_NO_EMPTY);
            for ($n = min(count($kata), 3); $n >= 1; $n--) {
                $kunci = MasterOutletService::normKab($jenis . ' ' . implode(' ', array_slice($kata, 0, $n)));
                if ($this->pedoman->isOfficial($kunci)) {
                    return $kunci;
                }
            }
        }

        return null;
    }

    private function segmenAlamat(string $alamat): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\s*[-,;\/()]\s*/', strtoupper($alamat))), fn ($x) => $x !== ''));
    }

    private function kotaDariSegmenAlamat(string $alamat): ?string
    {
        $segs = $this->segmenAlamat($alamat);
        if (!$segs) {
            return null;
        }
        $kand = $this->officialByBase()[MasterOutletService::keyAlnum(end($segs))] ?? [];

        return count($kand) === 1 ? $kand[0] : null;
    }

    private function kotaSama(string $k, string $resmiAlamat): bool
    {
        [$jk, $bk] = MasterOutletService::kunciWilayah($k);
        [$ja, $ba] = MasterOutletService::kunciWilayah($resmiAlamat);

        return $jk !== '' ? ($jk === $ja && $bk === $ba) : ($bk !== '' && str_contains($ba, $bk));
    }

    private function daftarKab(array $cands): string
    {
        $c = array_keys($cands);
        sort($c);

        return implode(', ', array_slice($c, 0, 3)) . (count($c) > 3 ? ' ...' : '');
    }

    /** Kota generik (mis. JAKARTA) -> kab/kota resmi dari kecamatan di alamat. [kab|null, catatan] */
    private function cariKotaDariKecamatan(string $alamat, string $kota, array $idx): array
    {
        $base = MasterOutletService::kunciWilayah($kota)[1];
        if ($base === '') {
            return [null, ''];
        }
        $ganda = count($this->pedoman->candidates($kota)) > 1;
        $a = preg_replace('/\s+/', ' ', strtoupper($alamat));
        $mk = preg_match(self::RX_KEC, $a, $m) ? $m : null;
        $segs = $mk ? [trim($mk[1], ' .')] : $this->segmenAlamat($alamat);
        foreach (array_reverse($segs) as $seg) {
            $words = preg_split('/\s+/', trim(preg_replace('/[^A-Z0-9 ]/', ' ', $seg)), -1, PREG_SPLIT_NO_EMPTY);
            $hasil = [];
            for ($n = min(count($words), 3); $n >= 1; $n--) {
                for ($i = 0; $i + $n <= count($words); $i++) {
                    foreach (array_keys($idx['kec'][implode('', array_slice($words, $i, $n))] ?? []) as $kab) {
                        if (str_contains(MasterOutletService::kunciWilayah($kab)[1], $base)) {
                            $hasil[$kab] = true;
                        }
                    }
                }
            }
            if (count($hasil) === 1 && $ganda && !$mk) {
                return [null, 'pilih KAB. atau KOTA (kecamatan di alamat mengarah ke ' . array_key_first($hasil) . ')'];
            }
            if (count($hasil) === 1) {
                return [array_key_first($hasil), ''];
            }
            if (count($hasil) > 1) {
                $l = array_keys($hasil);
                sort($l);

                return [null, 'kecamatan di alamat cocok dengan beberapa kota (' . implode(', ', $l) . ')'];
            }
        }

        return [null, ''];
    }

    /**
     * Cek kecamatan/kelurahan di alamat benar ada di kota. [kota koreksi|null, catatan].
     * Kota diganti hanya bila bukti kuat: kelurahan cocok, provinsi sama, atau cocok dengan kota di master untuk CUST_ID yang sama.
     */
    private function periksaKecamatan(string $alamat, string $kota, array $idx, ?string $buktiMaster): array
    {
        $a = preg_replace('/\s+/', ' ', strtoupper($alamat));
        $k = MasterOutletService::normKab($kota);
        [$jenisK, $baseK] = MasterOutletService::kunciWilayah($k);
        if ($baseK === '') {
            return [null, ''];
        }
        $pusat = $this->kotaPusat($kota);
        if ($pusat === null && !self::PERIKSA_SEMUA_KOTA) {
            return [null, ''];
        }
        $nama = $pusat ?? $k;
        $resmi = in_array($jenisK, ['KAB', 'KOTA'], true);
        $kunciNama = $pusat !== null ? MasterOutletService::keyAlnum($pusat) : $baseK;
        $diKota = function (string $kab) use ($resmi, $jenisK, $baseK, $kunciNama) {
            [$j, $b] = MasterOutletService::kunciWilayah($kab);

            return $resmi ? ($j === $jenisK && $b === $baseK) : str_contains($b, $kunciNama);
        };
        $provKota = function () use ($idx, $diKota) {
            $p = [];
            foreach ($idx['prov'] as $kab => $pv) {
                if ($diKota($kab)) {
                    $p += $pv;
                }
            }

            return $p;
        };
        $bm = $buktiMaster ? MasterOutletService::normKab($buktiMaster) : '';

        if (preg_match(self::RX_KEC, $a, $m)) {
            $kecTxt = trim($m[1], ' .');
            $kk = MasterOutletService::keyAlnum($kecTxt);
            $cands = $idx['kec'][$kk] ?? null;
            if (!$cands) {
                return [null, '']; // kecamatan tidak dikenal: tidak bisa diuji
            }
            foreach (array_keys($cands) as $c) {
                if ($diKota($c)) {
                    return [null, ''];
                }
            }
            $provK = $provKota();
            $narrowed = $cands;
            $viaKel = false;
            if (preg_match(self::RX_KEL, $a, $mk2)) {
                $kelk = MasterOutletService::keyAlnum(trim($mk2[1], ' .'));
                $byKel = array_filter($cands, fn ($_, $c) => isset($idx['kel'][$kk . '|' . $c][$kelk]), ARRAY_FILTER_USE_BOTH);
                if ($byKel) {
                    $narrowed = $byKel;
                    $viaKel = true;
                }
            }
            if (count($narrowed) > 1 && $provK) {
                $sama = array_filter($narrowed, fn ($_, $c) => (bool) array_intersect_key($idx['prov'][$c] ?? [], $provK), ARRAY_FILTER_USE_BOTH);
                if ($sama) {
                    $narrowed = $sama;
                }
            }
            $dasar = "kecamatan {$kecTxt} tidak ada di {$kota}";
            if ($bm !== '' && isset($narrowed[$bm]) && self::KOREKSI_OTOMATIS_KOTA) {
                $kanon = $this->pedoman->canonicalize($bm);

                return [$kanon, self::TAG_OTO . "kecamatan {$kecTxt} ada di {$kanon}"];
            }
            if (count($narrowed) === 1) {
                $kab = array_key_first($narrowed);
                $kuat = $viaKel || (bool) array_intersect_key($idx['prov'][$kab] ?? [], $provK);
                $kanon = $this->pedoman->canonicalize($kab);
                if ($kuat && self::KOREKSI_OTOMATIS_KOTA) {
                    return [$kanon, self::TAG_OTO . "kecamatan {$kecTxt} ada di {$kanon}"];
                }

                return [null, "{$dasar} (ada di {$kanon})"];
            }

            return [null, "{$dasar} (ada di " . $this->daftarKab($narrowed) . ')'];
        }

        if (preg_match(self::RX_KEL, $a, $mk)) { // tanpa 'KEC.' tetapi ada 'KEL./DESA X'
            $kelTxt = trim($mk[1], ' .');
            $kabSet = $idx['kelkab'][MasterOutletService::keyAlnum($kelTxt)] ?? null;
            if ($kabSet) {
                foreach (array_keys($kabSet) as $c) {
                    if ($diKota($c)) {
                        return [null, ''];
                    }
                }
                $provK = $provKota();
                $dasar = "kelurahan {$kelTxt} tidak ada di {$kota}";
                if ($bm !== '' && isset($kabSet[$bm]) && self::KOREKSI_OTOMATIS_KOTA) {
                    $kanon = $this->pedoman->canonicalize($bm);

                    return [$kanon, self::TAG_OTO . "kelurahan {$kelTxt} ada di {$kanon}"];
                }
                if (count($kabSet) === 1) {
                    $kab = array_key_first($kabSet);
                    $kanon = $this->pedoman->canonicalize($kab);
                    if (self::KOREKSI_OTOMATIS_KOTA && array_intersect_key($idx['prov'][$kab] ?? [], $provK)) {
                        return [$kanon, "kota diubah dari {$kota} ke {$kanon}"];
                    }

                    return [null, "{$dasar} (ada di {$kanon})"];
                }

                return [null, "{$dasar} (ada di " . $this->daftarKab($kabSet) . ')'];
            }
        }

        // tanpa penanda: segmen terakhir alamat (hanya catatan, kecuali ada bukti master)
        $segs = $this->segmenAlamat($a);
        if (!$segs) {
            return [null, ''];
        }
        $words = preg_split('/\s+/', trim(preg_replace('/[^A-Z0-9 ]/', ' ', end($segs))), -1, PREG_SPLIT_NO_EMPTY);
        $ditemukan = [];
        for ($n = min(count($words), 3); $n >= 1; $n--) {
            for ($i = 0; $i + $n <= count($words); $i++) {
                $teks = implode(' ', array_slice($words, $i, $n));
                if (!empty($idx['kec'][MasterOutletService::keyAlnum($teks)])) {
                    $ditemukan[$teks] = $idx['kec'][MasterOutletService::keyAlnum($teks)];
                }
            }
        }
        if (!$ditemukan) {
            return [null, ''];
        }
        foreach ($ditemukan as $cands) {
            foreach (array_keys($cands) as $c) {
                if ($diKota($c)) {
                    return [null, ''];
                }
            }
        }
        if ($bm !== '' && self::KOREKSI_OTOMATIS_KOTA) {
            foreach ($ditemukan as $teks => $cands) {
                if (isset($cands[$bm])) {
                    $kanon = $this->pedoman->canonicalize($bm);

                    return [$kanon, self::TAG_OTO . "kecamatan {$teks} ada di {$kanon}"];
                }
            }
        }
        uksort($ditemukan, fn ($x, $y) => strlen($y) <=> strlen($x));
        $teks = array_key_first($ditemukan);

        return [null, "kecamatan {$teks} tidak ada di {$kota} (ada di " . $this->daftarKab($ditemukan[$teks]) . ')'];
    }

    /** Lapis 1-5: typo, aturan KUTA, kota di alamat, kecamatan, bukti master, riwayat koreksi. [kota, catatan[], catatan oto[]] */
    private function verifikasiKota(array $r, ?string $k, bool $kamus, ?string $kolA, ?string $kolC, ?string $kolD, ?array $kec,
                                    array $riwayat, array $custKota, array &$memoTypo): array
    {
        $cat = [];
        $diubah = false;
        $a = $kolA ? ($r[$kolA] ?? null) : null;
        $aOk = $a !== null && trim(MasterOutletService::str($a)) !== '';
        $a = $aOk ? MasterOutletService::str($a) : null;
        $kmMaster = null;
        if ($custKota && $kolC) {
            $cid = MasterOutletService::normId($r[$kolC] ?? null);
            if ($cid !== null) {
                $kmMaster = $custKota[MasterOutletService::normDist($kolD ? ($r[$kolD] ?? '') : '') . '|' . $cid] ?? null;
            }
        }
        if ($k !== null && trim($k) !== '') {
            // Lapis 1: salah ketik terhadap nama resmi pedoman (hasil alias sudah pasti benar)
            if (!$kamus && !$this->pedoman->isOfficial($k)) {
                if (!array_key_exists($k, $memoTypo)) {
                    $memoTypo[$k] = $this->perbaikiTypo($k);
                }
                if ($memoTypo[$k]) {
                    $cat[] = "diduga salah ketik: {$k} -> {$memoTypo[$k]}";
                    $k = $memoTypo[$k];
                    $diubah = true;
                }
            }
            // Aturan khusus: alamat memuat KUTA tetapi kota DENPASAR -> KAB. BADUNG
            if ($aOk && !$kamus && MasterOutletService::kunciWilayah($k)[1] === 'DENPASAR' && preg_match('/\bKUTA\b/', strtoupper($a))) {
                $cat[] = self::TAG_OTO . 'alamat memuat KUTA, ada di KAB. BADUNG';
                $k = $this->pedoman->canonicalize('KAB. BADUNG');
                $diubah = true;
            }
            if ($aOk && !$kamus) {
                // Lapis 2a: kab/kota tertulis eksplisit di alamat
                $eks = $this->kotaEksplisit($a);
                $eksCocok = false;
                if ($eks && $this->kotaSama($k, $eks)) {
                    if (!$this->pedoman->isOfficial($k)) {
                        $cat[] = "Kota ditentukan dari teks alamat ({$k} -> {$eks})";
                        $k = $eks;
                        $diubah = true;
                    }
                    $eksCocok = true;
                } elseif ($eks) {
                    $cat[] = "kota diubah dari {$k} ke {$eks}";
                    $k = $eks;
                    $diubah = $eksCocok = true;
                }
                // Lapis 2b: kecamatan / kelurahan di alamat harus ada di kota itu
                if (!$eksCocok && $kec) {
                    if (!$this->pedoman->isOfficial($k)) {
                        [$kab, $c1] = $this->cariKotaDariKecamatan($a, $k, $kec);
                        if ($kab) {
                            $kn = $this->pedoman->canonicalize($kab);
                            $c1 = "Kota ditentukan dari kecamatan di alamat ({$k} -> {$kn})";
                            $k = $kn;
                            $diubah = true;
                        }
                        if ($c1) {
                            $cat[] = $c1;
                        }
                    }
                    $sudah = false;
                    foreach ($cat as $x) {
                        if (str_contains($x, 'kecamatan') || str_contains($x, 'KEC.') || str_contains($x, 'KEL.') || str_contains($x, 'alamat')) {
                            $sudah = true;
                        }
                    }
                    if (!$sudah) {
                        [$kn2, $c2] = $this->periksaKecamatan($a, $k, $kec, $kmMaster);
                        if ($kn2) {
                            $k = $kn2;
                            $diubah = true;
                        }
                        if ($c2) {
                            $cat[] = $c2;
                        }
                    }
                }
            }
            // Lapis 4: kota yang sudah tercatat di master untuk CUST_ID yang sama
            if ($kmMaster && MasterOutletService::normKab($kmMaster) !== MasterOutletService::normKab($k)) {
                $segKota = ($aOk && !$kamus) ? $this->kotaDariSegmenAlamat($a) : null;
                if ($segKota && MasterOutletService::normKab($segKota) === MasterOutletService::normKab($kmMaster)) {
                    $cat[] = self::TAG_OTO . 'alamat dan master menunjuk ' . MasterOutletService::normKab($kmMaster);
                    $k = MasterOutletService::normKab($kmMaster);
                    $diubah = true;
                } else {
                    $cat[] = 'CUST_ID ini sudah ada di master dengan kota ' . MasterOutletService::normKab($kmMaster);
                }
            }
            // Lapis 3/5: kota pusat distributor tanpa bukti alamat -> riwayat koreksi manual
            if (!$kamus && !$diubah && !$cat && $riwayat && $this->kotaPusat($k)) {
                $c3 = $this->history->catatanRiwayatKota($r['KOTA_ASAL'] ?? null, $k, $riwayat);
                if ($c3 !== '') {
                    $cat[] = $c3;
                }
            }
        }
        $oto = [];
        $perlu = [];
        foreach ($cat as $x) {
            str_starts_with($x, self::TAG_OTO) ? $oto[] = substr($x, strlen(self::TAG_OTO)) : $perlu[] = $x;
        }

        return [$k, $perlu, $oto];
    }

    // ==================================================================
    // 4. Catatan & pengelompokan untuk review Tahap 1
    // ==================================================================

    /** Buang bagian catatan yang hanya informasi; sisakan yang perlu dicek. */
    public function hanyaAnomali(?string $catatan): string
    {
        if ($catatan === null || $catatan === '') {
            return '';
        }
        $out = [];
        foreach (explode(' | ', $catatan) as $x) {
            $info = false;
            foreach (self::CATATAN_INFO_SAJA as $p) {
                if (str_starts_with($x, $p)) {
                    $info = true;
                }
            }
            if ($x !== '' && !$info) {
                $out[] = $x;
            }
        }

        return implode(' | ', $out);
    }

    /** CATATAN_CEK Tahap 1: masalah pada kota, segmen, dan nama hasil cleansing. */
    public function catatanCleansing(array $r): string
    {
        $notes = [];
        $kk = MasterOutletService::normKab($r['KOTA_BARU'] ?? '');
        $ss = MasterOutletService::up($r['SEGMENT_BARU'] ?? '');
        if ($this->ids->hasPedoman()) {
            if ($ss === '') {
                $notes[] = 'Segmen kosong';
            } elseif (!$this->ids->segmentKnown($ss)) {
                $notes[] = "Segmen '{$ss}' tidak ada di pedoman";
            }
            if ($kk === '') {
                $notes[] = 'Kota kosong';
            } elseif (!$this->pedoman->isOfficial($kk)) {
                $kand = $this->pedoman->candidates($kk);
                $notes[] = count($kand) > 1 ? 'pilih salah satu antara ' . implode(' dan ', $kand) : "Kota '{$kk}' belum berupa nama resmi";
            }
        }
        $nama = MasterOutletService::up($r['PNAMLANG_AKHIR'] ?? '');
        if ($nama === '') {
            $notes[] = 'Nama kosong';
        }
        if ($ss === 'RS.TNI-POL' && !preg_match('/,\s*(RSAD|RSAL|RSAU|RSPOL)\s*$/', $nama)) {
            $notes[] = 'Segmen RS.TNI-POL: isi suffix RSAD/RSAL/RSAU/RSPOL manual';
        }
        if ($kotor = $this->ids->namaKotor($r['PNAMLANG_AKHIR'] ?? '')) {
            $notes[] = 'Nama masih kotor: ' . implode('; ', $kotor);
        }
        foreach ([$this->hanyaAnomali($r['_CAT_KEC'] ?? ''), $this->hanyaAnomali($r['_CAT_SEG'] ?? ''), MasterOutletService::str($r['_CAT_DUP'] ?? '')] as $c) {
            if ($c !== '') {
                $notes[] = $c;
            }
        }

        return implode(' | ', $notes);
    }

    /** [skor, urutan kategori, label]; bersih = [0, 0, '']. */
    public function kategoriMasalah(?string $catatan): array
    {
        if ($catatan === null || $catatan === '') {
            return [0, 0, ''];
        }
        foreach (self::KATEGORI_MASALAH as $n => [$skor, $label, $kunci]) {
            foreach ($kunci as $x) {
                if (str_contains($catatan, $x)) {
                    return [$skor, $n + 1, $label];
                }
            }
        }

        return [1, count(self::KATEGORI_MASALAH) + 1, 'Catatan lain'];
    }

    /** Kelompok sebuah baris Tahap 1 (jenis masalah utama; tanpa catatan -> kota otomatis atau bersih). */
    public function grup(?string $catatan, ?string $oto): string
    {
        if ($catatan !== null && $catatan !== '') {
            return $this->kategoriMasalah($catatan)[2];
        }

        return ($oto !== null && $oto !== '') ? self::GRUP_OTO : self::GRUP_BERSIH;
    }

    /** Urutan tampil kelompok. */
    public function urutanGrup(): array
    {
        $g = array_column(self::KATEGORI_MASALAH, 1);

        return array_values(array_unique(array_merge($g, ['Catatan lain', self::GRUP_OTO, self::GRUP_BERSIH])));
    }

    /** Terapkan edit user (KOTA_BARU / SEGMENT_BARU / PNAMLANG_AKHIR) pada satu baris cleansing. */
    public function applyEdit(array $r, array $edit): array
    {
        $kOld = MasterOutletService::up($r['KOTA_BARU'] ?? '');
        $sOld = MasterOutletService::up($r['SEGMENT_BARU'] ?? '');
        $nOld = MasterOutletService::str($r['PNAMLANG_AKHIR'] ?? '');
        $kNew = array_key_exists('KOTA_BARU', $edit) ? MasterOutletService::up($edit['KOTA_BARU']) : $kOld;
        $sNew = array_key_exists('SEGMENT_BARU', $edit) ? MasterOutletService::up($edit['SEGMENT_BARU']) : $sOld;
        $nNew = array_key_exists('PNAMLANG_AKHIR', $edit) ? MasterOutletService::str($edit['PNAMLANG_AKHIR']) : $nOld;
        if ([$kNew, $sNew, $nNew] === [$kOld, $sOld, $nOld]) {
            return $r;
        }
        if ($kNew !== $kOld) {
            $r['_CAT_KEC'] = '';
            $r['_CAT_OTO'] = ''; // kota sudah diputuskan manual
        }
        if ($sNew !== $sOld) {
            $r['_CAT_SEG'] = '';
        }
        $r['KOTA_BARU'] = $kNew === '' ? null : MasterOutletService::str($edit['KOTA_BARU'] ?? $kNew);
        $r['SEGMENT_BARU'] = $sNew === '' ? null : $sNew;
        if ($nNew !== $nOld) {
            $r['PNAMLANG_AKHIR'] = $nNew;
            if (preg_match('/^(.*?)(?:\s*\([^()]*\))?\s*,\s*([A-Z0-9][A-Z0-9 .]*)$/', strtoupper(trim($nNew)), $m) && trim($m[1], ' ,') !== '') {
                $bawaan = $this->cleaner->getSegmentSuffixes()[$sNew] ?? '';
                $r['_NAMA_DASAR'] = trim($m[1], ' ,');
                $r['_SUFIKS'] = trim($m[2]) === $bawaan ? null : trim($m[2]);
            }
        } else {
            $r['PNAMLANG_AKHIR'] = $this->cleaner->buildName($r['_NAMA_DASAR'] ?? '', $r['KOTA_BARU'], $r['SEGMENT_BARU'], $r['_SUFIKS'] ?? null);
        }

        return $r;
    }

    // ==================================================================
    // 5. Pedoman, wilayah, master awal
    // ==================================================================

    /** Baca file Pedoman Penamaan Outlet. @return array{0:array,1:array} [segmen[], wilayah[]] */
    public function parsePedoman(string $path): array
    {
        $raw = [];
        foreach ($this->iterateSheet($path, 0) as [, $vals]) {
            $raw[] = $vals;
        }
        $hdr = null;
        for ($i = 0; $i < min(count($raw), 30); $i++) {
            $v = array_map(fn ($x) => strtoupper(trim(MasterOutletService::str($x))), $raw[$i]);
            if (in_array('SEGMENT', $v, true) && in_array('KODE PROVINSI', $v, true) && in_array('KODE KAB/KOTA', $v, true)) {
                $hdr = $i;
                break;
            }
        }
        if ($hdr === null) {
            throw new InvalidArgumentException('Baris judul pedoman (SEGMENT, Provinsi, Kode Provinsi, Kab/Kota, Kode Kab/Kota) tidak ditemukan.');
        }
        $v = array_map(fn ($x) => strtoupper(trim(MasterOutletService::str($x))), $raw[$hdr]);
        $last = function (string $n) use ($v) {
            $idx = array_keys($v, $n, true);

            return $idx ? max($idx) : null;
        };
        [$sc, $pc, $pk, $kc, $kk] = [$last('SEGMENT'), $last('PROVINSI'), $last('KODE PROVINSI'), $last('KAB/KOTA'), $last('KODE KAB/KOTA')];
        $filled = fn ($r, $c) => isset($r[$c]) && trim(MasterOutletService::str($r[$c])) !== '';
        $seg = $wil = [];
        for ($r = $hdr + 1; $r < count($raw); $r++) {
            $row = $raw[$r];
            if ($filled($row, $sc) && $filled($row, $sc + 1)) {
                $seg[] = ['SEGMENT' => strtoupper(trim(MasterOutletService::str($row[$sc]))), 'KODE_SEGMENT' => (int) $row[$sc + 1]];
            }
            if ($filled($row, $kc) && $filled($row, $kk) && $filled($row, $pk)) {
                $wil[] = ['PROVINSI' => strtoupper(trim(MasterOutletService::str($row[$pc]))), 'KODE_PROVINSI' => (int) $row[$pk],
                          'KAB_KOTA' => strtoupper(trim(MasterOutletService::str($row[$kc]))), 'KODE_KAB_KOTA' => (int) $row[$kk]];
            }
        }

        return [$seg, $wil];
    }

    /** Ganti seluruh pedoman (satu transaksi). */
    public function savePedoman(array $seg, array $wil): void
    {
        DB::transaction(function () use ($seg, $wil) {
            Schema::dropIfExists('pedoman_segment');
            Schema::dropIfExists('pedoman_wilayah');
            Schema::create('pedoman_segment', function ($t) {
                $t->text('SEGMENT')->nullable();
                $t->integer('KODE_SEGMENT')->nullable();
            });
            Schema::create('pedoman_wilayah', function ($t) {
                $t->text('PROVINSI')->nullable();
                $t->integer('KODE_PROVINSI')->nullable();
                $t->text('KAB_KOTA')->nullable();
                $t->integer('KODE_KAB_KOTA')->nullable();
            });
            foreach (array_chunk($seg, 500) as $c) {
                DB::table('pedoman_segment')->insert($c);
            }
            foreach (array_chunk($wil, 500) as $c) {
                DB::table('pedoman_wilayah')->insert($c);
            }
        });
        $this->byBase = null;
    }

    /** Baca master wilayah (.csv/.xlsx): kolom provinsi, kabupaten, kecamatan (+ kelurahan, kode_kel opsional). */
    public function parseWilayah(string $path): array
    {
        $rows = [];
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv') {
            $f = fopen($path, 'r');
            $first = fgets($f);
            rewind($f);
            $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $head = null;
            while (($v = fgetcsv($f, 0, $sep)) !== false) {
                $v = array_map(fn ($x) => preg_replace('/^\xEF\xBB\xBF/', '', (string) $x), $v);
                if ($head === null) {
                    $head = array_map(fn ($x) => strtolower(trim($x)), $v);
                    continue;
                }
                $rows[] = array_combine($head, array_pad(array_slice($v, 0, count($head)), count($head), null));
            }
            fclose($f);
        } else {
            $head = null;
            foreach ($this->iterateSheet($path, 0) as [, $v]) {
                if ($head === null) {
                    $head = array_map(fn ($x) => strtolower(trim(MasterOutletService::str($x))), $v);
                    continue;
                }
                $rows[] = array_combine($head, array_pad(array_slice($v, 0, count($head)), count($head), null));
            }
        }
        $kurang = array_diff(['provinsi', 'kabupaten', 'kecamatan'], array_keys($rows[0] ?? []));
        if ($kurang) {
            throw new InvalidArgumentException('Kolom tidak ditemukan: ' . implode(', ', $kurang));
        }
        $kol = array_intersect(['provinsi', 'kabupaten', 'kecamatan', 'kelurahan', 'kode_kel'], array_keys($rows[0]));

        return array_map(fn ($r) => array_map(fn ($v) => $v === null ? null : MasterOutletService::str($v), array_intersect_key($r, array_flip($kol))), $rows);
    }

    public function saveWilayah(array $rows): int
    {
        DB::transaction(function () use ($rows) {
            Schema::dropIfExists('wilayah');
            Schema::create('wilayah', function ($t) {
                foreach (['provinsi', 'kabupaten', 'kecamatan', 'kelurahan', 'kode_kel'] as $c) {
                    $t->text($c)->nullable();
                }
            });
            foreach (array_chunk($rows, 2000) as $c) {
                $c = array_map(fn ($r) => $r + ['kelurahan' => null, 'kode_kel' => null], $c);
                DB::table('wilayah')->insert($c);
            }
        });
        Cache::forget('mdm.kec_index');
        Cache::forget('mdm.known_wilayah');

        return count($rows);
    }

    /**
     * Isi master pertama kali dari Excel (STREAMING, aman untuk 86 rb baris). MENGGANTI seluruh master_outlet.
     * Kolom KOTA_BARU / SEGMENT_BARU / PNAMLANG_AKHIR dibuat bila belum ada.
     */
    public function importMaster(string $path, string|int|null $sheet, string $namaFile): int
    {
        $header = $this->sheetHeader($path, $sheet);
        $header = array_map('trim', $header);
        if (!in_array('ID_STR_OUTLET', $header, true)) {
            throw new InvalidArgumentException('Kolom ID_STR_OUTLET tidak ditemukan di sheet ini.');
        }
        $tambah = array_values(array_diff(['KOTA_BARU', 'SEGMENT_BARU', 'PNAMLANG_AKHIR'], $header));
        $cols = array_merge($header, $tambah);
        $this->history->ensureTables();
        $memoKota = [];
        $total = 0;

        DB::transaction(function () use ($path, $sheet, $header, $cols, $tambah, $namaFile, &$total, &$memoKota) {
            Schema::dropIfExists(MasterOutletService::TABLE);
            Schema::create(MasterOutletService::TABLE, function ($t) use ($cols) {
                foreach ($cols as $c) {
                    $t->text($c)->nullable();
                }
                $t->timestampTz('created_at')->useCurrent();
                $t->text('batch_week')->nullable();
                $t->timestampTz('updated_at')->nullable();
            });
            $chunkSize = max(1, min(500, intdiv(60000, count($cols) + 3)));
            $buf = [];
            $flush = function () use (&$buf) {
                if ($buf) {
                    DB::table(MasterOutletService::TABLE)->insert($buf);
                    $buf = [];
                }
            };
            $first = true;
            foreach ($this->iterateSheet($path, $sheet) as [, $vals]) {
                if ($first) {
                    $first = false;
                    continue;
                }
                $r = [];
                foreach ($header as $i => $h) {
                    $v = $vals[$i] ?? null;
                    $r[$h] = ($v === null || trim(MasterOutletService::str($v)) === '') ? null : MasterOutletService::str($v);
                }
                $id = trim((string) ($r['ID_STR_OUTLET'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $r['ID_STR_OUTLET'] = $id;
                if (in_array('KOTA_BARU', $tambah, true)) {
                    $raw = $this->pick($r, ['KOTA_CLEAN', 'KOTA']);
                    $memoKota[$raw ?? ''] ??= $this->kota->standardizeWithPedoman($raw, $this->pedoman)['kota'];
                    $r['KOTA_BARU'] = $memoKota[$raw ?? ''];
                }
                if (in_array('SEGMENT_BARU', $tambah, true)) {
                    $r['SEGMENT_BARU'] = $this->pick($r, ['SEGMENT_CLEAN', 'SEGMENT']);
                }
                if (in_array('PNAMLANG_AKHIR', $tambah, true)) {
                    $r['PNAMLANG_AKHIR'] = $this->cleaner->cleanNameAndSegment(
                        $this->pick($r, ['PNAMLANG_CLEAN', 'PNAMLANG']), $r['SEGMENT_BARU'] ?? null, $r['KOTA_BARU'] ?? null)['name_final'];
                }
                $r['batch_week'] = 'INITIAL';
                $buf[] = $r;
                $total++;
                if (count($buf) >= $chunkSize) {
                    $flush();
                }
            }
            $flush();
            DB::statement('CREATE INDEX IF NOT EXISTS idx_master_id ON ' . MasterOutletService::TABLE . ' ("ID_STR_OUTLET")');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_master_batch ON ' . MasterOutletService::TABLE . ' (batch_week)');
            if ($kc = MasterOutletService::detectColumn($cols, 'cust_id')) {
                DB::statement('CREATE INDEX IF NOT EXISTS idx_master_cust ON ' . MasterOutletService::TABLE . ' ("' . str_replace('"', '""', $kc) . '")');
            }
            $this->history->recordBatch([
                'jenis' => 'INISIALISASI', 'batch_week' => 'INITIAL', 'nama_file' => $namaFile,
                'hash_file' => hash_file('sha256', $path), 'ringkasan' => "{$total} baris",
            ]);
        });

        return $total;
    }
}