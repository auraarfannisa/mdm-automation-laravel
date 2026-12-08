<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat penyimpanan, log perubahan, riwayat ganti ID, riwayat koreksi kota.
 * Service ini mandiri (tidak bergantung service lain) agar bisa dipanggil dari dalam transaksi mana pun.
 */
class BatchHistoryService
{
    public const KOLOM_LOG = [
        'DISTRIBUTOR', 'KOCAB', 'CABANG_DIST', 'CUST_ID', 'ID_STR_OUTLET', 'PNAMLANG', 'PNAMLANG_AKHIR',
        'ALAMAT', 'KOTA_BARU', 'SEGMENT',
    ];

    public const SUMBER_REVIEW = 'Review cleansing & ID baru';
    public const SUMBER_SAMA = 'Sama dengan outlet master';
    public const SUMBER_CUST = 'Keputusan cust_id';
    public const SUMBER_OTO = 'Cek otomatis';

    private const SUMBER_ENGINE = [
        'GANTI ID' => self::SUMBER_CUST,
        'CUST_ID SAMA (DIHAPUS)' => self::SUMBER_CUST,
        'PERBARUI PNAMLANG' => self::SUMBER_CUST,
        'GABUNG ROW' => self::SUMBER_CUST,
        'EDIT NAMA MASTER' => self::SUMBER_CUST,
    ];

    private static bool $ensured = false;

    // ------------------------------------------------------------------
    // DDL (sebaiknya nanti dipindah ke migration)
    // ------------------------------------------------------------------

    public function ensureTables(): void
    {
        if (self::$ensured) {
            return;
        }
        $ddl = [
            'CREATE TABLE IF NOT EXISTS riwayat_batch (id SERIAL PRIMARY KEY, waktu TIMESTAMPTZ DEFAULT now(), '
            . 'batch_week TEXT, nama_file TEXT, hash_file TEXT, ringkasan TEXT)',
            'ALTER TABLE riwayat_batch ADD COLUMN IF NOT EXISTS jenis TEXT',
            'CREATE TABLE IF NOT EXISTS log_perubahan (id SERIAL PRIMARY KEY, batch_id INTEGER, jenis TEXT, '
            . 'id_str_outlet TEXT, detail TEXT)',
            'CREATE TABLE IF NOT EXISTS koreksi_kota (id SERIAL PRIMARY KEY, waktu TIMESTAMPTZ DEFAULT now(), '
            . 'kota_asal TEXT, kota_oto TEXT, kota_baru TEXT, distributor TEXT, nama_file TEXT)',
            'CREATE TABLE IF NOT EXISTS draft_kerja (token TEXT PRIMARY KEY, waktu TIMESTAMPTZ DEFAULT now(), '
            . 'nama_file TEXT, tahap INTEGER, payload BYTEA)',
            'CREATE TABLE IF NOT EXISTS riwayat_id (id SERIAL PRIMARY KEY, waktu TIMESTAMPTZ DEFAULT now(), batch_id INTEGER, '
            . 'id_lama TEXT, id_baru TEXT, pnamlang_lama TEXT, pnamlang_baru TEXT, kota_lama TEXT, kota_baru TEXT, '
            . 'segmen_lama TEXT, segmen_baru TEXT, sebab TEXT, jml_row INTEGER, cust_id TEXT, nama_file TEXT)',
        ];
        foreach ($ddl as $sql) {
            DB::statement($sql);
        }
        self::$ensured = true;
    }

    public static function wib(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return Carbon::parse($v)->timezone('Asia/Jakarta')->format('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------
    // Tulis
    // ------------------------------------------------------------------

    /**
     * Catat satu batch (UPDATE / KOREKSI / INISIALISASI) beserta log & riwayat ID. Aman dipanggil di dalam transaksi.
     *
     * @param array $meta     jenis, batch_week, nama_file, hash_file, ringkasan
     * @param array $log      [{JENIS, ID_STR_OUTLET, DETAIL, SUMBER?}]
     * @param array $idChanges [{ID_LAMA, ID_BARU, PNAMLANG_LAMA, PNAMLANG_BARU, KOTA_LAMA, KOTA_BARU, SEGMENT_LAMA, SEGMENT_BARU, SEBAB, JML_ROW, CUST_ID_BARU}]
     */
    public function recordBatch(array $meta, array $log = [], array $idChanges = []): int
    {
        $this->ensureTables();
        $bid = (int) DB::table('riwayat_batch')->insertGetId([
            'batch_week' => $meta['batch_week'] ?? null,
            'nama_file' => $meta['nama_file'] ?? null,
            'hash_file' => $meta['hash_file'] ?? null,
            'ringkasan' => $meta['ringkasan'] ?? null,
            'jenis' => $meta['jenis'] ?? 'UPDATE',
        ], 'id');

        $rows = [];
        foreach ($log as $e) {
            $sumber = $e['SUMBER'] ?? null;
            $rows[] = [
                'batch_id' => $bid,
                'jenis' => (string) ($e['JENIS'] ?? ''),
                'id_str_outlet' => MasterOutletService::str($e['ID_STR_OUTLET'] ?? ''),
                'detail' => ($sumber ? "[{$sumber}] " : '') . (string) ($e['DETAIL'] ?? ''),
            ];
        }
        foreach (array_chunk($rows, 500) as $c) {
            DB::table('log_perubahan')->insert($c);
        }

        $ids = [];
        foreach ($idChanges as $r) {
            $ids[] = [
                'batch_id' => $bid,
                'id_lama' => MasterOutletService::str($r['ID_LAMA'] ?? ''),
                'id_baru' => MasterOutletService::str($r['ID_BARU'] ?? ''),
                'pnamlang_lama' => MasterOutletService::str($r['PNAMLANG_LAMA'] ?? ''),
                'pnamlang_baru' => MasterOutletService::str($r['PNAMLANG_BARU'] ?? ''),
                'kota_lama' => MasterOutletService::str($r['KOTA_LAMA'] ?? ''),
                'kota_baru' => MasterOutletService::str($r['KOTA_BARU'] ?? ''),
                'segmen_lama' => MasterOutletService::str($r['SEGMENT_LAMA'] ?? ''),
                'segmen_baru' => MasterOutletService::str($r['SEGMENT_BARU'] ?? ''),
                'sebab' => MasterOutletService::str($r['SEBAB'] ?? ''),
                'jml_row' => (int) ($r['JML_ROW'] ?? 0),
                'cust_id' => MasterOutletService::str($r['CUST_ID_BARU'] ?? ''),
                'nama_file' => $meta['nama_file'] ?? null,
            ];
        }
        foreach (array_chunk($ids, 500) as $c) {
            DB::table('riwayat_id')->insert($c);
        }

        return $bid;
    }

    public function hashSudahDisimpan(string $hash): bool
    {
        return DB::table('riwayat_batch')->where('hash_file', $hash)
            ->whereRaw("COALESCE(jenis, 'UPDATE') = 'UPDATE'")->exists();
    }

    // ------------------------------------------------------------------
    // Baca
    // ------------------------------------------------------------------

    public function riwayat(int $limit = 50): array
    {
        $rows = DB::table('riwayat_batch')
            ->selectRaw("id, waktu, COALESCE(jenis, 'UPDATE') AS jenis, batch_week, nama_file, hash_file, ringkasan")
            ->orderByDesc('id')->limit($limit)->get();

        return $rows->map(function ($r) {
            $r = (array) $r;
            $r['waktu'] = self::wib($r['waktu']);

            return $r;
        })->all();
    }

    public function daftarBatchUpdate(): array
    {
        return DB::table('riwayat_batch')->select('id', 'waktu', 'nama_file')
            ->whereRaw("COALESCE(jenis, 'UPDATE') = 'UPDATE'")->orderByDesc('id')->get()
            ->map(function ($r) {
                $r = (array) $r;
                $r['waktu'] = self::wib($r['waktu']);

                return $r;
            })->all();
    }

    public function logPerubahan(int $limit = 3000): array
    {
        return DB::table('log_perubahan as l')
            ->leftJoin('riwayat_batch as r', 'r.id', '=', 'l.batch_id')
            ->select('l.id', 'r.waktu', 'l.batch_id', 'r.nama_file', 'l.jenis', 'l.id_str_outlet', 'l.detail')
            ->orderByDesc('l.id')->limit($limit)->get()
            ->map(function ($r) {
                $r = (array) $r;
                $r['waktu'] = self::wib($r['waktu']);

                return $r;
            })->all();
    }

    public function koreksiKota(int $limit = 3000): array
    {
        return DB::table('koreksi_kota')->orderByDesc('id')->limit($limit)->get()
            ->map(function ($r) {
                $r = (array) $r;
                $r['waktu'] = self::wib($r['waktu']);

                return $r;
            })->all();
    }

    public function riwayatId(): array
    {
        return DB::table('riwayat_id')->orderByDesc('id')->get()->map(function ($r) {
            $r = (array) $r;
            $r['waktu'] = self::wib($r['waktu']);

            return $r;
        })->all();
    }

    /** {id_lama => id_baru}; riwayat terbaru menang. */
    public function mapIdLama(): array
    {
        $map = [];
        foreach (DB::table('riwayat_id')->orderByDesc('id')->get(['id_lama', 'id_baru']) as $r) {
            $map[$r->id_lama] ??= $r->id_baru;
        }

        return $map;
    }

    /** Perubahan kota lewat PERBARUI NAMA MASTER yang ID-nya tidak ikut berganti (log lama). */
    public function kotaBerubahIdTetap(): array
    {
        $rows = DB::table('log_perubahan as l')
            ->leftJoin('riwayat_batch as r', 'r.id', '=', 'l.batch_id')
            ->where('l.jenis', 'PERBARUI PNAMLANG')->where('l.detail', 'like', '%; KOTA %->%')
            ->select('r.waktu', 'l.batch_id', 'r.nama_file', 'l.id_str_outlet', 'l.detail')
            ->orderByDesc('l.id')->get();
        $out = [];
        foreach ($rows as $r) {
            $r = (array) $r;
            $r['waktu'] = self::wib($r['waktu']);
            if (preg_match('/;\s*KOTA\s+(.*?)\s+->\s+(.*?)(?:\s*\(periksa prefix ID\)|;\s*periksa (?:prefix ID|ID_STR_OUTLET)|;|$)/', $r['detail'], $m)) {
                $r['kota_lama'] = $m[1];
                $r['kota_baru'] = $m[2];
            }
            $out[] = $r;
        }

        return $out;
    }

    /** Baris master yang mendapat ID baru (log 'ID BARU') pada satu batch, atau semua batch bila null. */
    public function idBaru(?int $batchId = null): array
    {
        $sub = DB::table('log_perubahan')->select('id_str_outlet')->where('jenis', 'ID BARU');
        if ($batchId !== null) {
            $sub->where('batch_id', $batchId);
        }

        return DB::table(MasterOutletService::TABLE)->whereIn('ID_STR_OUTLET', $sub)->get()
            ->map(fn ($r) => (array) $r)->all();
    }

    // ------------------------------------------------------------------
    // Riwayat koreksi kota (petunjuk untuk batch berikutnya)
    // ------------------------------------------------------------------

    /** {kunci kota asal => {kota tujuan => jumlah}} */
    public function riwayatKota(): array
    {
        try {
            $rows = DB::table('koreksi_kota')->selectRaw('kota_asal, kota_baru, COUNT(*) AS n')
                ->groupBy('kota_asal', 'kota_baru')->get();
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[MasterOutletService::keyAlnum($r->kota_asal)][$r->kota_baru] = (int) $r->n;
        }

        return $out;
    }

    /** Catat koreksi manual KOTA_BARU (nilai akhir beda dari hasil otomatis). */
    public function simpanKoreksiKota(array $rows, string $namaFile = '', ?string $kolDistributor = null): int
    {
        $baris = [];
        foreach ($rows as $r) {
            $oto = $r['_KOTA_OTO'] ?? null;
            $akhir = $r['KOTA_BARU'] ?? null;
            $asal = $r['KOTA_ASAL'] ?? null;
            if (MasterOutletService::str($akhir) !== '' && MasterOutletService::str($asal) !== ''
                && MasterOutletService::normKab($akhir) !== MasterOutletService::normKab($oto)) {
                $baris[] = [
                    'kota_asal' => MasterOutletService::normKab($asal),
                    'kota_oto' => MasterOutletService::str($oto) !== '' ? MasterOutletService::normKab($oto) : '',
                    'kota_baru' => MasterOutletService::normKab($akhir),
                    'distributor' => $kolDistributor ? MasterOutletService::str($r[$kolDistributor] ?? '') : '',
                    'nama_file' => $namaFile,
                ];
            }
        }
        if ($baris) {
            $this->ensureTables();
            DB::table('koreksi_kota')->insert($baris);
        }

        return count($baris);
    }

    /** Catatan untuk kota pusat distributor: ke mana kota asal ini biasa dikoreksi. Kosong bila belum cukup petunjuk. */
    public function catatanRiwayatKota(mixed $kotaAsal, mixed $kotaKini, array $riwayat): string
    {
        $tujuan = $riwayat[MasterOutletService::keyAlnum($kotaAsal)] ?? null;
        if (!$tujuan) {
            return '';
        }
        $kini = MasterOutletService::normKab($kotaKini);
        $lain = 0;
        foreach ($tujuan as $k => $n) {
            if ($k !== $kini) {
                $lain += $n;
            }
        }
        if ($lain < 2) {
            return '';
        }
        arsort($tujuan);
        $top = array_slice($tujuan, 0, 3, true);
        $teks = [];
        foreach ($top as $k => $n) {
            $teks[] = "{$k} ({$n}x)";
        }

        return 'riwayat koreksi ' . MasterOutletService::normKab($kotaAsal) . ': ' . implode(', ', $teks);
    }

    // ------------------------------------------------------------------
    // Susun log perubahan dari semua tab
    // ------------------------------------------------------------------

    /** Cuplikan kolom KOLOM_LOG dari satu baris. */
    public function snap(array $row): array
    {
        $kolAlamat = MasterOutletService::detectColumn(array_keys($row), 'alamat');
        $out = [];
        foreach (self::KOLOM_LOG as $k) {
            if ($k === 'ID_STR_OUTLET') {
                continue;
            }
            $v = $row[$k] ?? null;
            if (($v === null || $v === '') && $k === 'SEGMENT') {
                $v = $row['SEGMENT_BARU'] ?? null;
            }
            if (($v === null || $v === '') && $k === 'PNAMLANG') {
                $v = $row['PNAMLANG_ASAL'] ?? null;
            }
            if (($v === null || $v === '') && $k === 'ALAMAT' && $kolAlamat) {
                $v = $row[$kolAlamat] ?? null;
            }
            $out[$k] = $v;
        }

        return $out;
    }

    /**
     * Log perubahan dari: log mesin (keputusan cust_id) + keadaan review saat ini.
     * Satu outlet = satu baris 'ID BARU'; edit manual & persetujuan dicatat di keterangannya.
     *
     * @param array $engineLog log dari OutletMatchingService::process
     * @param array $rv        baris review (calon)
     * @param array $custBaru  daftar BARIS_EXCEL yang diputuskan 'BARU' di keputusan cust_id
     */
    public function composeLog(array $engineLog, array $rv, array $custBaru = []): array
    {
        $log = [];
        foreach ($engineLog as $e) {
            $e['SUMBER'] = self::SUMBER_ENGINE[$e['JENIS'] ?? ''] ?? self::SUMBER_OTO;
            $log[] = $e;
        }
        $add = function (string $sumber, string $jenis, string $id, string $detail, ?array $row = null) use (&$log) {
            $log[] = ['SUMBER' => $sumber, 'JENIS' => $jenis, 'ID_STR_OUTLET' => $id, 'DETAIL' => $detail]
                + ($row ? $this->snap($row) : []);
        };
        $custBaru = array_flip($custBaru);
        $S = fn ($v) => MasterOutletService::str($v);
        $U = fn ($v) => MasterOutletService::up($v);

        foreach ($rv as $r) {
            $adaM = trim($S($r['ID_MASTER_SAMA'] ?? '')) !== '';
            $sm = $adaM ? self::SUMBER_SAMA : (isset($custBaru[$r['BARIS_EXCEL'] ?? null]) ? self::SUMBER_CUST : self::SUMBER_REVIEW);
            $nama = $S($r['PNAMLANG_AKHIR'] ?? '');
            $baris = $r['BARIS_EXCEL'] ?? '';
            if (!empty($r['BUANG'])) {
                $add($sm, 'DIHAPUS (DUPLIKAT)', '', "{$nama} (baris {$baris}) tidak dijadikan ID baru", $r);
                continue;
            }
            $kolA = MasterOutletService::detectColumn(array_keys($r), 'alamat');
            if (!empty($r['GABUNG']) && $adaM) {
                $add($sm, 'GABUNG ROW (OUTLET SAMA)', $S($r['ID_STR_OUTLET'] ?? ''),
                    "'{$nama}' (baris {$baris}) digabung ke outlet master; nama+kota+segmen sama, alamat baru '"
                    . $S($kolA ? ($r[$kolA] ?? '') : '') . "' vs master '" . $S($r['ALAMAT_MASTER_SAMA'] ?? '')
                    . "'; row baru dengan ID master", $r);
                continue;
            }
            $ket = ($adaM && !empty($r['SETUJU'])) ? ' (diputuskan outlet berbeda dari master ' . $S($r['ID_MASTER_SAMA']) . ')' : '';
            if ($U($r['KOTA_BARU'] ?? '') !== $U($r['_KOTA_AWAL'] ?? '') || $U($r['SEGMENT_BARU'] ?? '') !== $U($r['_SEG_AWAL'] ?? '')
                || $U($nama) !== $U($r['_AKHIR_AWAL'] ?? '')) {
                $ket .= '; diedit manual dari ' . $S($r['_AKHIR_AWAL'] ?? '') . ' / ' . $S($r['_KOTA_AWAL'] ?? '') . ' / ' . $S($r['_SEG_AWAL'] ?? '');
            }
            if (!empty($r['SETUJU']) && trim($S($r['CATATAN_CEK'] ?? '')) !== '' && !$adaM) {
                $ket .= '; catatan disetujui (' . $S($r['CATATAN_CEK']) . ')';
            }
            $add($sm, 'ID BARU', $S($r['ID_STR_OUTLET'] ?? ''),
                "{$nama} | " . $S($r['KOTA_BARU'] ?? '') . ' | ' . $S($r['SEGMENT_BARU'] ?? '') . $ket, $r);
        }

        return $log;
    }
}