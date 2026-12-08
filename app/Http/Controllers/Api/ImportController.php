<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
        private DraftService $drafts
    ) {}

    /**
     * Upload Excel dan mengambil daftar sheet.
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx',
                'max:51200',
            ],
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

            // 1. Baca data dari sheet Excel
            $sheetData = $this->import->readSheet(
                $fullPath,
                $data['sheet']
            );

            // 2. Persiapan data: hapus baris kosong,
            // tangani header duplikat, dan gabungkan baris identik
            $prepared = $this->import->prepare($sheetData['rows']);

            // 3. Jalankan cleansing
            $cleaned = $this->import->cleanse($prepared['rows']);

            if (empty($cleaned)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data yang dapat diproses.',
                ], 422);
            }

            // 4. Simpan hasil cleansing sebagai draft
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

            // 5. Kembalikan ringkasan dan preview ke frontend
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


    public function result(string $token, Request $request)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $rows = $restored['state']['cl'];
        $groups = [];
        $totalAnomali = 0;
        $totalBersih = 0;

        foreach ($rows as $row) {
            $catatan = $this->import->catatanCleansing($row);
            $grup = $this->import->grup(
                $catatan,
                $row['_KOTA_OTO'] ?? null
            );

            $groups[$grup] = ($groups[$grup] ?? 0) + 1;

            if ($catatan !== '') {
                $totalAnomali++;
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
                'total_anomali' => $totalAnomali,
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

    public function anomalies(string $token)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $groups = [];

        foreach ($restored['state']['cl'] as $row) {
            $catatan = $this->import->catatanCleansing($row);

            if ($catatan === '') {
                continue;
            }

            $grup = $this->import->grup(
                $catatan,
                $row['_KOTA_OTO'] ?? null
            );

            $row['_CATATAN_REVIEW'] = $catatan;
            $row['_GRUP_REVIEW'] = $grup;

            $groups[$grup][] = $row;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'total_anomali' => array_sum(
                    array_map('count', $groups)
                ),
                'groups' => $groups,
                'urutan_grup' => $this->import->urutanGrup(),
            ],
        ]);
    }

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

        $rows = $restored['state']['cl'];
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

        return response()->json([
            'success' => true,
            'message' => 'Koreksi berhasil disimpan.',
            'data' => [
                'row' => $updatedRow,
                'catatan_review' => $catatan,
                'grup_review' => $this->import->grup(
                    $catatan,
                    $updatedRow['_KOTA_OTO'] ?? null
                ),
            ],
        ]);
    }
}
