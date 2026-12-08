
@extends('layouts.app')

@section('title', 'Master Outlet - MDM Automation')

@section('content')

{{-- PAGE HEADING --}}
<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Master Outlet
        </div>
        <h1>Master Outlet</h1>
        <p>Lihat, cari, dan telusuri seluruh data outlet yang tersimpan di database master.</p>
    </div>
</div>

{{-- SUMMARY --}}
<div class="stats-grid outlet-stats">

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">▣</div>
            <span class="stat-label">Total Baris</span>
        </div>
        <h2>87.465</h2>
        <p>Total data pada master outlet</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green">✓</div>
            <span class="stat-label">ID STR Unik</span>
        </div>
        <h2>49.799</h2>
        <p>Jumlah ID STR berbeda</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange">⌕</div>
            <span class="stat-label">ID STR Kosong</span>
        </div>
        <h2>0</h2>
        <p>Baris tanpa ID_STR_OUTLET</p>
    </div>

</div>

{{-- MASTER OUTLET TABLE --}}
<section class="panel outlet-panel">

    <div class="panel-header outlet-header">
        <div>
            <h3>Daftar Master Outlet</h3>
            <p>Telusuri informasi outlet yang tersimpan di database</p>
        </div>
    </div>

    {{-- SEARCH --}}
    <div class="outlet-toolbar">

        <div class="outlet-search">
            <span>⌕</span>
            <input
                type="text"
                placeholder="Cari nama outlet, ID STR, Customer ID, atau alamat..."
                disabled
            >
        </div>

    </div>

    {{-- FILTERS --}}
    <div class="outlet-filters">

        <select disabled>
            <option>Semua Distributor</option>
        </select>

        <select disabled>
            <option>Semua Cabang</option>
        </select>

        <select disabled>
            <option>Semua Kota</option>
        </select>

        <select disabled>
            <option>Semua Segmentasi</option>
        </select>

    </div>

    {{-- TABLE --}}
    <div class="table-responsive">

        <table class="outlet-table">

            <thead>
                <tr>
                    <th>No.</th>
                    <th>ID STR Outlet</th>
                    <th>Customer ID</th>
                    <th>Nama Outlet</th>
                    <th>Alamat</th>
                    <th>Kota</th>
                    <th>Segmentasi</th>
                    <th>Distributor</th>
                </tr>
            </thead>

            <tbody>

                <tr>
                    <td>01</td>
                    <td>Preview</td>
                    <td>Preview</td>
                    <td>Contoh Nama Outlet</td>
                    <td>Contoh Alamat Outlet</td>
                    <td>Palembang</td>
                    <td><span class="segment-badge">Apotek</span></td>
                    <td>KFTD</td>
                </tr>

                <tr>
                    <td>02</td>
                    <td>Preview</td>
                    <td>Preview</td>
                    <td>Contoh Nama Outlet</td>
                    <td>Contoh Alamat Outlet</td>
                    <td>Prabumulih</td>
                    <td><span class="segment-badge">Rumah Sakit</span></td>
                    <td>KFTD</td>
                </tr>

                <tr>
                    <td>03</td>
                    <td>Preview</td>
                    <td>Preview</td>
                    <td>Contoh Nama Outlet</td>
                    <td>Contoh Alamat Outlet</td>
                    <td>Palembang</td>
                    <td><span class="segment-badge">Klinik</span></td>
                    <td>AAM</td>
                </tr>

            </tbody>

        </table>

    </div>

    {{-- TABLE FOOTER --}}
    <div class="outlet-table-footer">

        <span>Data di atas merupakan contoh tampilan.</span>

        <div class="pagination-preview">
            <button disabled>‹</button>
            <button class="current-page" disabled>1</button>
            <button disabled>2</button>
            <button disabled>3</button>
            <button disabled>›</button>
        </div>

    </div>

</section>

@endsection
