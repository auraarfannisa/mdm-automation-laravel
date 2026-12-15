@extends('layouts.app')

@section('title', 'Riwayat Penyimpanan - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Monitoring <span>/</span> Riwayat Penyimpanan
        </div>

        <h1>Riwayat Penyimpanan</h1>

        <p>
            Pantau riwayat penyimpanan data master dan seluruh aktivitas
            unduhan data, termasuk hasil pencarian, filter, dan proses baru.
        </p>
    </div>
</div>

{{-- SUMMARY --}}
<div class="stats-grid outlet-stats">

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">▣</div>
            <span class="stat-label">Total Riwayat</span>
        </div>

        <h2>{{ number_format($riwayat->total(), 0, ',', '.') }}</h2>
        <p>Total penyimpanan dan unduhan</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">▤</div>
            <span class="stat-label">Penyimpanan Master</span>
        </div>

        <h2>
            {{ number_format($riwayat->getCollection()->where('aktivitas', 'PENYIMPANAN MASTER')->count(), 0, ',', '.') }}
        </h2>
        <p>Aktivitas pada halaman ini</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">⇩</div>
            <span class="stat-label">Unduhan</span>
        </div>

        <h2>
            {{ number_format($riwayat->getCollection()->where('aktivitas', 'UNDUHAN')->count(), 0, ',', '.') }}
        </h2>
        <p>Aktivitas pada halaman ini</p>
    </div>

</div>

{{-- TABLE --}}
<section class="panel outlet-panel">

    <div class="panel-header outlet-header">
        <div>
            <h3>Daftar Riwayat Penyimpanan dan Unduhan</h3>

            <p>
                Seluruh aktivitas berdasarkan waktu terbaru.
            </p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="outlet-table">

            <thead>
                <tr>
                    <th>No.</th>
                    <th>Waktu</th>
                    <th>Aktivitas</th>
                    <th>Kategori</th>
                    <th>ID Batch</th>
                    <th>Minggu Batch</th>
                    <th>Nama File</th>
                    <th>Jumlah Data</th>
                    <th>Ringkasan</th>
                </tr>
            </thead>

            <tbody>

                @forelse ($riwayat as $index => $item)

                    @php
                        $waktu = !empty($item['waktu'])
                            ? \Carbon\Carbon::parse($item['waktu'])
                                ->timezone('Asia/Jakarta')
                                ->format('d/m/Y H:i:s')
                            : '-';
                    @endphp

                    <tr>
                        <td>
                            {{ $riwayat->firstItem() + $index }}
                        </td>

                        <td>{{ $waktu }}</td>

                        <td>
                            <span class="segment-badge">
                                {{ $item['aktivitas'] }}
                            </span>
                        </td>

                        <td>{{ $item['kategori'] }}</td>

                        <td>
                            {{ $item['batch_id'] ? '#' . $item['batch_id'] : '-' }}
                        </td>

                        <td>{{ $item['batch_week'] }}</td>

                        <td>{{ $item['nama_file'] }}</td>

                        <td>
                            {{ $item['jumlah_data'] !== null
                                ? number_format($item['jumlah_data'], 0, ',', '.')
                                : '-' }}
                        </td>

                        <td>{{ $item['ringkasan'] }}</td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="9"
                            style="text-align:center; padding:40px;">

                            <strong>
                                Belum Ada Riwayat Penyimpanan atau Unduhan
                            </strong>

                            <p style="margin-top:6px;">
                                Aktivitas akan ditampilkan setelah proses
                                penyimpanan atau unduhan dilakukan.
                            </p>
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>
    </div>

    <div class="outlet-table-footer">

        <span>
            @if ($riwayat->total() > 0)
                Menampilkan {{ $riwayat->firstItem() }}–{{ $riwayat->lastItem() }}
                dari {{ number_format($riwayat->total(), 0, ',', '.') }} riwayat
            @else
                Belum ada data riwayat.
            @endif
        </span>

        <div class="pagination-preview">
            {{ $riwayat->links() }}
        </div>

    </div>

</section>

@endsection
