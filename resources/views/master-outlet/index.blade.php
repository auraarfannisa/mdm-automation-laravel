
@extends('layouts.app')

@section('title', 'Master Outlet - MDM Automation')

@section('content')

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
        <h2 id="totalRows">-</h2>
        <p>Total data pada master outlet</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green">✓</div>
            <span class="stat-label">Data Ditampilkan</span>
        </div>
        <h2 id="displayedRows">-</h2>
        <p>Jumlah data pada halaman ini</p>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange">⌕</div>
            <span class="stat-label">Halaman</span>
        </div>
        <h2 id="currentPage">-</h2>
        <p id="totalPages">Memuat data...</p>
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
                id="searchOutlet"
                placeholder="Cari nama outlet atau ID STR..."
            >
        </div>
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

            <tbody id="outletTableBody">
                <tr>
                    <td colspan="8" style="text-align:center; padding:30px;">
                        Memuat data master outlet...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- TABLE FOOTER --}}
    <div class="outlet-table-footer">
        <span id="tableInfo">Memuat data...</span>

        <div class="pagination-preview" id="pagination"></div>
    </div>

</section>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const apiUrl = '/api/master-outlets';
    const tableBody = document.getElementById('outletTableBody');
    const searchInput = document.getElementById('searchOutlet');

    const totalRows = document.getElementById('totalRows');
    const displayedRows = document.getElementById('displayedRows');
    const currentPage = document.getElementById('currentPage');
    const totalPages = document.getElementById('totalPages');
    const tableInfo = document.getElementById('tableInfo');
    const pagination = document.getElementById('pagination');

    let page = 1;
    const perPage = 20;
    let searchTimer = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char];
        });
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('id-ID');
    }

    function renderRows(rows) {

        if (!rows || rows.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="8" style="text-align:center; padding:30px;">
                        Data outlet tidak ditemukan.
                    </td>
                </tr>
            `;
            return;
        }

        tableBody.innerHTML = rows.map((row, index) => {

            const nomor = ((page - 1) * perPage) + index + 1;

            return `
                <tr>
                    <td>${nomor}</td>
                    <td>${escapeHtml(row.ID_STR_OUTLET)}</td>
                    <td>${escapeHtml(row.CUST_ID)}</td>
                    <td>${escapeHtml(row.PNAMLANG_AKHIR)}</td>
                    <td>${escapeHtml(row.ALAMAT)}</td>
                    <td>${escapeHtml(row.KOTA_BARU)}</td>
                    <td>
                        <span class="segment-badge">
                            ${escapeHtml(row.SEGMENT_BARU ?? row.SEGMENT)}
                        </span>
                    </td>
                    <td>${escapeHtml(row.DISTRIBUTOR)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderPagination(paginationData) {

        const current = paginationData.page;
        const last = paginationData.total_pages;

        pagination.innerHTML = '';

        function addButton(label, targetPage, disabled, active = false) {

            const button = document.createElement('button');

            button.textContent = label;
            button.disabled = disabled;

            if (active) {
                button.classList.add('current-page');
            }

            button.addEventListener('click', function () {
                page = targetPage;
                loadOutlets();
            });

            pagination.appendChild(button);
        }

        addButton('‹', current - 1, current <= 1);

        const start = Math.max(1, current - 2);
        const end = Math.min(last, current + 2);

        for (let i = start; i <= end; i++) {
            addButton(
                String(i),
                i,
                i === current,
                i === current
            );
        }

        addButton('›', current + 1, current >= last);
    }

    async function loadOutlets() {

        tableBody.innerHTML = `
            <tr>
                <td colspan="8" style="text-align:center; padding:30px;">
                    Memuat data master outlet...
                </td>
            </tr>
        `;

        const keyword = searchInput.value.trim();

        const params = new URLSearchParams({
            page: page,
            per_page: perPage
        });

        if (keyword) {
            // Jika berupa angka, cari berdasarkan ID.
            // Selain itu, cari berdasarkan nama outlet.
            if (/^\d+$/.test(keyword)) {
                params.append('id', keyword);
            } else {
                params.append('nama', keyword);
            }
        }

        try {

            const response = await fetch(`${apiUrl}?${params.toString()}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                }
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Gagal mengambil data outlet.');
            }

            const rows = result.data || [];
            const paginationData = result.pagination;

            renderRows(rows);
            renderPagination(paginationData);

            totalRows.textContent = formatNumber(paginationData.total);
            displayedRows.textContent = formatNumber(rows.length);
            currentPage.textContent = paginationData.page;
            totalPages.textContent = `Dari ${formatNumber(paginationData.total_pages)} halaman`;

            const first = paginationData.total === 0
                ? 0
                : ((paginationData.page - 1) * paginationData.per_page) + 1;

            const last = Math.min(
                paginationData.page * paginationData.per_page,
                paginationData.total
            );

            tableInfo.textContent =
                `Menampilkan ${formatNumber(first)}–${formatNumber(last)} dari ${formatNumber(paginationData.total)} data`;

        } catch (error) {

            console.error('Master Outlet API:', error);

            tableBody.innerHTML = `
                <tr>
                    <td colspan="8" style="text-align:center; padding:30px; color:#dc2626;">
                        ${escapeHtml(error.message)}
                    </td>
                </tr>
            `;

            tableInfo.textContent = 'Gagal memuat data.';
            totalRows.textContent = '-';
            displayedRows.textContent = '-';
            currentPage.textContent = '-';
            totalPages.textContent = 'Terjadi kesalahan';
            pagination.innerHTML = '';
        }
    }

    searchInput.addEventListener('input', function () {

        clearTimeout(searchTimer);

        searchTimer = setTimeout(function () {
            page = 1;
            loadOutlets();
        }, 400);

    });

    // Ambil data pertama kali halaman dibuka.
    loadOutlets();

});
</script>
@endpush
