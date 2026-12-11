<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BatchHistoryService;
use Illuminate\Support\Facades\DB;

class HistoryController extends Controller
{
    public function __construct(private BatchHistoryService $history) {}

    public function batches()
    {
        return response()->json([
            'success' => true,
            'data' => $this->history->riwayat(100),
        ]);
    }

    public function batch(string $id)
    {
        if (!ctype_digit($id)) {
            return response()->json([
                'success' => false,
                'message' => 'ID batch tidak valid.',
            ], 422);
        }

        $batch = DB::table('riwayat_batch')->where('id', (int) $id)->first();

        if (!$batch) {
            return response()->json([
                'success' => false,
                'message' => 'Riwayat batch tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $batch,
        ]);
    }

    public function logs()
    {
        return response()->json([
            'success' => true,
            'data' => $this->history->logPerubahan(3000),
        ]);
    }

    public function ids()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'riwayat' => $this->history->riwayatId(),
                'id_baru' => $this->history->idBaru(),
                'id_lama' => $this->history->mapIdLama(),
            ],
        ]);
    }

    public function cityCorrections()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'koreksi' => $this->history->koreksiKota(3000),
                'riwayat_kota' => $this->history->riwayatKota(),
                'kota_berubah_id_tetap' => $this->history->kotaBerubahIdTetap(),
            ],
        ]);
    }

    public function downloadBatches()
    {
        try {
            $history = app(\App\Services\BatchHistoryService::class);

            return response()->json([
                'success' => true,
                'data' => $history->daftarBatchUpdate(),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar batch.',
            ], 500);
        }
    }
}