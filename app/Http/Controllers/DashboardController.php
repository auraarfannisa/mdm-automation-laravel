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

        return view('dashboard.index', compact(
            'totalBaris',
            'totalIdUnik'
        ));
    }
}
