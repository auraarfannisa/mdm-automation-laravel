
@extends('layouts.app')

@section('title', 'Dashboard - MDM Automation')

@section('content')

<div class="welcome-section">
    <div>
        <h1>Dashboard Overview</h1>
        <p>Selamat datang di sistem Master Data Management Automation.</p>
    </div>

    <div class="date-box">
        <span>●</span> System Overview
    </div>
</div>

<div class="stats-grid">

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">▣</div>
            <span class="stat-label">Total Data Outlet</span>
        </div>
        <h2>{{ number_format($totalBaris, 0, ',', '.') }}</h2>
        <p>Total baris data outlet di database</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green">✓</div>
            <span class="stat-label">ID Outlet Unik</span>
        </div>
        <h2>{{ number_format($totalIdUnik, 0, ',', '.') }}</h2>
        <p>Jumlah ID outlet yang berbeda</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange">!</div>
            <span class="stat-label">ID Berulang</span>
        </div>
        <h2>{{ number_format($totalBaris - $totalIdUnik, 0, ',', '.') }}</h2>
        <p>Selisih baris data dengan ID unik</p>
    </div>

</div>

<div class="content-grid"
     id="segmentCharts"
     data-labels="{{ json_encode($dataSegment->pluck('segment')->values()) }}"
     data-totals="{{ json_encode($dataSegment->pluck('total')->map(fn ($value) => (int) $value)->values()) }}">

    <section class="panel">
        <div class="panel-header">
            <div>
                <h3>Jumlah Outlet per Segment</h3>
                <p>Distribusi seluruh data outlet berdasarkan segment</p>
            </div>
        </div>

        <div style="height: 320px; position: relative;">
            <canvas id="segmentBarChart"></canvas>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <div>
                <h3>Persentase Outlet per Segment</h3>
                <p>Proporsi setiap segment dari seluruh data outlet</p>
            </div>
        </div>

        <div style="height: 320px; position: relative;">
            <canvas id="segmentDoughnutChart"></canvas>
        </div>
    </section>

</div>

@endsection
