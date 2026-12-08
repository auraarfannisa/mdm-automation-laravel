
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

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon red">⧉</div>
            <span class="stat-label">Status Database</span>
        </div>
        <h2>Connected</h2>
        <p>Koneksi PostgreSQL berhasil</p>
    </div>

</div>

<div class="content-grid">

    <section class="panel activity-panel">
        <div class="panel-header">
            <div>
                <h3>Informasi Sistem</h3>
                <p>Informasi database MDM Automation</p>
            </div>
        </div>

        <div class="activity-item">
            <div class="activity-icon green">✓</div>
            <div class="activity-info">
                <strong>Koneksi database berhasil</strong>
                <span>Laravel terhubung dengan PostgreSQL Neon</span>
            </div>
            <span class="status success">Connected</span>
        </div>

        <div class="activity-item">
            <div class="activity-icon blue">▣</div>
            <div class="activity-info">
                <strong>Master Outlet</strong>
                <span>{{ number_format($totalBaris, 0, ',', '.') }} baris data tersedia</span>
            </div>
            <span class="status success">Available</span>
        </div>

        <div class="activity-item">
            <div class="activity-icon orange">↻</div>
            <div class="activity-info">
                <strong>Data ID Outlet</strong>
                <span>{{ number_format($totalIdUnik, 0, ',', '.') }} ID berbeda terdaftar</span>
            </div>
            <span class="status success">Available</span>
        </div>
    </section>

    <section class="panel summary-panel">
        <div class="panel-header">
            <div>
                <h3>Data Overview</h3>
                <p>Ringkasan data master outlet</p>
            </div>
        </div>

        <div class="summary-number">
            <h2>{{ number_format($totalBaris, 0, ',', '.') }}</h2>
            <span>Total baris data outlet</span>
        </div>

        <div class="progress-item">
            <div class="progress-label">
                <span>ID Outlet Unik</span>
                <strong>
                    {{ $totalBaris > 0 ? number_format(($totalIdUnik / $totalBaris) * 100, 1, ',', '.') : '0' }}%
                </strong>
            </div>
            <div class="progress-track">
                <div
                    class="progress-fill valid"
                    style="width: {{ $totalBaris > 0 ? ($totalIdUnik / $totalBaris) * 100 : 0 }}%"
                ></div>
            </div>
        </div>

        <div class="progress-item">
            <div class="progress-label">
                <span>Selisih Baris dan ID Unik</span>
                <strong>
                    {{ $totalBaris > 0 ? number_format((($totalBaris - $totalIdUnik) / $totalBaris) * 100, 1, ',', '.') : '0' }}%
                </strong>
            </div>
            <div class="progress-track">
                <div
                    class="progress-fill correction"
                    style="width: {{ $totalBaris > 0 ? (($totalBaris - $totalIdUnik) / $totalBaris) * 100 : 0 }}%"
                ></div>
            </div>
        </div>

        <p class="summary-note">
            Persentase menunjukkan perbandingan jumlah ID unik dan selisih baris terhadap total data.
            Selisih ini belum tentu seluruhnya merupakan data duplikat.
        </p>
    </section>

</div>

@endsection
