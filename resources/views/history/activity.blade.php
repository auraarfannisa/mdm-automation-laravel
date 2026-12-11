
@extends('layouts.app')

@section('title', 'Riwayat Aktivitas - MDM Automation')

@section('content')

<div class="activity-page">

    {{-- HEADER --}}
    <div class="page-heading">
        <div>
            <div class="page-breadcrumb">
                Dashboard <span>/</span> Monitoring <span>/</span> Riwayat Aktivitas
            </div>

            <h1>Riwayat Aktivitas</h1>
            <p>Menampilkan aktivitas pemrosesan dan perubahan data master.</p>
        </div>
    </div>

    {{-- INFORMASI --}}
    <div class="activity-intro">
        <div class="activity-intro-icon">◷</div>
        <div>
            <h3>Catatan Aktivitas Sistem</h3>
            <p>
                Halaman ini mencatat aktivitas proses data,
                perubahan informasi data master, dan perubahan ID outlet.
            </p>
        </div>
    </div>

    {{-- RINGKASAN --}}
    <div class="activity-summary">

        <div class="activity-summary-card">
            <span class="activity-summary-icon summary-all">▤</span>
            <div>
                <span>Total Aktivitas</span>
                <strong id="activityTotal">0</strong>
            </div>
        </div>

        <div class="activity-summary-card">
            <span class="activity-summary-icon summary-process">↻</span>
            <div>
                <span>Proses Data</span>
                <strong id="activityProcess">0</strong>
            </div>
        </div>

        <div class="activity-summary-card">
            <span class="activity-summary-icon summary-change">✎</span>
            <div>
                <span>Perubahan Data</span>
                <strong id="activityChange">0</strong>
            </div>
        </div>

        <div class="activity-summary-card">
            <span class="activity-summary-icon summary-id">⇄</span>
            <div>
                <span>Perubahan ID</span>
                <strong id="activityId">0</strong>
            </div>
        </div>

    </div>

    {{-- RIWAYAT --}}
    <section class="panel outlet-panel">

        <div class="panel-header outlet-header">
            <div>
                <h3>Daftar Aktivitas</h3>
                <p>Riwayat aktivitas pemrosesan dan perubahan data master berdasarkan aktivitas terbaru.</p>
            </div>
        </div>

        {{-- FILTER --}}
        <div class="activity-filters">

            <div class="activity-filter-group">
                <label for="activity-category">Kategori Aktivitas</label>
                <select id="activity-category">
                    <option value="">Semua Aktivitas</option>
                    <option value="proses">Proses Data</option>
                    <option value="perubahan">Perubahan Data</option>
                    <option value="id">Perubahan ID</option>
                </select>
            </div>

            <div class="activity-filter-group activity-search">
                <label for="activity-search">Cari Aktivitas</label>
                <input
                    type="text"
                    id="activity-search"
                    placeholder="Cari aktivitas, nama file, atau ID..."
                >
            </div>

            <div class="activity-filter-group">
                <label for="activity-date">Tanggal Aktivitas</label>
                <input type="date" id="activity-date">
            </div>

            <button
                type="button"
                class="activity-reset-button"
                id="activityReset"
            >
                Reset Filter
            </button>

        </div>

        
        {{-- TABLE --}}
        <div class="table-responsive">
            <table class="outlet-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Waktu Aktivitas</th>
                        <th>Kategori</th>
                        <th>Jenis Aktivitas</th>
                        <th>Deskripsi</th>
                    </tr>
                </thead>

                <tbody id="activityTableBody">
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 40px;">
                            <strong>Memuat Riwayat Aktivitas</strong>
                            <p style="margin-top: 6px;">
                                Mohon tunggu, sistem sedang mengambil data.
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- FOOTER --}}
        <div class="outlet-table-footer">
            <span id="activityFooterInfo">
                Memuat aktivitas...
            </span>
        </div>
    </section>

</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const categoryFilter = document.getElementById('activity-category');
    const searchInput = document.getElementById('activity-search');
    const dateFilter = document.getElementById('activity-date');
    const tableBody = document.getElementById('activityTableBody');
    const footerInfo = document.getElementById('activityFooterInfo');

    const totalElement = document.getElementById('activityTotal');
    const processElement = document.getElementById('activityProcess');
    const changeElement = document.getElementById('activityChange');
    const idElement = document.getElementById('activityId');

    let activities = [];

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

    function parseDate(value) {
        if (!value) return null;

        // Data service menggunakan format Y-m-d H:i:s dalam WIB.
        const normalized = String(value).replace(' ', 'T');
        const date = new Date(normalized);

        return isNaN(date.getTime()) ? null : date;
    }

    function formatDate(value) {
        const date = parseDate(value);

        if (!date) return '-';

        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        }).format(date).replace(/\./g, ':');
    }

    function getDateOnly(value) {
        if (!value) return '';

        // Format waktu dari service sudah menggunakan WIB.
        return String(value).substring(0, 10);
    }

    async function fetchApi(url) {
        const response = await fetch(url, {
            headers: {
                'Accept': 'application/json'
            }
        });

        let result;

        try {
            result = await response.json();
        } catch {
            throw new Error('Respons server tidak valid.');
        }

        if (!response.ok || result.success === false) {
            throw new Error(
                result.message || `Gagal mengambil data dari ${url}.`
            );
        }

        return result.data;
    }

    function addBatchActivities(batches) {

        (batches || []).forEach(batch => {

            const jenis = String(batch.jenis || 'PROSES').toUpperCase();

            const filename = batch.nama_file || '-';
            const summary = batch.ringkasan || '';

            activities.push({
                waktu: batch.waktu,
                kategori: 'proses',
                aktivitas: jenis === 'INISIALISASI'
                    ? 'Inisialisasi Data Master'
                    : 'Pemrosesan Data Master',
                deskripsi: summary || `File: ${filename}`,
                pencarian: [
                    filename,
                    summary,
                    batch.id,
                    jenis
                ].join(' '),
                urutan: Number(batch.id || 0)
            });
        });
    }

    function addLogActivities(logs) {

        (logs || []).forEach(log => {

            const jenis = String(log.jenis || '').toUpperCase();

            // GANTI ID sudah direpresentasikan oleh riwayat_id.
            // Hindari menampilkan aktivitas yang sama dua kali.
            if (jenis === 'GANTI ID') {
                return;
            }

            const isNewId = jenis === 'ID BARU';

            const kategori = isNewId ? 'id' : 'perubahan';

            const detail = log.detail || '-';
            const outletId = log.id_str_outlet || '';

            activities.push({
                waktu: log.waktu,
                kategori: kategori,
                aktivitas: jenis,
                deskripsi: detail,
                pencarian: [
                    log.nama_file,
                    log.batch_id,
                    jenis,
                    outletId,
                    detail
                ].join(' '),
                urutan: Number(log.id || 0)
            });
        });
    }

    function addIdActivities(idHistory) {

        const grouped = {};

        (idHistory || []).forEach(item => {

            const batchId = String(item.batch_id ?? '');

            const key = batchId || [
                item.nama_file || '',
                item.waktu || ''
            ].join('_');

            if (!grouped[key]) {
                grouped[key] = {
                    waktu: item.waktu,
                    batchId: batchId,
                    namaFile: item.nama_file || '',
                    changes: []
                };
            }

            grouped[key].changes.push(item);
        });

        Object.values(grouped).forEach(group => {

            const changes = group.changes;

            const examples = changes
                .slice(0, 3)
                .map(item => {
                    return `${item.id_lama || '-'} → ${item.id_baru || '-'}`;
                })
                .join(', ');

            let description =
                `${formatNumber(changes.length)} perubahan ID`;

            if (examples) {
                description += `: ${examples}`;
            }

            if (changes.length > 3) {
                description += ', dan lainnya';
            }

            const details = changes.map(item => [
                item.id_lama,
                item.id_baru,
                item.pnamlang_lama,
                item.pnamlang_baru,
                item.kota_lama,
                item.kota_baru,
                item.segmen_lama,
                item.segmen_baru,
                item.sebab,
                item.cust_id
            ].join(' ')).join(' ');

            activities.push({
                waktu: group.waktu,
                kategori: 'id',
                aktivitas: 'Pergantian ID Outlet',
                deskripsi: description,
                pencarian: [
                    group.namaFile,
                    group.batchId,
                    details,
                    group.namaFile
                ].join(' '),
                urutan: Number(group.batchId || 0)
            });
        });
    }

    function updateSummary() {

        const process = activities.filter(item =>
            item.kategori === 'proses'
        ).length;

        const change = activities.filter(item =>
            item.kategori === 'perubahan'
        ).length;

        const id = activities.filter(item =>
            item.kategori === 'id'
        ).length;

        totalElement.textContent = formatNumber(
            process + change + id
        );

        processElement.textContent = formatNumber(process);
        changeElement.textContent = formatNumber(change);
        idElement.textContent = formatNumber(id);
    }

    function renderActivities() {

        const category = categoryFilter.value;
        const keyword = searchInput.value.trim().toLowerCase();
        const selectedDate = dateFilter.value;

        const filtered = activities.filter(item => {

            const matchCategory =
                !category || item.kategori === category;

            const searchableText = [
                item.aktivitas,
                item.deskripsi,
                item.pencarian
            ].join(' ').toLowerCase();

            const matchKeyword =
                !keyword || searchableText.includes(keyword);

            const matchDate =
                !selectedDate ||
                getDateOnly(item.waktu) === selectedDate;

            return matchCategory && matchKeyword && matchDate;
        });

        if (filtered.length === 0) {

            tableBody.innerHTML = `
                <tr>
                    <td colspan="4">
                        <div class="activity-empty">
                            <div class="activity-empty-icon">◷</div>
                            <h3>Tidak Ada Aktivitas Ditemukan</h3>
                            <p>
                                Tidak ada aktivitas yang sesuai dengan
                                kategori, kata kunci, atau tanggal yang dipilih.
                            </p>
                        </div>
                    </td>
                </tr>
            `;

            footerInfo.textContent = 'Menampilkan 0 aktivitas';
            return;
        }

        tableBody.innerHTML = filtered.map(item => {

            const categoryLabel = {
                proses: 'Proses Data',
                perubahan: 'Perubahan Data',
                id: 'Perubahan ID'
            }[item.kategori] || 'Aktivitas';

            return `
                <tr>
                    <td>
                        <span class="activity-time">
                            ${escapeHtml(formatDate(item.waktu))}
                        </span>
                    </td>

                    <td>
                        <span class="activity-category-label">
                            ${escapeHtml(categoryLabel)}
                        </span>
                    </td>

                    <td>
                        <div class="activity-name">
                            ${escapeHtml(item.aktivitas)}
                        </div>
                    </td>

                    <td>
                        <div class="activity-description">
                            ${escapeHtml(item.deskripsi)}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        footerInfo.textContent =
            `Menampilkan ${formatNumber(filtered.length)} dari ${formatNumber(activities.length)} aktivitas`;
    }

    async function loadActivities() {

        tableBody.innerHTML = `
            <tr>
                <td colspan="4">
                    <div class="activity-empty">
                        <h3>Memuat Riwayat Aktivitas</h3>
                        <p>Mohon tunggu sebentar...</p>
                    </div>
                </td>
            </tr>
        `;

        try {

            const [batches, logs, idData] = await Promise.all([
                fetchApi('/api/history/batches'),
                fetchApi('/api/history/logs'),
                fetchApi('/api/history/ids')
            ]);

            activities = [];

            addBatchActivities(
                Array.isArray(batches) ? batches : []
            );

            addLogActivities(
                Array.isArray(logs) ? logs : []
            );

            addIdActivities(
                Array.isArray(idData?.riwayat)
                    ? idData.riwayat
                    : []
            );

            activities.sort((a, b) => {

                const dateA = parseDate(a.waktu)?.getTime() || 0;
                const dateB = parseDate(b.waktu)?.getTime() || 0;

                if (dateA !== dateB) return dateB - dateA;

                return b.urutan - a.urutan;
            });

            updateSummary();
            renderActivities();

        } catch (error) {

            tableBody.innerHTML = `
                <tr>
                    <td colspan="4">
                        <div class="activity-empty">
                            <div class="activity-empty-icon">!</div>
                            <h3>Gagal Memuat Riwayat Aktivitas</h3>
                            <p>${escapeHtml(error.message)}</p>
                        </div>
                    </td>
                </tr>
            `;

            footerInfo.textContent = 'Data aktivitas gagal dimuat.';
        }
    }

    categoryFilter.addEventListener('change', renderActivities);
    searchInput.addEventListener('input', renderActivities);
    dateFilter.addEventListener('change', renderActivities);

    document.getElementById('activityReset')
        .addEventListener('click', function () {

            categoryFilter.value = '';
            searchInput.value = '';
            dateFilter.value = '';

            renderActivities();
        });

    loadActivities();

});
</script>
@endpush
