<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExportService;
use App\Services\MasterOutletService;
use Illuminate\Http\Request;
use Throwable;
use App\Services\DownloadHistoryService;

class ExportController extends Controller
{
    public function __construct(
        private ExportService $export,
        private MasterOutletService $master,
        private DownloadHistoryService $downloadHistory,
    ) {}

    public function masterOutlets(Request $request)
    {
        $data = $request->validate([
            'format' => ['nullable', 'in:csv,xlsx'],
            'mode' => ['nullable', 'in:AND,OR'],
            'conds' => ['nullable', 'array'],
            'conds.*.kolom' => ['required_with:conds', 'string'],
            'conds.*.op' => ['required_with:conds', 'string'],
            'conds.*.nilai' => ['nullable'],
            'urut' => ['nullable', 'string'],
            'naik' => ['nullable', 'boolean'],
            'kolom' => ['nullable', 'array'],
            'kolom.*' => ['string'],
        ]);

        try {
            $available = $this->master->columns();
            $selected = $data['kolom'] ?? $available;

            $invalid = array_values(array_diff($selected, $available));

            if ($invalid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ada kolom export yang tidak tersedia.',
                    'invalid_columns' => $invalid,
                ], 422);
            }

            $conditions = $data['conds'] ?? [];

            foreach ($conditions as $condition) {
                if (!in_array($condition['kolom'], $available, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Kolom filter {$condition['kolom']} tidak tersedia.",
                    ], 422);
                }
            }

            $rows = $this->export->masterRows(
                $this->master,
                $conditions,
                $data['mode'] ?? 'AND'
            );

            $format = $data['format'] ?? 'xlsx';
            $filename = 'MASTER_OUTLET_' . now('Asia/Jakarta')->format('Ymd_His');

            $jumlahData = 0;

            $selectedRows = $this->selectColumnsAndCount(
                $rows,
                $selected,
                $jumlahData
            );

            if ($format === 'csv') {
                $path = $this->export->toCsv(
                    $selectedRows,
                    null,
                    $filename
                );
            } else {
                $prepared = iterator_to_array($selectedRows, false);

                if (!empty($data['urut'])) {
                    if (!in_array($data['urut'], $available, true)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Kolom pengurutan tidak tersedia.',
                        ], 422);
                    }

                    $prepared = $this->export->arrange(
                        $prepared,
                        $data['urut'],
                        (bool) ($data['naik'] ?? true),
                        $selected
                    );
                }

                $path = $this->export->toXlsx(
                    ['MASTER_OUTLET' => $prepared],
                    null,
                    $filename
                );
            }

            if ($jumlahData === 0) {
                if (file_exists($path)) {
                    unlink($path);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data yang sesuai untuk diunduh.',
                ], 404);
            }

            $this->downloadHistory->record(
                empty($conditions) ? 'SELURUH DATA MASTER' : 'DATA SESUAI FILTER',
                basename($path),
                $jumlahData,
                null,
                'Format: ' . strtoupper($format)
                    . '; Kolom: ' . implode(', ', $selected)
                    . '; Mode filter: ' . ($data['mode'] ?? 'AND')
            );

            return response()->download($path)->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat file export.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    private function selectColumns(iterable $rows, array $columns): \Generator
    {
        foreach ($rows as $row) {
            $selected = [];

            foreach ($columns as $column) {
                $selected[$column] = $row[$column] ?? null;
            }

            yield $selected;
        }
    }

    private function selectColumnsAndCount(
        iterable $rows,
        array $columns,
        int &$count
    ): \Generator {
        foreach ($rows as $row) {
            $selected = [];

            foreach ($columns as $column) {
                $selected[$column] = $row[$column] ?? null;
            }

            $count++;

            yield $selected;
        }
    }

    public function newOutlets(int $batchId)
    {
        try {
            $history = app(\App\Services\BatchHistoryService::class);

            $batch = \Illuminate\Support\Facades\DB::table('riwayat_batch')
                ->where('id', $batchId)
                ->first();

            if (!$batch) {
                return response()->json([
                    'success' => false,
                    'message' => 'Batch tidak ditemukan.',
                ], 404);
            }

            $rows = $history->idBaru($batchId);

            if (empty($rows)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data baru pada batch ini.',
                ], 404);
            }

            $filename = 'DATA_BARU_BATCH_' . $batchId . '_'
                . now('Asia/Jakarta')->format('Ymd_His');

            $path = $this->export->toXlsx([
                'DATA_BARU' => $rows,
            ], null, $filename);

            $this->downloadHistory->record(
                'DATA BARU',
                basename($path),
                count($rows),
                $batchId,
                'Unduhan data baru dari batch ' . $batchId
            );

            return response()->download($path)->deleteFileAfterSend(true);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat file data baru.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}