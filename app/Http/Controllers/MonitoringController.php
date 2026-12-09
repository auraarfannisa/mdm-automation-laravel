<?php

namespace App\Http\Controllers;

use App\Services\BatchHistoryService;
use Illuminate\Pagination\LengthAwarePaginator;

class MonitoringController extends Controller
{
    public function __construct(
        private BatchHistoryService $history
    ) {}

    /**
     * Membuat paginator dari data berbentuk array.
     */
    private function paginateArray(
        array $items,
        int $perPage = 50,
        string $pageName = 'page'
    ): LengthAwarePaginator {
        $currentPage = LengthAwarePaginator::resolveCurrentPage($pageName);

        $data = array_slice(
            $items,
            ($currentPage - 1) * $perPage,
            $perPage
        );

        return new LengthAwarePaginator(
            $data,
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
     * Riwayat penyimpanan master.
     */
    public function riwayatPenyimpanan()
    {
        $riwayat = $this->paginateArray(
            $this->history->riwayat(100)
        );

        return view('monitoring.riwayat-penyimpanan', compact('riwayat'));
    }

    /**
     * Riwayat perubahan per outlet.
     */
    public function riwayatPerubahan()
    {
        $riwayat = $this->paginateArray(
            $this->history->logPerubahan(3000)
        );

        return view('monitoring.riwayat-perubahan', compact('riwayat'));
    }

    /**
     * Riwayat pergantian ID outlet.
     */
    public function riwayatGantiId()
    {
        $riwayat = $this->paginateArray(
            $this->history->riwayatId()
        );

        return view('monitoring.riwayat-ganti-id', compact('riwayat'));
    }

    /**
     * Riwayat koreksi kota.
     */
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
