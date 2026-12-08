<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Koreksi data master yang SUDAH tersimpan (salah simpan / perbaikan susulan).
 * Unit edit = outlet (semua baris master ber-ID_STR_OUTLET sama): nama, kota, segmen, dan (opsional) ID mengikuti kota/segmen.
 * Tercatat di riwayat_batch (jenis KOREKSI), log_perubahan, dan riwayat_id.
 */
class CorrectionService
{
    public function __construct(
        private MasterOutletService $master,
        private OutletIdService $ids,
        private PedomanService $pedoman,
        private BatchHistoryService $history,
    ) {
    }

    /**
     * Cari outlet (satu baris per ID_STR_OUTLET).
     *
     * @param array $kriteria id, nama, kota, segmen, cust_id (semua opsional; teks = mengandung, tidak peka huruf besar/kecil)
     */
    public function search(array $kriteria, int $limit = 300): array
    {
        $mc = $this->master->columns();
        $kc = MasterOutletService::detectColumn($mc, 'cust_id');
        $ka = MasterOutletService::detectColumn($mc, 'alamat');
        $kd = MasterOutletService::detectColumn($mc, 'distributor');
        $q = DB::table(MasterOutletService::TABLE)->groupBy('ID_STR_OUTLET')->orderBy('ID_STR_OUTLET')->limit($limit);
        $q->selectRaw('"ID_STR_OUTLET", MIN("PNAMLANG_AKHIR") AS "PNAMLANG_AKHIR", MIN("KOTA_BARU") AS "KOTA_BARU", '
            . 'MIN("SEGMENT_BARU") AS "SEGMENT_BARU", COUNT(*) AS "JML_ROW"');
        if ($ka) {
            $q->selectRaw('MIN(' . $this->q($ka) . '::text) AS "ALAMAT"');
        }
        if ($kc) {
            $q->selectRaw('string_agg(DISTINCT ' . $this->q($kc) . '::text, \', \') AS "CUST_ID"');
        }
        if ($kd) {
            $q->selectRaw('string_agg(DISTINCT ' . $this->q($kd) . '::text, \', \') AS "DISTRIBUTOR"');
        }
        $like = fn ($v) => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($v))) . '%';
        if (!empty($kriteria['id'])) {
            $q->where('ID_STR_OUTLET', 'like', trim($kriteria['id']) . '%');
        }
        foreach (['nama' => 'PNAMLANG_AKHIR', 'kota' => 'KOTA_BARU', 'segmen' => 'SEGMENT_BARU'] as $k => $col) {
            if (!empty($kriteria[$k])) {
                $q->whereRaw('LOWER(' . $this->q($col) . '::text) LIKE ?', [$like($kriteria[$k])]);
            }
        }
        if (!empty($kriteria['cust_id']) && $kc) {
            $q->whereRaw('LOWER(' . $this->q($kc) . '::text) LIKE ?', [$like($kriteria['cust_id'])]);
        }

        return $q->get()->map(fn ($r) => (array) $r)->all();
    }

    private function q(string $col): string
    {
        return '"' . str_replace('"', '""', $col) . '"';
    }

    /**
     * Bandingkan tabel sebelum/sesudah edit menjadi daftar perubahan.
     *
     * @param array $sebelum [ID => {PNAMLANG_AKHIR, KOTA_BARU, SEGMENT_BARU}]
     * @param array $sesudah [ID => {PNAMLANG_AKHIR, KOTA_BARU, SEGMENT_BARU}]
     * @return array{perubahan:array, masalah:array}
     */
    public function diff(array $sebelum, array $sesudah): array
    {
        $perubahan = $masalah = [];
        $S = fn ($v) => MasterOutletService::str($v);
        foreach ($sesudah as $id => $b) {
            $a = $sebelum[$id] ?? null;
            if (!$a) {
                continue;
            }
            $lama = [trim($S($a['PNAMLANG_AKHIR'])), MasterOutletService::up($a['KOTA_BARU'] ?? ''), MasterOutletService::up($a['SEGMENT_BARU'] ?? '')];
            $baru = [trim($S($b['PNAMLANG_AKHIR'])), MasterOutletService::up($b['KOTA_BARU'] ?? ''), MasterOutletService::up($b['SEGMENT_BARU'] ?? '')];
            if ($lama === $baru) {
                continue;
            }
            if ($baru[0] === '') {
                $masalah[] = "{$id}: nama tidak boleh kosong.";
                continue;
            }
            $perubahan[] = [
                'id' => (string) $id, 'nama' => $baru[0], 'kota' => $baru[1] ?: null, 'segmen' => $baru[2] ?: null,
                'lama' => [$S($a['PNAMLANG_AKHIR']), $S($a['KOTA_BARU'] ?? ''), $S($a['SEGMENT_BARU'] ?? '')],
            ];
        }

        return ['perubahan' => $perubahan, 'masalah' => $masalah];
    }

    /** Pratinjau: kode ID baru (bila ganti ID) + peringatan kota/segmen di luar pedoman. */
    public function preview(array $perubahan, bool $gantiId): array
    {
        $baris = [];
        $tak = [];
        foreach ($perubahan as $p) {
            $baris[] = [
                'ID_STR_OUTLET' => $p['id'], 'NAMA_LAMA' => $p['lama'][0], 'NAMA_BARU' => $p['nama'],
                'KOTA_LAMA' => $p['lama'][1], 'KOTA_BARU' => $p['kota'] ?? '', 'SEGMEN_LAMA' => $p['lama'][2], 'SEGMEN_BARU' => $p['segmen'] ?? '',
                'KODE_ID_BARU' => $gantiId ? ($this->ids->prefixId($p['kota'], $p['segmen']) ?? 'tidak ditemukan di pedoman') : '',
            ];
            if ($this->ids->hasPedoman()
                && (($p['kota'] && !$this->ids->kotaKnown($p['kota'])) || ($p['segmen'] && !$this->ids->segmentKnown($p['segmen'])))) {
                $tak[] = $p['id'];
            }
        }

        return ['baris' => $baris, 'peringatan_pedoman' => $tak];
    }

    /**
     * Simpan koreksi dalam satu transaksi. Semua baris ber-ID_STR_OUTLET sama ikut diubah.
     * Bila $gantiId: ID dibuat ulang mengikuti kode pedoman (kota + segmen baru) dengan nomor urut berikutnya.
     *
     * @return array{batch_id:int, ganti:array<int,array{0:string,1:string}>}
     */
    public function save(array $perubahan, bool $gantiId = false): array
    {
        if (!$perubahan) {
            throw new RuntimeException('Tidak ada perubahan untuk disimpan.');
        }
        $this->history->ensureTables();
        $waktu = now('Asia/Jakarta');

        return DB::transaction(function () use ($perubahan, $gantiId, $waktu) {
            DB::statement('ALTER TABLE ' . MasterOutletService::TABLE . ' ADD COLUMN IF NOT EXISTS updated_at TIMESTAMPTZ');
            DB::select('SELECT pg_advisory_xact_lock(?)', [MasterOutletService::LOCK_KEY]);
            $hasSeg = in_array('SEGMENT_BARU', $this->master->columns(), true);
            $seq = [];
            $ganti = [];
            $log = [];
            $idChanges = [];
            foreach ($perubahan as $p) {
                $idLama = $p['id'];
                $idBaru = $idLama;
                if ($gantiId && $this->ids->hasPedoman()) {
                    $pref = $this->ids->prefixId($p['kota'], $p['segmen']);
                    if ($pref && $pref !== $this->ids->prefixFromId($idLama)) {
                        if (!isset($seq[$pref])) {
                            $seq[$pref] = $this->maxSeqFor($pref);
                        }
                        $idBaru = $this->ids->nextId($pref, $seq);
                    }
                }
                $set = ['PNAMLANG_AKHIR' => $p['nama'], 'KOTA_BARU' => $p['kota'], 'ID_STR_OUTLET' => $idBaru, 'updated_at' => $waktu];
                if ($hasSeg) {
                    $set['SEGMENT_BARU'] = $p['segmen'];
                }
                $n = DB::table(MasterOutletService::TABLE)->where('ID_STR_OUTLET', $idLama)->update($set);
                if ($n === 0) {
                    throw new RuntimeException("Outlet {$idLama} tidak ditemukan di master (mungkin sudah berubah). Muat ulang halaman.");
                }
                [$nl, $kl, $sl] = $p['lama'];
                $log[] = ['JENIS' => 'KOREKSI MASTER', 'ID_STR_OUTLET' => $idBaru, 'SUMBER' => 'Koreksi Data Master',
                    'DETAIL' => "'{$nl}' / {$kl} / {$sl} -> '{$p['nama']}' / " . ($p['kota'] ?? '') . ' / ' . ($p['segmen'] ?? '')
                        . ($idBaru !== $idLama ? "; ID {$idLama} -> {$idBaru}" : '') . "; {$n} baris master"];
                if ($idBaru !== $idLama) {
                    $ganti[] = [$idLama, $idBaru];
                    $idChanges[] = ['ID_LAMA' => $idLama, 'ID_BARU' => $idBaru, 'PNAMLANG_LAMA' => $nl, 'PNAMLANG_BARU' => $p['nama'],
                        'KOTA_LAMA' => $kl, 'KOTA_BARU' => $p['kota'], 'SEGMENT_LAMA' => $sl, 'SEGMENT_BARU' => $p['segmen'],
                        'SEBAB' => 'koreksi manual', 'JML_ROW' => $n, 'CUST_ID_BARU' => ''];
                }
            }
            $bid = $this->history->recordBatch([
                'jenis' => 'KOREKSI', 'batch_week' => now('Asia/Jakarta')->format('o-\WW'), 'nama_file' => 'KOREKSI MANUAL',
                'hash_file' => bin2hex(random_bytes(16)),
                'ringkasan' => count($perubahan) . ' outlet dikoreksi; ID berganti: ' . count($ganti),
            ], $log, $idChanges);

            return ['batch_id' => $bid, 'ganti' => $ganti];
        });
    }

    private function maxSeqFor(string $prefix): int
    {
        $max = 0;
        foreach (DB::table(MasterOutletService::TABLE)->where('ID_STR_OUTLET', 'like', $prefix . '.%')->distinct()->pluck('ID_STR_OUTLET') as $id) {
            $tail = substr(strrchr((string) $id, '.'), 1);
            if (ctype_digit($tail)) {
                $max = max($max, (int) $tail);
            }
        }

        return $max;
    }
}