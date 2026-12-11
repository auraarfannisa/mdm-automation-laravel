<?php

namespace App\Services;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Filter bergaya Excel (banyak kondisi DAN/ATAU, urut, pilih kolom) dan penulisan xlsx/csv secara streaming.
 * Kondisi: ['kolom' => 'KOTA_BARU', 'op' => 'has', 'nilai' => 'bandung'].
 */
class ExportService
{
    /** label UI => kode op */
    public const OP_FILTER = [
        'pilih nilai (daftar)' => 'daftar', 'mengandung' => 'has', 'tidak mengandung' => 'nothas',
        'sama dengan' => 'eq', 'diawali' => 'starts', 'diakhiri' => 'ends', 'kosong' => 'blank',
        'tidak kosong' => 'notblank', 'lebih besar dari (>)' => 'gt', 'lebih besar atau sama (>=)' => 'ge',
        'lebih kecil dari (<)' => 'lt', 'lebih kecil atau sama (<=)' => 'le', 'antara (angka)' => 'between',
    ];

    public const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    // ------------------------------------------------------------------
    // Filter
    // ------------------------------------------------------------------

    private function angka(mixed $v): ?float
    {
        $t = str_replace(',', '.', trim(MasterOutletService::str($v)));

        return is_numeric($t) ? (float) $t : null;
    }

    /** True/false untuk satu nilai; null bila kondisi belum diisi (kondisi diabaikan). */
    public function matchValue(mixed $v, string $op, mixed $nilai): ?bool
    {
        $t = MasterOutletService::str($v);
        $kosong = trim($t) === '';
        $tl = mb_strtolower(trim($t));
        switch ($op) {
            case 'blank':
                return $kosong;
            case 'notblank':
                return !$kosong;
            case 'daftar':
                $nilai = (array) $nilai;
                if (!$nilai) {
                    return null;
                }
                $set = array_map('strval', array_diff($nilai, ['(kosong)']));

                return in_array($t, $set, true) || (in_array('(kosong)', $nilai, true) && $kosong);
            case 'has':
            case 'nothas':
            case 'eq':
            case 'starts':
            case 'ends':
                $q = mb_strtolower(trim(MasterOutletService::str($nilai)));
                if ($q === '') {
                    return null;
                }

                return match ($op) {
                    'has' => str_contains($tl, $q),
                    'nothas' => !str_contains($tl, $q),
                    'eq' => $tl === $q,
                    'starts' => str_starts_with($tl, $q),
                    'ends' => str_ends_with($tl, $q),
                };
            case 'between':
                $lo = $this->angka($nilai[0] ?? null);
                $hi = $this->angka($nilai[1] ?? null);
                if ($lo === null && $hi === null) {
                    return null;
                }
                $x = $this->angka($t);

                return $x !== null && ($lo === null || $x >= $lo) && ($hi === null || $x <= $hi);
            default:
                $a = $this->angka($nilai);
                if ($a === null) {
                    return null;
                }
                $x = $this->angka($t);
                if ($x === null) {
                    return false;
                }

                return match ($op) {
                    'gt' => $x > $a, 'ge' => $x >= $a, 'lt' => $x < $a, 'le' => $x <= $a, default => null,
                };
        }
    }

    /** Filter streaming. $mode: 'AND' | 'OR'. Tanpa kondisi aktif = semua baris. */
    public function filter(iterable $rows, array $conds, string $mode = 'AND'): \Generator
    {
        foreach ($rows as $i => $row) {
            $hasil = null;
            foreach ($conds as $c) {
                if (empty($c['kolom'])) {
                    continue;
                }
                $m = $this->matchValue($row[$c['kolom']] ?? null, $c['op'] ?? 'has', $c['nilai'] ?? null);
                if ($m === null) {
                    continue;
                }
                $hasil = $hasil === null ? $m : (strtoupper($mode) === 'AND' ? ($hasil && $m) : ($hasil || $m));
            }
            if ($hasil !== false) {
                yield $i => $row;
            }
        }
    }

    /** Urut + pilih kolom (butuh array penuh). Kolom numerik diurutkan sebagai angka. */
    public function arrange(array $rows, ?string $urut = null, bool $naik = true, array $kolom = []): array
    {
        if ($urut) {
            $punya = array_filter(array_column($rows, $urut), fn ($v) => MasterOutletService::str($v) !== '');
            $angka = $punya && count(array_filter($punya, fn ($v) => $this->angka($v) !== null)) >= count($punya) * 0.9;
            $key = fn ($r) => $angka ? $this->angka($r[$urut] ?? null) : mb_strtolower(MasterOutletService::str($r[$urut] ?? ''));
            usort($rows, function ($a, $b) use ($key, $naik) {
                $x = $key($a);
                $y = $key($b);
                if ($x === null || $x === '') {
                    return ($y === null || $y === '') ? 0 : 1;
                }
                if ($y === null || $y === '') {
                    return -1;
                }

                return $naik ? $x <=> $y : $y <=> $x;
            });
        }
        if ($kolom) {
            $rows = array_map(fn ($r) => array_intersect_key($r, array_flip($kolom)), $rows);
        }

        return $rows;
    }

    /** Nilai unik sebuah kolom untuk dropdown filter (maks $limit). */
    public function distinctValues(iterable $rows, string $kolom, int $limit = 5000): array
    {
        $u = [];
        foreach ($rows as $r) {
            $v = MasterOutletService::str($r[$kolom] ?? '');
            if (trim($v) !== '') {
                $u[$v] = true;
                if (count($u) > $limit) {
                    break;
                }
            }
        }
        $k = array_map('strval', array_keys($u));
        sort($k);

        return $k;
    }

    public function preview(iterable $rows, int $limit = 500): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[] = $r;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Tata letak kolom
    // ------------------------------------------------------------------

    /** KOTA_BARU tepat setelah KOTA, PNAMLANG_AKHIR tepat setelah PNAMLANG. */
    public function rapatkan(array $row): array
    {
        $cols = array_keys($row);
        foreach ([['KOTA', 'KOTA_BARU'], ['PNAMLANG', 'PNAMLANG_AKHIR']] as [$asal, $hasil]) {
            $a = array_search($asal, $cols, true);
            $h = array_search($hasil, $cols, true);
            if ($a !== false && $h !== false && $h !== $a + 1) {
                array_splice($cols, $h, 1);
                $a = array_search($asal, $cols, true);
                array_splice($cols, $a + 1, 0, [$hasil]);
            }
        }
        $o = [];
        foreach ($cols as $c) {
            $o[$c] = $row[$c];
        }

        return $o;
    }

    // ------------------------------------------------------------------
    // Tulis file (streaming; aman untuk puluhan ribu baris)
    // ------------------------------------------------------------------

    public function path(string $namaDasar, string $ext): string
    {
        $dir = storage_path('app/exports');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $aman = preg_replace('/[^A-Za-z0-9._-]/', '_', $namaDasar);

        return $dir . DIRECTORY_SEPARATOR . $aman . '_' . now('Asia/Jakarta')->format('Ymd_His') . '.' . $ext;
    }

    private function cell(mixed $v): mixed
    {
        if ($v === null || (is_float($v) && is_nan($v))) {
            return null;
        }
        if (is_array($v) || is_object($v)) {
            return json_encode($v);
        }
        if (is_bool($v)) {
            return $v ? 'TRUE' : 'FALSE';
        }

        return $v;
    }

    /**
     * @param array<string,iterable> $sheets nama sheet => baris (array atau generator)
     * @return string path file xlsx
     */
    public function toXlsx(array $sheets, ?string $path = null, string $namaDasar = 'EXPORT'): string
    {
        $path ??= $this->path($namaDasar, 'xlsx');
        $w = new Writer();
        $w->openToFile($path);
        $first = true;
        foreach ($sheets as $nama => $rows) {
            if (!$first) {
                $w->addNewSheetAndMakeItCurrent();
            }
            $first = false;
            $w->getCurrentSheet()->setName(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', '_', (string) $nama), 0, 31));
            $header = null;
            foreach ($rows as $r) {
                if ($header === null) {
                    $header = array_keys($r);
                    $w->addRow(Row::fromValues($header));
                }
                $w->addRow(Row::fromValues(array_map(fn ($c) => $this->cell($r[$c] ?? null), $header)));
            }
        }
        $w->close();

        return $path;
    }

    public function toCsv(iterable $rows, ?string $path = null, string $namaDasar = 'EXPORT'): string
    {
        $path ??= $this->path($namaDasar, 'csv');
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
        $header = null;
        foreach ($rows as $r) {
            if ($header === null) {
                $header = array_keys($r);
                fputcsv($f, $header);
            }
            fputcsv($f, array_map(fn ($c) => MasterOutletService::str($this->cell($r[$c] ?? null)), $header));
        }
        fclose($f);

        return $path;
    }

    /** Ekspor master (streaming dari DB) dengan filter. Kembalikan generator baris yang sudah difilter & dirapatkan. */
/**
 * Ambil data master outlet untuk export.
 * Hanya mengambil kolom yang diperlukan agar lebih efisien.
 */
public function masterRows(
    MasterOutletService $master,
    array $conds = [],
    string $mode = 'AND',
    array $columns = []
): \Generator {
    $select = array_values(array_unique(array_filter(array_merge(
        $columns,
        array_column($conds, 'kolom')
    ))));

    $src = (function () use ($master, $select) {
        $query = $master->query();

        if (!empty($select)) {
            $query->select($select);
        }

        foreach ($query->cursor() as $row) {
            yield (array) $row;
        }
    })();

    yield from $this->filter($src, $conds, $mode);
}

    /** Workbook hasil update (setara to_excel_bytes). $plan = hasil OutletMatchingService::buildPlan. */
    public function resultWorkbook(array $plan, ?string $path = null): string
    {
        $idBaru = array_values(array_map(fn ($r) => $this->rapatkan($this->bersih($r)),
            array_filter($plan['inserts'] ?? [], fn ($r) => !empty($r['_NEW_ID']))));
        $gabung = array_values(array_map(fn ($r) => $this->bersih($r),
            array_filter($plan['inserts'] ?? [], fn ($r) => empty($r['_NEW_ID']))));
        $sheets = ['ID_BARU' => $idBaru, 'LOG_PERUBAHAN' => $plan['log'] ?? [], 'PERLU_DICEK' => $plan['perlu_cek'] ?? []];
        if (!empty($plan['cust_match'])) {
            $sheets['KEPUTUSAN_CUST'] = $plan['cust_match'];
        }
        if ($gabung) {
            $sheets['GABUNG_ROW'] = $gabung;
        }

        return $this->toXlsx(array_filter($sheets, fn ($s) => $s !== []), $path, 'HASIL_UPDATE');
    }

    private function bersih(array $r): array
    {
        return array_filter($r, fn ($k) => !str_starts_with((string) $k, '_')
            && !in_array($k, ['SETUJU', 'BUANG', 'GABUNG', 'KOTA_ASAL', 'PNAMLANG_ASAL', 'CATATAN_CEK', 'NAMA_KOTOR', 'BARIS_EXCEL',
                'ID_MASTER_SAMA', 'PNAMLANG_MASTER_SAMA', 'ALAMAT_MASTER_SAMA', 'SKOR_ALAMAT_SAMA', 'CUST_ID_MASTER_SAMA', 'JML_ROW_MASTER_SAMA'], true),
            ARRAY_FILTER_USE_KEY);
    }
}