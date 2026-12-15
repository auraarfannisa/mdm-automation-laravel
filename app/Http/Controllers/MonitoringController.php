<?php

namespace App\Http\Controllers;

use App\Services\BatchHistoryService;
use App\Services\DownloadHistoryService;
use Illuminate\Pagination\LengthAwarePaginator;

class MonitoringController extends Controller
{
    public function __construct(
        private BatchHistoryService $history,
        private DownloadHistoryService $downloadHistory
    ) {}

    private function paginateArray(
        array $items,
        int $perPage = 50,
        string $pageName = 'page'
    ): LengthAwarePaginator {
        $currentPage = LengthAwarePaginator::resolveCurrentPage($pageName);

        return new LengthAwarePaginator(
            array_slice($items, ($currentPage - 1) * $perPage, $perPage),
            count($items),
            $perPage,
            $currentPage,
            [
                'path' => request()->url(),
                'query' => request()->query(),
                'pageName' => $pageName,
            ]
        );
    }

    /**
     * Riwayat penyimpanan master dan seluruh aktivitas unduhan.
     */
    public function riwayatPenyimpanan()
    {
        // 1. Riwayat penyimpanan master.
        $penyimpanan = collect($this->history->riwayat(1000))
            ->map(function ($item) {
                return [
                    'id' => $item['id'] ?? null,
                    'waktu' => $item['waktu'] ?? null,
                    'aktivitas' => 'PENYIMPANAN MASTER',
                    'kategori' => $item['jenis'] ?? 'UPDATE',
                    'batch_id' => $item['id'] ?? null,
                    'batch_week' => $item['batch_week'] ?? '-',
                    'nama_file' => $item['nama_file'] ?? '-',
                    'jumlah_data' => null,
                    'ringkasan' => $item['ringkasan'] ?? 'Penyimpanan data master.',
                ];
            });

        // 2. Riwayat seluruh aktivitas unduhan.
        $unduhan = collect($this->downloadHistory->latest(1000))
            ->map(function ($item) {
                return [
                    'id' => $item['id'] ?? null,
                    'waktu' => $item['waktu'] ?? null,
                    'aktivitas' => 'UNDUHAN',
                    'kategori' => $item['jenis'] ?? 'UNDUHAN',
                    'batch_id' => $item['batch_id'] ?? null,
                    'batch_week' => '-',
                    'nama_file' => $item['nama_file'] ?? '-',
                    'jumlah_data' => $item['jumlah_data'] ?? null,
                    'ringkasan' => $item['detail'] ?? 'Unduhan data.',
                ];
            });

        // 3. Gabungkan dan urutkan berdasarkan waktu.
        $gabungan = $penyimpanan
            ->concat($unduhan)
            ->sortByDesc(function ($item) {
                return $item['waktu']
                    ? strtotime($item['waktu'])
                    : 0;
            })
            ->values()
            ->all();

        $riwayat = $this->paginateArray($gabungan);

        return view(
            'monitoring.riwayat-penyimpanan',
            compact('riwayat')
        );
    }

    public function riwayatPerubahan()
    {
        $riwayat = $this->paginateArray(
            $this->history->logPerubahan(3000)
        );

        return view('monitoring.riwayat-perubahan', compact('riwayat'));
    }

    public function riwayatGantiId()
    {
        $riwayat = $this->paginateArray(
            $this->history->riwayatId()
        );

        return view('monitoring.riwayat-ganti-id', compact('riwayat'));
    }

    public function riwayatKoreksiKota()
    {
        $riwayat = $this->paginateArray(
            $this->history->koreksiKota(3000)
        );

        $riwayatKotaTetap = $this->paginateArray(
            $this->history->kotaBerubahIdTetap(),
            50,
            'page_kota_tetap'
        );

        return view(
            'monitoring.riwayat-koreksi-kota',
            compact('riwayat', 'riwayatKotaTetap')
        );
    }
}
