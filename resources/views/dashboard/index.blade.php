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
        <h2>12.450</h2>
        <p>Total data outlet terdaftar</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green">✓</div>
            <span class="stat-label">Data Valid</span>
        </div>
        <h2>11.820</h2>
        <p>Data yang telah tervalidasi</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange">!</div>
            <span class="stat-label">Perlu Koreksi</span>
        </div>
        <h2>430</h2>
        <p>Data yang perlu diperbaiki</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon red">⧉</div>
            <span class="stat-label">Data Duplikat</span>
        </div>
        <h2>200</h2>
        <p>Data terindikasi duplikat</p>
    </div>

</div>

<div class="content-grid">

    <section class="panel activity-panel">
        <div class="panel-header">
            <div>
                <h3>Aktivitas Terbaru</h3>
                <p>Ringkasan aktivitas sistem</p>
            </div>
            <a href="#">Lihat semua</a>
        </div>

        <div class="activity-item">
            <div class="activity-icon green">✓</div>
            <div class="activity-info">
                <strong>Data cleansing selesai</strong>
                <span>Proses pembersihan data outlet</span>
            </div>
            <span class="status success">Selesai</span>
        </div>

        <div class="activity-item">
            <div class="activity-icon orange">↻</div>
            <div class="activity-info">
                <strong>Koreksi data kota</strong>
                <span>Pembaruan data wilayah outlet</span>
            </div>
            <span class="status pending">Diproses</span>
        </div>

        <div class="activity-item">
            <div class="activity-icon blue">↑</div>
            <div class="activity-info">
                <strong>Import data outlet</strong>
                <span>Penambahan data master outlet</span>
            </div>
            <span class="status success">Selesai</span>
        </div>
    </section>

    <section class="panel summary-panel">
        <div class="panel-header">
            <div>
                <h3>Data Overview</h3>
                <p>Ringkasan status data</p>
            </div>
        </div>

        <div class="summary-number">
            <h2>12.450</h2>
            <span>Total data</span>
        </div>

        <div class="progress-item">
            <div class="progress-label">
                <span>Data Valid</span>
                <strong>94.9%</strong>
            </div>
            <div class="progress-track">
                <div class="progress-fill valid" style="width: 94.9%"></div>
            </div>
        </div>

        <div class="progress-item">
            <div class="progress-label">
                <span>Perlu Koreksi</span>
                <strong>3.5%</strong>
            </div>
            <div class="progress-track">
                <div class="progress-fill correction" style="width: 3.5%"></div>
            </div>
        </div>

        <div class="progress-item">
            <div class="progress-label">
                <span>Duplikat</span>
                <strong>1.6%</strong>
            </div>
            <div class="progress-track">
                <div class="progress-fill duplicate" style="width: 1.6%"></div>
            </div>
        </div>
    </section>

</div>

@endsection