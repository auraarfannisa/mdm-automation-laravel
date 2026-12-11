<?php

namespace App\Http\Controllers;

use App\Services\MasterOutletService;

class DashboardController extends Controller
{
    public function index(MasterOutletService $master)
    {
        $totalBaris = $master->query()->count();

        $totalIdUnik = $master->query()
            ->distinct()
            ->count('ID_STR_OUTLET');

        $dataSegment = $master->query()
            ->selectRaw("
                COALESCE(
                    NULLIF(TRIM(\"SEGMENT_BARU\"::text), ''),
                    'Belum Diisi'
                ) AS segment,
                COUNT(*) AS total
            ")
            ->groupBy('SEGMENT_BARU')
            ->orderByDesc('total')
            ->get();

        $jumlahSegment = $dataSegment->count();

        return view('dashboard.index', compact(
            'totalBaris',
            'totalIdUnik',
            'dataSegment',
            'jumlahSegment'
        ));
    }
}
