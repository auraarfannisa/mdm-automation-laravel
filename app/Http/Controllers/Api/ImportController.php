<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PedomanService;
use App\Services\ImportDataService;
use App\Services\DraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ImportController extends Controller
{
    public function __construct(
        private ImportDataService $import,
        private DraftService $drafts,
        private PedomanService $pedoman
    ) {}

    /**
     * Upload Excel dan mengambil daftar sheet.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:51200'],
        ]);

        try {
            $file = $request->file('file');
            $token = Str::random(32);

            $path = $file->storeAs(
                'mdm-imports',
                $token . '.xlsx',
                'local'
            );

            $fullPath = Storage::disk('local')->path($path);
            $sheets = $this->import->sheetNames($fullPath);

            if (empty($sheets)) {
                Storage::disk('local')->delete($path);

                return response()->json([
                    'success' => false,
                    'message' => 'File tidak memiliki sheet yang dapat dibaca.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'File berhasil diunggah.',
                'data' => [
                    'token' => $token,
                    'filename' => $file->getClientOriginalName(),
                    'sheets' => $sheets,
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca file Excel.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Mengambil header dan preview sheet terpilih.
     */
    public function preview(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:32'],
            'sheet' => ['required'],
        ]);

        $path = 'mdm-imports/' . $data['token'] . '.xlsx';

        if (!Storage::disk('local')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'File upload tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        try {
            $fullPath = Storage::disk('local')->path($path);

            $header = $this->import->sheetHeader(
                $fullPath,
                $data['sheet']
            );

            $result = $this->import->readSheet(
                $fullPath,
                $data['sheet']
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'header' => $header,
                    'preview' => array_slice($result['rows'], 0, 10),
                    'total_rows' => count($result['rows']),
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca sheet.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Menjalankan proses cleansing.
     */
    public function cleanse(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:32'],
            'sheet' => ['required'],
        ]);

        $path = 'mdm-imports/' . $data['token'] . '.xlsx';

        if (!Storage::disk('local')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'File upload tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        try {
            $fullPath = Storage::disk('local')->path($path);

            $sheetData = $this->import->readSheet(
                $fullPath,
                $data['sheet']
            );

            $prepared = $this->import->prepare($sheetData['rows']);
            $cleaned = $this->import->cleanse($prepared['rows']);

            if (empty($cleaned)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data yang dapat diproses.',
                ], 422);
            }

            $saved = $this->drafts->save($data['token'], [
                'nama_file' => $data['token'] . '.xlsx',
                'tahap' => 1,
                'cl' => $cleaned,
                'info_bersih' => $prepared['info'],
                'saved' => false,
            ]);

            if (!$saved) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hasil cleansing gagal disimpan sebagai draft.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Cleansing berhasil dan draft tersimpan.',
                'data' => [
                    'token' => $data['token'],
                    'total_rows' => count($cleaned),
                    'prepare_info' => $prepared['info'],
                    'preview' => array_slice($cleaned, 0, 10),
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menjalankan proses cleansing.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Mengambil daftar kota/kabupaten resmi dari master wilayah.
     */
    public function wilayah()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'kota' => $this->pedoman->allOfficialNames(),
            ],
        ]);
    }

    /**
     * Mengambil ringkasan hasil cleansing.
     */
    public function result(string $token, Request $request)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $rows = $restored['state']['cl'] ?? [];

        $totalAnomali = 0;
        $totalOtomatis = 0;
        $totalBersih = 0;
        $groups = [];

        foreach ($rows as $row) {
            $catatan = $this->import->catatanCleansing($row);
            $oto = $row['_KOTA_OTO'] ?? null;

            $grup = $this->import->grup($catatan, $oto);
            $groups[$grup] = ($groups[$grup] ?? 0) + 1;

            if ($catatan !== '') {
                $totalAnomali++;
            } elseif ($grup === 'Kota diubah otomatis (bukti kuat, info saja)') {
                $totalOtomatis++;
            } else {
                $totalBersih++;
            }
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => [
                'total_rows' => count($rows),
                'total_data' => count($rows),
                'total_anomali' => $totalAnomali,
                'total_otomatis' => $totalOtomatis,
                'total_bersih' => $totalBersih,
                'groups' => $groups,
                'prepare_info' => $restored['state']['info_bersih'] ?? [],
                'rows' => array_slice(
                    $rows,
                    ($page - 1) * $perPage,
                    $perPage
                ),
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => (int) ceil(count($rows) / $perPage),
                ],
            ],
        ]);
    }

    /**
     * Mengambil seluruh data dan mengelompokkannya untuk review.
     */
    public function anomalies(string $token)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $rows = $restored['state']['cl'] ?? [];

        $groups = [];
        $totalAnomali = 0;
        $totalOtomatis = 0;
        $totalBersih = 0;

        foreach ($rows as $row) {
            $catatan = $this->import->catatanCleansing($row);
            $oto = $row['_KOTA_OTO'] ?? null;

            $grup = $this->import->grup($catatan, $oto);

            [$skor, , $labelPrioritas] =
                $this->import->kategoriMasalah($catatan);

            if ($catatan !== '') {
                $status = 'Perlu diperiksa';

                $prioritas = match (true) {
                    $skor >= 3 => 'Tinggi',
                    $skor === 2 => 'Sedang',
                    default => 'Rendah',
                };

                $totalAnomali++;
            } elseif ($grup === 'Kota diubah otomatis (bukti kuat, info saja)') {
                $status = 'Informasi otomatis';
                $prioritas = 'Informasi';

                $totalOtomatis++;
            } else {
                $status = 'Bersih';
                $prioritas = 'Tidak ada';

                $totalBersih++;
            }

            $row['_CATATAN_REVIEW'] = $catatan;
            $row['_GRUP_REVIEW'] = $grup;
            $row['_STATUS_REVIEW'] = $status;
            $row['_PRIORITAS_REVIEW'] = $prioritas;
            $row['_LABEL_PRIORITAS'] = $labelPrioritas;

            $groups[$grup][] = $row;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'total_data' => count($rows),
                'total_anomali' => $totalAnomali,
                'total_otomatis' => $totalOtomatis,
                'total_bersih' => $totalBersih,
                'groups' => $groups,
                'urutan_grup' => $this->import->urutanGrup(),
            ],
        ]);
    }

    /**
     * Menyimpan perubahan data hasil cleansing.
     */
    public function edit(Request $request, string $token)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $data = $request->validate([
            'baris_excel' => ['required', 'integer', 'min:1'],
            'KOTA_BARU' => ['sometimes', 'nullable', 'string', 'max:255'],
            'SEGMENT_BARU' => ['sometimes', 'nullable', 'string', 'max:100'],
            'PNAMLANG_AKHIR' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        // Validasi KOTA_BARU berdasarkan daftar resmi master wilayah.
        if (
            array_key_exists('KOTA_BARU', $data) &&
            trim($data['KOTA_BARU'] ?? '') !== ''
        ) {
            $kota = $this->pedoman->normalizeOfficial($data['KOTA_BARU']);

            if (!$this->pedoman->isOfficial($kota)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kota tidak tersedia dalam master wilayah. Silakan pilih kota dari daftar.',
                ], 422);
            }

            $data['KOTA_BARU'] = $kota;
        }

        $edit = array_intersect_key($data, array_flip([
            'KOTA_BARU',
            'SEGMENT_BARU',
            'PNAMLANG_AKHIR',
        ]));

        if (empty($edit)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada kolom yang dikoreksi.',
            ], 422);
        }

        $rows = $restored['state']['cl'] ?? [];
        $found = false;
        $updatedRow = null;

        foreach ($rows as $i => $row) {
            if ((int) ($row['BARIS_EXCEL'] ?? 0) !== (int) $data['baris_excel']) {
                continue;
            }

            $rows[$i] = $this->import->applyEdit($row, $edit);
            $updatedRow = $rows[$i];
            $found = true;
            break;
        }

        if (!$found) {
            return response()->json([
                'success' => false,
                'message' => 'Baris Excel tidak ditemukan dalam draft.',
            ], 404);
        }

        $state = $restored['state'];
        $state['cl'] = $rows;
        $state['tahap'] = 1;
        $state['saved'] = false;

        if (!$this->drafts->save($token, $state)) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan koreksi ke draft.',
            ], 500);
        }

        $catatan = $this->import->catatanCleansing($updatedRow);
        $grup = $this->import->grup(
            $catatan,
            $updatedRow['_KOTA_OTO'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Koreksi berhasil disimpan.',
            'data' => [
                'row' => $updatedRow,
                'catatan_review' => $catatan,
                'grup_review' => $grup,
            ],
        ]);
    }
}
