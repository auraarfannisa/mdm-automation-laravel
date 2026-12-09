
@extends('layouts.app')

@section('title', 'Unduh Data - MDM Automation')

@section('content')

<div class="download-page">

    {{-- HEADER --}}
    <div class="page-heading">
        <div>
            <div class="page-breadcrumb">
                Dashboard <span>/</span> Monitoring <span>/</span> Unduh Data
            </div>

            <h1>Unduh Data</h1>
            <p>Unduh data master dan hasil pengolahan sesuai kebutuhan.</p>
        </div>
    </div>

    {{-- INFORMASI --}}
    <div class="download-intro">
        <div class="download-intro-icon">↓</div>
        <div>
            <h3>Pusat Unduhan Data</h3>
            <p>
                Pilih jenis data yang ingin diunduh. Kamu dapat mengunduh seluruh
                data master, data baru, data berdasarkan filter, maupun hasil proses.
            </p>
        </div>
    </div>

    {{-- PILIHAN UNDUHAN --}}
    <div class="download-section-heading">
        <div>
            <h2>Pilih Jenis Unduhan</h2>
            <p>Tersedia empat jenis data yang dapat disiapkan untuk diunduh.</p>
        </div>
    </div>

    <div class="download-grid">

        {{-- SELURUH DATA MASTER --}}
        <div class="download-card">
            <div class="download-card-top">
                <div class="download-icon download-icon-blue">
                    <span>▤</span>
                </div>
                <span class="download-number">01</span>
            </div>

            <div class="download-card-content">
                <h3>Seluruh Data Master</h3>
                <p>
                    Unduh keseluruhan data outlet yang tersimpan
                    di database master.
                </p>
            </div>

            <div class="download-card-info">
                <div>
                    <span class="info-label">Cakupan Data</span>
                    <strong>Seluruh data master</strong>
                </div>
                <div>
                    <span class="info-label">Format</span>
                    <strong>Excel (.xlsx)</strong>
                </div>
            </div>

            <div class="download-card-footer">
                <span class="download-status status-blue">Data Master</span>
                <span class="download-arrow">↓</span>
            </div>
        </div>

        {{-- DATA BARU --}}
        <div class="download-card">
            <div class="download-card-top">
                <div class="download-icon download-icon-green">
                    <span>＋</span>
                </div>
                <span class="download-number">02</span>
            </div>

            <div class="download-card-content">
                <h3>Data Baru</h3>
                <p>
                    Unduh data outlet yang baru ditambahkan
                    melalui proses unggah data.
                </p>
            </div>

            <div class="download-card-info">
                <div>
                    <span class="info-label">Cakupan Data</span>
                    <strong>Data yang baru ditambahkan</strong>
                </div>
                <div>
                    <span class="info-label">Format</span>
                    <strong>Excel (.xlsx)</strong>
                </div>
            </div>

            <div class="download-card-footer">
                <span class="download-status status-green">Data Baru</span>
                <span class="download-arrow">↓</span>
            </div>
        </div>

        {{-- DATA SESUAI FILTER --}}
        <div class="download-card">
            <div class="download-card-top">
                <div class="download-icon download-icon-orange">
                    <span>☷</span>
                </div>
                <span class="download-number">03</span>
            </div>

            <div class="download-card-content">
                <h3>Data Sesuai Filter</h3>
                <p>
                    Pilih data berdasarkan wilayah, cabang,
                    distributor, atau segmentasi outlet.
                </p>
            </div>

            <div class="download-card-info">
                <div>
                    <span class="info-label">Cakupan Data</span>
                    <strong>Sesuai kriteria pilihan</strong>
                </div>
                <div>
                    <span class="info-label">Format</span>
                    <strong>Excel (.xlsx)</strong>
                </div>
            </div>

            <div class="download-card-footer">
                <span class="download-status status-orange">Data Terfilter</span>
                <span class="download-arrow">↓</span>
            </div>
        </div>

        {{-- HASIL PROSES --}}
        <div class="download-card">
            <div class="download-card-top">
                <div class="download-icon download-icon-purple">
                    <span>✓</span>
                </div>
                <span class="download-number">04</span>
            </div>

            <div class="download-card-content">
                <h3>Hasil Proses</h3>
                <p>
                    Unduh hasil pengolahan data, termasuk
                    hasil cleansing dan pencocokan data.
                </p>
            </div>

            <div class="download-card-info">
                <div>
                    <span class="info-label">Cakupan Data</span>
                    <strong>Hasil proses pengolahan</strong>
                </div>
                <div>
                    <span class="info-label">Format</span>
                    <strong>Excel (.xlsx)</strong>
                </div>
            </div>

            <div class="download-card-footer">
                <span class="download-status status-purple">Hasil Pengolahan</span>
                <span class="download-arrow">↓</span>
            </div>
        </div>

    </div>

    {{-- CATATAN --}}
    <div class="download-note">
        <div class="download-note-icon">i</div>
        <div>
            <h4>Informasi Unduhan</h4>
            <p>
                Data yang diunduh akan mengikuti kondisi data yang tersimpan
                di database. Riwayat setiap aktivitas unduhan nantinya dapat
                dilihat melalui menu Riwayat Aktivitas.
            </p>
        </div>
    </div>

</div>

@endsection
