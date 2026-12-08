<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MasterOutletService;
use App\Services\CorrectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class MasterOutletController extends Controller
{
    public function __construct(
        private MasterOutletService $master,
        private CorrectionService $correction,
    ) {}

    public function index(Request $request)
    {
        if (!$this->master->ready()) {
            return response()->json([
                'success' => false,
                'message' => 'Tabel master outlet belum tersedia.',
            ], 503);
        }

        $columns = $this->master->columns();
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        $q = $this->master->query();

        if ($request->filled('id')) {
            $q->where('ID_STR_OUTLET', 'like', $request->query('id') . '%');
        }

        if ($request->filled('nama')) {
            $q->whereRaw('LOWER("PNAMLANG_AKHIR"::text) LIKE ?', [
                '%' . mb_strtolower($request->query('nama')) . '%',
            ]);
        }

        if ($request->filled('kota')) {
            $q->whereRaw('LOWER("KOTA_BARU"::text) LIKE ?', [
                '%' . mb_strtolower($request->query('kota')) . '%',
            ]);
        }

        if ($request->filled('segmen') && in_array('SEGMENT_BARU', $columns, true)) {
            $q->whereRaw('LOWER("SEGMENT_BARU"::text) LIKE ?', [
                '%' . mb_strtolower($request->query('segmen')) . '%',
            ]);
        }

        $result = $q->orderBy('ID_STR_OUTLET')->paginate(
            $perPage,
            ['*'],
            'page',
            $page
        );

        return response()->json([
            'success' => true,
            'data' => $result->items(),
            'pagination' => [
                'page' => $result->currentPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
                'total_pages' => $result->lastPage(),
            ],
        ]);
    }

    public function show(string $id)
    {
        $rows = $this->master->query()
            ->where('ID_STR_OUTLET', $id)
            ->get();

        if ($rows->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'ID outlet tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function search(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'string', 'max:100'],
            'nama' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:255'],
            'segmen' => ['nullable', 'string', 'max:100'],
            'cust_id' => ['nullable', 'string', 'max:150'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $limit = (int) ($data['limit'] ?? 100);
        unset($data['limit']);

        return response()->json([
            'success' => true,
            'data' => $this->correction->search($data, $limit),
        ]);
    }

    /**
     * Membangun diff berdasarkan data master terkini.
     * Format edits: { "ID_OUTLET": { "PNAMLANG_AKHIR": "...", ... } }
     */
    private function buildCorrectionDiff(array $edits): array
    {
        $sebelum = [];
        $sesudah = [];

        foreach ($edits as $id => $changes) {
            $id = (string) $id;

            if (!is_array($changes)) {
                continue;
            }

            $found = $this->correction->search(['id' => $id], 500);
            $current = null;

            foreach ($found as $row) {
                if ((string) ($row['ID_STR_OUTLET'] ?? '') === $id) {
                    $current = $row;
                    break;
                }
            }

            if (!$current) {
                continue;
            }

            $sebelum[$id] = [
                'PNAMLANG_AKHIR' => $current['PNAMLANG_AKHIR'] ?? '',
                'KOTA_BARU' => $current['KOTA_BARU'] ?? '',
                'SEGMENT_BARU' => $current['SEGMENT_BARU'] ?? '',
            ];

            $sesudah[$id] = array_merge($sebelum[$id], array_intersect_key(
                $changes,
                array_flip(['PNAMLANG_AKHIR', 'KOTA_BARU', 'SEGMENT_BARU'])
            ));
        }

        return $this->correction->diff($sebelum, $sesudah);
    }

    public function previewCorrection(Request $request)
    {
        $data = $request->validate([
            'edits' => ['required', 'array', 'min:1'],
            'edits.*' => ['required', 'array'],
            'edits.*.PNAMLANG_AKHIR' => ['sometimes', 'nullable', 'string', 'max:500'],
            'edits.*.KOTA_BARU' => ['sometimes', 'nullable', 'string', 'max:255'],
            'edits.*.SEGMENT_BARU' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ganti_id' => ['sometimes', 'boolean'],
        ]);

        try {
            $diff = $this->buildCorrectionDiff($data['edits']);

            if (!$diff['perubahan']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada perubahan yang valid.',
                    'data' => ['masalah' => $diff['masalah']],
                ], 422);
            }

            return response()->json([
                'success' => true,
                'data' => array_merge(
                    $this->correction->preview(
                        $diff['perubahan'],
                        (bool) ($data['ganti_id'] ?? false)
                    ),
                    ['masalah' => $diff['masalah']]
                ),
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat preview koreksi.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function saveCorrection(Request $request)
    {
        $data = $request->validate([
            'edits' => ['required', 'array', 'min:1'],
            'edits.*' => ['required', 'array'],
            'edits.*.PNAMLANG_AKHIR' => ['sometimes', 'nullable', 'string', 'max:500'],
            'edits.*.KOTA_BARU' => ['sometimes', 'nullable', 'string', 'max:255'],
            'edits.*.SEGMENT_BARU' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ganti_id' => ['sometimes', 'boolean'],
        ]);

        try {
            $diff = $this->buildCorrectionDiff($data['edits']);

            if (!$diff['perubahan']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada perubahan yang valid.',
                    'data' => ['masalah' => $diff['masalah']],
                ], 422);
            }

            $result = $this->correction->save(
                $diff['perubahan'],
                (bool) ($data['ganti_id'] ?? false)
            );

            return response()->json([
                'success' => true,
                'message' => 'Koreksi master berhasil disimpan.',
                'data' => [
                    'batch_id' => $result['batch_id'],
                    'id_berubah' => $result['ganti'],
                    'jumlah_dikoreksi' => count($diff['perubahan']),
                    'masalah' => $diff['masalah'],
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan koreksi master.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}