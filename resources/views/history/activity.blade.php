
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
            <p>Pantau seluruh aktivitas pengelolaan data yang dilakukan dalam sistem.</p>
        </div>
    </div>

    {{-- INFORMASI --}}
    <div class="activity-intro">
        <div class="activity-intro-icon">◷</div>
        <div>
            <h3>Catatan Aktivitas Sistem</h3>
            <p>
                Halaman ini menyimpan catatan proses pengolahan data,
                perubahan informasi master, perubahan ID, dan aktivitas unduhan.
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
            <span class="activity-summary-icon summary-download">↓</span>
            <div>
                <span>Unduhan</span>
                <strong id="activityDownload">0</strong>
            </div>
        </div>

    </div>

    {{-- RIWAYAT --}}
    <div class="activity-panel">

        <div class="activity-panel-heading">
            <div>
                <h2>Daftar Aktivitas</h2>
                <p>Temukan aktivitas berdasarkan kategori atau kata kunci.</p>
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
                    <option value="unduhan">Unduhan</option>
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

        {{-- TABEL --}}
        <div class="activity-table-wrapper">
            <table class="activity-table">
                <thead>
                    <tr>
                        <th>WAKTU</th>
                        <th>AKTIVITAS</th>
                        <th>DESKRIPSI</th>
                        <th>PENGGUNA</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody id="activityTableBody">
                    <tr>
                        <td colspan="5">
                            <div class="activity-empty">
                                <div class="activity-empty-icon">◷</div>
                                <h3>Memuat Riwayat Aktivitas</h3>
                                <p>Mohon tunggu, sistem sedang mengambil data.</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- FOOTER --}}
        <div class="activity-table-footer">
            <span id="activityFooterInfo">Memuat aktivitas...</span>
        </div>

    </div>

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
    const downloadElement = document.getElementById('activityDownload');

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

    function formatDate(value) {
        if (!value) return '-';

        const text = String(value);
        const parts = text.split(' ');

        if (parts.length < 2) return text;

        return `${parts[0]} ${parts[1]}`;
    }

    function getDateOnly(value) {
        if (!value) return '';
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

    function addBatchActivities(batches, logs) {

        const logCounts = {};

        // Hitung detail log untuk setiap batch.
        (logs || []).forEach(log => {
            const batchId = String(log.batch_id ?? '');

            if (!batchId) return;

            logCounts[batchId] = (logCounts[batchId] || 0) + 1;
        });

        (batches || []).forEach(batch => {

            const jenis = String(batch.jenis || '').toUpperCase();

            const isCorrection = jenis === 'KOREKSI';

            const batchId = String(batch.id ?? '');

            const filename = batch.nama_file || '-';
            const summary = batch.ringkasan || '';

            let description = '';

            if (summary) {
                description = summary;
            } else {
                description = `File: ${filename}`;
            }

            if (logCounts[batchId]) {
                description +=
                    ` • ${formatNumber(logCounts[batchId])} detail perubahan`;
            }

            activities.push({
                waktu: batch.waktu,
                kategori: isCorrection ? 'perubahan' : 'proses',
                aktivitas: isCorrection
                    ? 'Koreksi Data Master'
                    : 'Penyimpanan Data',
                deskripsi: description,
                pencarian: [
                    filename,
                    summary,
                    batchId,
                    jenis
                ].join(' '),
                pengguna: '—',
                status: 'Berhasil',
                urutan: Number(batch.id || 0)
            });
        });
    }

    function addIdActivities(idHistory) {

        const grouped = {};

        (idHistory || []).forEach(item => {

            const batchId = String(item.batch_id ?? '');

            // Kelompokkan perubahan ID berdasarkan batch.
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
            const firstChange = changes[0];

            const examples = changes
                .slice(0, 3)
                .map(item => {
                    return `${item.id_lama || '-'} → ${item.id_baru || '-'}`;
                })
                .join(', ');

            let description =
                `${formatNumber(changes.length)} perubahan ID`;

            if (examples) {
                description += ` (${examples})`;
            }

            if (changes.length > 3) {
                description += ', dan lainnya';
            }

            if (group.namaFile) {
                description += ` • File: ${group.namaFile}`;
            }

            activities.push({
                waktu: group.waktu,
                kategori: 'id',
                aktivitas: 'Perubahan ID',
                deskripsi: description,
                pencarian: [
                    group.namaFile,
                    group.batchId,
                    ...changes.map(item => [
                        item.id_lama,
                        item.id_baru,
                        item.pnamlang_lama,
                        item.pnamlang_baru
                    ].join(' '))
                ].join(' '),
                pengguna: '—',
                status: 'Berhasil',
                urutan: Number(group.batchId || 0)
            });
        });
    }

    function updateSummary() {

        const total = activities.length;

        const process = activities.filter(item =>
            item.kategori === 'proses'
        ).length;

        const change = activities.filter(item =>
            item.kategori === 'perubahan' ||
            item.kategori === 'id'
        ).length;

        // Belum ada endpoint pencatatan unduhan.
        const download = activities.filter(item =>
            item.kategori === 'unduhan'
        ).length;

        totalElement.textContent = formatNumber(total);
        processElement.textContent = formatNumber(process);
        changeElement.textContent = formatNumber(change);
        downloadElement.textContent = formatNumber(download);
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
                item.pencarian,
                item.pengguna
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
                    <td colspan="5">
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
                id: 'Perubahan ID',
                unduhan: 'Unduhan'
            }[item.kategori] || 'Aktivitas';

            return `
                <tr>
                    <td>
                        <span class="activity-time">
                            ${escapeHtml(formatDate(item.waktu))}
                        </span>
                    </td>

                    <td>
                        <div class="activity-name">
                            ${escapeHtml(item.aktivitas)}
                        </div>
                        <small>${escapeHtml(categoryLabel)}</small>
                    </td>

                    <td>
                        <div class="activity-description">
                            ${escapeHtml(item.deskripsi)}
                        </div>
                    </td>

                    <td>${escapeHtml(item.pengguna)}</td>

                    <td>
                        <span class="activity-status">
                            ${escapeHtml(item.status)}
                        </span>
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
                <td colspan="5">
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
                fetchApi('/api/history/logs').catch(() => []),
                fetchApi('/api/history/ids')
            ]);

            activities = [];

            addBatchActivities(
                Array.isArray(batches) ? batches : [],
                Array.isArray(logs) ? logs : []
            );

            addIdActivities(
                Array.isArray(idData?.riwayat)
                    ? idData.riwayat
                    : []
            );

            // Aktivitas terbaru ditampilkan di bagian atas.
            activities.sort((a, b) => {
                const dateA = new Date(a.waktu || 0).getTime();
                const dateB = new Date(b.waktu || 0).getTime();

                if (dateA !== dateB) return dateB - dateA;

                return b.urutan - a.urutan;
            });

            updateSummary();
            renderActivities();

        } catch (error) {

            tableBody.innerHTML = `
                <tr>
                    <td colspan="5">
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
