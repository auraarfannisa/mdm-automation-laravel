```blade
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
            Pantau seluruh aktivitas penyimpanan data ke database master,
            termasuk informasi batch, file, waktu, dan ringkasan hasil proses.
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
        <p>Total aktivitas penyimpanan yang tercatat</p>
    </div>
</div>

{{-- RIWAYAT TABLE --}}
<section class="panel outlet-panel">

    <div class="panel-header outlet-header">
        <div>
            <h3>Daftar Riwayat Penyimpanan</h3>
            <p>
                Riwayat proses penyimpanan data master berdasarkan aktivitas terbaru
            </p>
        </div>
    </div>

    {{-- TABLE --}}
    <div class="table-responsive">
        <table class="outlet-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>ID Batch</th>
                    <th>Waktu Penyimpanan</th>
                    <th>Jenis Proses</th>
                    <th>Minggu Batch</th>
                    <th>Nama File</th>
                    <th>Ringkasan</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($riwayat as $index => $item)

                    @php
                        $jenis = strtoupper($item['jenis'] ?? 'UPDATE');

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

                        <td>
                            <strong>#{{ $item['id'] ?? '-' }}</strong>
                        </td>

                        <td>{{ $waktu }}</td>

                        <td>
                            <span class="segment-badge">
                                {{ $jenis }}
                            </span>
                        </td>

                        <td>{{ $item['batch_week'] ?? '-' }}</td>

                        <td>{{ $item['nama_file'] ?? '-' }}</td>

                        <td>
                            {{ $item['ringkasan'] ?? 'Tidak ada ringkasan.' }}
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td colspan="7"
                            style="text-align: center; padding: 40px;">
                            <div style="font-size: 28px; margin-bottom: 8px;">
                                ▤
                            </div>

                            <strong>Belum Ada Riwayat Penyimpanan</strong>

                            <p style="margin-top: 6px;">
                                Aktivitas penyimpanan data master akan
                                ditampilkan di halaman ini.
                            </p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- TABLE FOOTER --}}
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