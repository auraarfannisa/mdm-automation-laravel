```blade
@extends('layouts.app')

@section('title', 'Riwayat Perubahan - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Monitoring <span>/</span> Riwayat Perubahan
        </div>

        <h1>Riwayat Perubahan</h1>
        <p>
            Pantau seluruh aktivitas perubahan data pada master outlet,
            termasuk jenis perubahan, outlet terkait, waktu, dan detail aktivitas.
        </p>
    </div>
</div>

{{-- SUMMARY --}}
<div class="stats-grid outlet-stats">
    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue">↻</div>
            <span class="stat-label">Total Perubahan</span>
        </div>

        <h2>{{ number_format($riwayat->total(), 0, ',', '.') }}</h2>
        <p>Total aktivitas perubahan yang tercatat</p>
    </div>
</div>

{{-- RIWAYAT TABLE --}}
<section class="panel outlet-panel">

    <div class="panel-header outlet-header">
        <div>
            <h3>Daftar Riwayat Perubahan</h3>
            <p>
                Riwayat perubahan data master outlet berdasarkan aktivitas terbaru
            </p>
        </div>
    </div>

    {{-- TABLE --}}
    <div class="table-responsive">
        <table class="outlet-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Waktu Perubahan</th>
                    <th>ID Batch</th>
                    <th>Nama File</th>
                    <th>Jenis Perubahan</th>
                    <th>ID Outlet</th>
                    <th>Detail Perubahan</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($riwayat as $index => $item)

                    @php
                        $jenis = strtoupper($item['jenis'] ?? '-');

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
                            <strong>
                                {{ isset($item['batch_id']) ? '#' . $item['batch_id'] : '-' }}
                            </strong>
                        </td>

                        <td>
                            {{ $item['nama_file'] ?? '-' }}
                        </td>

                        <td>
                            <span class="segment-badge">
                                {{ $jenis }}
                            </span>
                        </td>

                        <td>
                            <strong>{{ $item['id_str_outlet'] ?? '-' }}</strong>
                        </td>

                        <td>
                            {{ $item['detail'] ?? '-' }}
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td colspan="7"
                            style="text-align: center; padding: 40px;">
                            <div style="font-size: 28px; margin-bottom: 8px;">
                                ↻
                            </div>

                            <strong>Belum Ada Riwayat Perubahan</strong>

                            <p style="margin-top: 6px;">
                                Aktivitas perubahan data master outlet akan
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
                dari {{ number_format($riwayat->total(), 0, ',', '.') }} perubahan
            @else
                Belum ada data riwayat.
            @endif
        </span>

        <div class="pagination-preview">
            {{ $riwayat->links('vendor.pagination.custom') }}
        </div>

    </div>

</section>

@endsection