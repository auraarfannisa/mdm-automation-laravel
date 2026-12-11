<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Akses tabel master_outlet + helper normalisasi bersama + simpan inkremental (applyBatch).
 * Master TIDAK dimuat penuh: semua lookup memakai query terarah atau indeks ter-cache.
 */
class MasterOutletService
{
    public const TABLE = 'master_outlet';
    public const LOCK_KEY = 8600086;

    private const AUDIT_COLUMNS = [
        'created_at' => 'TIMESTAMPTZ DEFAULT now()',
        'batch_week' => 'TEXT',
        'updated_at' => 'TIMESTAMPTZ',
    ];

    private const KANDIDAT_KOLOM = [
        'cust_id' => ['CUSTID', 'CUSTOMERID', 'IDCUST', 'IDCUSTOMER', 'KODECUSTOMER', 'KODECUST'],
        'alamat' => ['ALAMAT', 'ALAMATCLEAN', 'ALAMAT1', 'ADDRESS', 'ALAMATLENGKAP'],
        'distributor' => ['DISTRIBUTOR', 'NAMADISTRIBUTOR', 'DISTRIBUTORNAME', 'KODEDISTRIBUTOR', 'DISTRIB', 'DIST'],
        'channel' => ['CHANNELOUTLET', 'CHANNEL'],
    ];

    private ?array $columnTypes = null;

    public function __construct(private BatchHistoryService $history)
    {
    }

    // ------------------------------------------------------------------
    // Helper statis (dipakai semua service)
    // ------------------------------------------------------------------

    /** Nilai apa pun -> string. Float bulat ("123.0") jadi "123". null -> ''. */
    public static function str(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_float($v)) {
            if (is_nan($v)) {
                return '';
            }
            return floor($v) == $v ? (string) (int) $v : (string) $v;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s');
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        return (string) $v;
    }

    /** Huruf besar + trim. */
    public static function up(mixed $v): string
    {
        return strtoupper(trim(self::str($v)));
    }

    /** Hanya A-Z0-9 huruf besar. */
    public static function keyAlnum(mixed $v): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(self::str($v)));
    }

    /** Samakan penulisan: KABUPATEN/KAB -> "KAB. ", "KOTA ADM." -> "KOTA ". */
    public static function normKab(mixed $v): string
    {
        $s = strtoupper(trim(preg_replace('/\s+/', ' ', self::str($v))));
        if ($s === '') {
            return '';
        }
        $s = preg_replace('/^KOTA (ADMINISTRASI|ADM\.?) /', 'KOTA ', $s);

        return preg_replace('/^(KABUPATEN|KAB)(\.\s*|\s+)/', 'KAB. ', $s);
    }

    /** [jenis ('KAB'|'KOTA'|''), nama tanpa spasi/tanda baca]. */
    public static function kunciWilayah(mixed $v): array
    {
        $s = self::normKab($v);
        if (preg_match('/^(KAB|KOTA)\.?\s+(.*)$/', $s, $m)) {
            return [$m[1], preg_replace('/[^A-Z0-9]/', '', $m[2])];
        }

        return ['', preg_replace('/[^A-Z0-9]/', '', $s)];
    }

    /** Buang "(KOTA ...)" dan akhiran ", APT" berulang agar nama master & baru sebanding. */
    public static function tanpaKota(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        $t = preg_replace('/\([^)]*\)/', ' ', self::str($v));
        $t = strtoupper($t);

        return preg_replace('/(,\s*[A-Z ]+?)(\1)+\s*$/', '$1', $t);
    }

    /** Kunci duplikat nama + kota + segmen. */
    public static function nameKey(mixed $nama, mixed $kota, mixed $segmen): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(self::tanpaKota($nama)))
            . '|' . self::kunciWilayah($kota)[1] . '|' . self::up($segmen);
    }

    /** CUST_ID dinormalkan: huruf besar, tanpa ".0" di akhir, null bila kosong. */
    public static function normId(mixed $v): ?string
    {
        $s = preg_replace('/\.0$/', '', strtoupper(trim(self::str($v))));

        return $s === '' ? null : $s;
    }

    public static function normDist(mixed $v): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', self::str($v))));
    }

    /** Cari nama kolom yang cocok untuk jenis cust_id|alamat|distributor|channel. */
    public static function detectColumn(array $columns, string $jenis): ?string
    {
        $peta = [];
        foreach ($columns as $c) {
            $peta[preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $c))] = $c;
        }
        foreach (self::KANDIDAT_KOLOM[$jenis] ?? [] as $k) {
            if (isset($peta[$k])) {
                return $peta[$k];
            }
        }

        return null;
    }

    private static function qcol(string $col): string
    {
        return '"' . str_replace('"', '""', $col) . '"';
    }

    // ------------------------------------------------------------------
    // Info & skema
    // ------------------------------------------------------------------

    public function ready(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public function columns(): array
    {
        return Schema::getColumnListing(self::TABLE);
    }

    public function count(): int
    {
        return (int) DB::table(self::TABLE)->count();
    }

    public function lastBatch(): ?object
    {
        return DB::table('riwayat_batch')
            ->selectRaw("id, waktu, COALESCE(jenis, 'UPDATE') AS jenis, nama_file")
            ->orderByDesc('id')->first();
    }

    /** Versi master: berubah tiap ada penyimpanan / kolom baru. Dipakai sebagai kunci cache. */
    public function version(): string
    {
        $last = $this->lastBatch();

        return $this->count() . '-' . ($last->id ?? 0) . '-' . count($this->columns());
    }

    public function info(): array
    {
        $last = $this->lastBatch();

        return [
            'rows' => $this->count(),
            'last_id' => $last->id ?? 0,
            'last_time' => $last ? BatchHistoryService::wib($last->waktu) : null,
            'last_type' => $last->jenis ?? null,
            'last_file' => $last->nama_file ?? null,
        ];
    }

    public function ensureAuditColumns(): void
    {
        foreach (self::AUDIT_COLUMNS as $kol => $tipe) {
            DB::statement('ALTER TABLE ' . self::TABLE . " ADD COLUMN IF NOT EXISTS {$kol} {$tipe}");
        }
    }

    private function columnTypes(bool $fresh = false): array
    {
        if ($this->columnTypes === null || $fresh) {
            $rows = DB::select(
                'SELECT column_name, data_type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?',
                [self::TABLE]
            );
            $this->columnTypes = [];
            foreach ($rows as $r) {
                $this->columnTypes[$r->column_name] = $r->data_type;
            }
        }

        return $this->columnTypes;
    }

    private function cast(mixed $v, string $type): mixed
    {
        if ($v === null || (is_float($v) && is_nan($v))) {
            return null;
        }
        if (in_array($type, ['integer', 'bigint', 'smallint', 'numeric', 'double precision', 'real'], true)) {
            $n = str_replace(',', '.', self::str($v));

            return is_numeric($n) ? $n + 0 : null;
        }
        if (str_starts_with($type, 'timestamp') || $type === 'date') {
            return $v === '' ? null : $v;
        }

        return self::str($v);
    }

    // ------------------------------------------------------------------
    // Query terarah
    // ------------------------------------------------------------------

    /** @return array<int,array> semua baris master dengan ID_STR_OUTLET dalam daftar. */
    public function rowsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table(self::TABLE)->whereIn('ID_STR_OUTLET', $chunk)->get() as $r) {
                $out[] = (array) $r;
            }
        }

        return $out;
    }

    /** Baris master dikelompokkan per ID_STR_OUTLET. */
    public function rowsGroupedById(array $ids): array
    {
        $g = [];
        foreach ($this->rowsByIds($ids) as $r) {
            $g[(string) $r['ID_STR_OUTLET']][] = $r;
        }

        return $g;
    }

    private function custExpr(string $col): string
    {
        return "regexp_replace(UPPER(TRIM(" . self::qcol($col) . "::text)), '\\.0$', '')";
    }

    /** Baris master yang CUST_ID-nya (ternormalisasi) ada dalam daftar. */
    public function rowsByCustIds(string $custCol, array $custIds): array
    {
        $out = [];
        $ids = array_values(array_unique($custIds));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $q = $this->custExpr($custCol) . ' IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')';
            foreach (DB::table(self::TABLE)->whereRaw($q, $chunk)->get() as $r) {
                $out[] = (array) $r;
            }
        }

        return $out;
    }

    /** Baris master yang bagian setelah "-" terakhir pada CUST_ID sama dengan salah satu tail. */
    public function rowsByTails(string $custCol, array $tails): array
    {
        $out = [];
        $tails = array_values(array_unique($tails));
        $expr = $this->custExpr($custCol);
        foreach (array_chunk($tails, 1000) as $chunk) {
            $q = "{$expr} LIKE '%-%' AND UPPER(TRIM(regexp_replace({$expr}, '^.*-', ''))) IN ("
                . implode(',', array_fill(0, count($chunk), '?')) . ')';
            foreach (DB::table(self::TABLE)->whereRaw($q, $chunk)->get() as $r) {
                $out[] = (array) $r;
            }
        }

        return $out;
    }

    /** ["DISTRIBUTOR|CUSTID" => kota] untuk CUST_ID yang ada di file baru (bukti tambahan cleansing kota). */
    public function custKotaFor(?string $custCol, ?string $distCol, array $custIds): array
    {
        if (!$custCol || !$custIds) {
            return [];
        }
        $cols = $this->columns();
        $kotaCol = in_array('KOTA_BARU', $cols, true) ? 'KOTA_BARU' : (in_array('KOTA', $cols, true) ? 'KOTA' : null);
        if (!$kotaCol) {
            return [];
        }
        $map = [];
        foreach ($this->rowsByCustIds($custCol, $custIds) as $r) {
            $k = $r[$kotaCol] ?? null;
            $c = self::normId($r[$custCol] ?? null);
            if ($c === null || $k === null || trim((string) $k) === '') {
                continue;
            }
            $d = $distCol ? self::normDist($r[$distCol] ?? '') : '';
            $map[$d . '|' . $c] = $k;
        }

        return $map;
    }

    /** key nama+kota+segmen => [ID_STR_OUTLET unik]. Ter-cache per versi master. */
    public function nameIndex(): array
    {
        return Cache::remember('mdm.nks.' . $this->version(), 3600, function () {
            $idx = [];
            $q = DB::table(self::TABLE)->select('ID_STR_OUTLET', 'PNAMLANG_AKHIR', 'KOTA_BARU', 'SEGMENT_BARU');
            foreach ($q->cursor() as $r) {
                $k = self::nameKey($r->PNAMLANG_AKHIR, $r->KOTA_BARU, $r->SEGMENT_BARU);
                $id = (string) $r->ID_STR_OUTLET;
                $idx[$k][$id] = $id;
            }

            return array_map('array_values', $idx);
        });
    }

    /** prefix ID => nomor urut tertinggi. */
    public function maxSeqByPrefix(): array
    {
        $sql = 'SELECT regexp_replace("ID_STR_OUTLET", \'\\.[0-9]+$\', \'\') AS p, '
            . 'MAX(CAST(substring("ID_STR_OUTLET" from \'\\.([0-9]+)$\') AS BIGINT)) AS m '
            . 'FROM ' . self::TABLE . ' WHERE "ID_STR_OUTLET" ~ \'\\.[0-9]+$\' GROUP BY 1';
        $out = [];
        foreach (DB::select($sql) as $r) {
            $out[$r->p] = (int) $r->m;
        }

        return $out;
    }

    /** "KOTA|SEGMEN" => prefix ID yang dipakai master (cadangan bila pedoman tidak lengkap). */
    public function prefixMap(): array
    {
        $sql = 'SELECT DISTINCT ON ("KOTA_BARU", "SEGMENT_BARU") "KOTA_BARU" AS k, "SEGMENT_BARU" AS s, "ID_STR_OUTLET" AS i '
            . 'FROM ' . self::TABLE . ' WHERE "KOTA_BARU" IS NOT NULL AND "SEGMENT_BARU" IS NOT NULL '
            . 'AND "ID_STR_OUTLET" ~ \'\\.[0-9]+$\' ORDER BY "KOTA_BARU", "SEGMENT_BARU", "ID_STR_OUTLET"';
        $out = [];
        foreach (DB::select($sql) as $r) {
            $out[$r->k . '|' . $r->s] = preg_replace('/\.[0-9]+$/', '', $r->i);
        }

        return $out;
    }

    /** Query builder master (untuk ekspor streaming). */
    public function query()
    {
        return DB::table(self::TABLE);
    }

    // ------------------------------------------------------------------
    // Simpan inkremental
    // ------------------------------------------------------------------

    /**
     * Terapkan rencana simpan dalam SATU transaksi (gagal = batal semua).
     *
     * $plan: updates[] {id_lama,id_baru,nama,kota,segmen}, inserts[] (baris + _NEW_ID), log[], id_changes[], stats[]
     * $meta: nama_file, hash_file, batch_week, ringkasan, hasil_cleansing
     */
    public function applyBatch(array $plan, array $meta): int
    {
        $this->history->ensureTables();
        $waktu = now('Asia/Jakarta');

        return DB::transaction(function () use ($plan, $meta, $waktu) {
            $this->ensureAuditColumns();

            DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);

            $this->assertIdsFree($plan);

            $nUpd = $this->applyUpdates($plan['updates'] ?? [], $waktu);

            $nIns = $this->insertRows(
                $plan['inserts'] ?? [],
                (string) ($meta['batch_week'] ?? ''),
                $waktu
            );

            // Catat riwayat batch seperti sebelumnya.
            $batchId = $this->history->recordBatch([
                'jenis' => 'UPDATE',
                'batch_week' => $meta['batch_week'] ?? '',
                'nama_file' => $meta['nama_file'] ?? '',
                'hash_file' => $meta['hash_file'] ?? '',
                'ringkasan' => ($meta['ringkasan'] ?? '')
                    . "; baris master diubah: {$nUpd}; baris ditambah: {$nIns}",
            ], $plan['log'] ?? [], $plan['id_changes'] ?? []);

            // Arsip hasil cleansing hanya dibuat setelah perubahan master berhasil.
            // Karena berada dalam transaksi yang sama, kegagalan arsip akan membatalkan
            // seluruh perubahan master dan riwayat batch.
            $this->history->recordCleansing(
                $batchId,
                $meta,
                $meta['hasil_cleansing'] ?? []
            );

            return $batchId;
        });
    }

    private function assertIdsFree(array $plan): void
    {
        $updates = $plan['updates'] ?? [];
        $vacated = array_column($updates, 'id_lama');
        $new = [];
        foreach ($plan['inserts'] ?? [] as $r) {
            if (!empty($r['_NEW_ID']) && ($r['ID_STR_OUTLET'] ?? '') !== '') {
                $new[] = (string) $r['ID_STR_OUTLET'];
            }
        }
        $moved = [];
        foreach ($updates as $u) {
            if ($u['id_baru'] !== $u['id_lama']) {
                $moved[] = (string) $u['id_baru'];
            }
        }
        $cand = array_values(array_unique(array_merge($new, array_diff($moved, $vacated))));
        if (!$cand) {
            return;
        }
        $pakai = [];
        foreach (array_chunk($cand, 1000) as $chunk) {
            foreach (DB::table(self::TABLE)->whereIn('ID_STR_OUTLET', $chunk)->distinct()->pluck('ID_STR_OUTLET') as $id) {
                $pakai[] = $id;
            }
        }
        if ($pakai) {
            throw new RuntimeException('Master berubah sejak proses dijalankan; ID berikut sudah dipakai: '
                . implode(', ', array_slice($pakai, 0, 5)) . '. Jalankan ulang cek & cleansing.');
        }
    }

    private function applyUpdates(array $updates, $waktu): int
    {
        if (!$updates) {
            return 0;
        }
        $hasSeg = isset($this->columnTypes(true)['SEGMENT_BARU']);
        $n = 0;
        foreach ($updates as $u) {
            $set = [
                'PNAMLANG_AKHIR' => self::str($u['nama']),
                'KOTA_BARU' => ($u['kota'] ?? '') === '' ? null : self::str($u['kota']),
                'ID_STR_OUTLET' => (string) $u['id_baru'],
                'updated_at' => $waktu,
            ];
            if ($hasSeg) {
                $set['SEGMENT_BARU'] = ($u['segmen'] ?? '') === '' ? null : self::str($u['segmen']);
            }
            $n += DB::table(self::TABLE)->where('ID_STR_OUTLET', (string) $u['id_lama'])->update($set);
        }

        return count($updates);
    }

    private function insertRows(array $rows, string $batchWeek, $waktu): int
    {
        if (!$rows) {
            return 0;
        }
        $types = $this->columnTypes(true);
        $skip = ['created_at', 'batch_week', 'updated_at'];
        $payload = [];
        foreach ($rows as $r) {
            $o = [];
            foreach ($r as $k => $v) {
                if (str_starts_with((string) $k, '_') || !isset($types[$k]) || in_array($k, $skip, true)) {
                    continue;
                }
                $o[$k] = $this->cast($v, $types[$k]);
            }
            $o['created_at'] = $waktu;
            $o['batch_week'] = $batchWeek;
            $payload[] = $o;
        }
        $all = [];
        foreach ($payload as $o) {
            foreach ($o as $k => $_) {
                $all[$k] = true;
            }
        }
        foreach ($payload as &$o) {
            foreach ($all as $k => $_) {
                if (!array_key_exists($k, $o)) {
                    $o[$k] = null;
                }
            }
        }
        unset($o);
        $size = max(1, intdiv(60000, max(1, count($all))));
        foreach (array_chunk($payload, min($size, 500)) as $chunk) {
            DB::table(self::TABLE)->insert($chunk);
        }

        return count($payload);
    }
}
