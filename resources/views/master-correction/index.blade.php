
@extends('layouts.app')

@section('title', 'Koreksi Data Master - MDM Automation')

@section('content')

<div class="correction-page">

    <div class="page-heading">
        <div>
            <div class="page-breadcrumb">
                Dashboard <span>/</span> Data Management <span>/</span> Koreksi Data Master
            </div>
            <h1>Koreksi Data Master</h1>
            <p>Cari dan perbaiki informasi data master yang sudah tersimpan di database.</p>
        </div>
    </div>

    <div class="correction-search-panel">
        <div class="correction-section-heading">
            <div>
                <h3>Cari Data Master</h3>
                <p>Masukkan PNAMLANG_AKHIR untuk menemukan data yang ingin diperbaiki.</p>
            </div>
        </div>

        <div class="correction-search-row">
            <div class="correction-search-input">
                <span>⌕</span>
                <input type="text" id="correctionSearch" placeholder="Cari PNAMLANG_AKHIR...">
            </div>

            <button type="button" class="correction-search-button" id="correctionSearchButton">
                Cari Data
            </button>

            <button type="button" class="correction-reset-button" id="correctionResetButton">
                Reset
            </button>
        </div>

        <div class="correction-filter-heading">
            <span>Filter tambahan</span>
            <span class="correction-filter-note">Opsional</span>
        </div>

        <div class="correction-filter-grid">
            <div class="correction-filter-field">
                <label for="filterId">ID_STR_OUTLET</label>
                <input type="text" id="filterId" placeholder="Masukkan ID_STR_OUTLET">
            </div>

            <div class="correction-filter-field">
                <label for="filterKota">KOTA_BARU</label>
                <input type="text" id="filterKota" placeholder="Masukkan KOTA_BARU">
            </div>

            <div class="correction-filter-field">
                <label for="filterSegmen">SEGMENT_BARU</label>
                <input type="text" id="filterSegmen" placeholder="Masukkan SEGMENT_BARU">
            </div>
        </div>
    </div>

    <div class="correction-summary-grid">
        <div class="correction-summary-card">
            <div class="correction-summary-icon total">▤</div>
            <div>
                <span>Total Data Ditemukan</span>
                <strong id="correctionTotal">0</strong>
                <small>Data master sesuai pencarian</small>
            </div>
        </div>

        <div class="correction-summary-card">
            <div class="correction-summary-icon pending">✎</div>
            <div>
                <span>Perubahan Belum Disimpan</span>
                <strong id="correctionPending">0</strong>
                <small>ID_STR_OUTLET yang sedang dikoreksi</small>
            </div>
        </div>
    </div>

    <div class="correction-table-panel">

        <div class="correction-table-header">
            <div>
                <h3>Daftar Data Master</h3>
                <p>Koreksi PNAMLANG_AKHIR, KOTA_BARU, atau SEGMENT_BARU langsung melalui tabel.</p>
            </div>

            <div class="correction-table-actions">
                <span id="correctionResultInfo">Belum ada data ditampilkan</span>

                <button type="button" id="correctionSaveButton" class="correction-save-button" disabled>
                    Simpan Perubahan
                </button>
            </div>
        </div>

        <div id="correctionMessage" class="correction-message" hidden></div>

        <div class="correction-table-wrapper">
            <table class="correction-table">
                <colgroup>
                    <col style="width: 55px;">
                    <col style="width: 170px;">
                    <col style="width: 650px;">
                    <col style="width: 200px;">
                    <col style="width: 200px;">
                    <col style="width: 200px;">
                    <col style="width: 100px;">
                </colgroup>

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>ID_STR_OUTLET</th>
                        <th>PNAMLANG_AKHIR</th>
                        <th>ALAMAT</th>
                        <th>KOTA_BARU</th>
                        <th>SEGMENT_BARU</th>
                        <th>JML_ROW</th>
                    </tr>
                </thead>

                <tbody id="correctionTableBody">
                    <tr>
                        <td colspan="7" class="correction-empty">
                            Gunakan kolom pencarian untuk menampilkan data master.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="correction-table-footer">
            <span id="correctionFooterInfo">Menampilkan 0 data</span>

            <div class="correction-pagination">
                <button type="button" id="correctionPrev" disabled>‹</button>
                <span id="correctionPageInfo">1</span>
                <button type="button" id="correctionNext" disabled>›</button>
            </div>
        </div>

    </div>

    <div class="correction-information">
        <span class="correction-information-icon">ⓘ</span>
        <div>
            <strong>Informasi Koreksi Data</strong>
            <p>
                Perubahan yang disimpan akan diterapkan pada seluruh baris data
                dengan ID_STR_OUTLET yang sama. Kolom ALAMAT hanya ditampilkan
                sebagai informasi dan tidak dapat diubah melalui halaman ini.
                Pastikan informasi yang diperbaiki sudah benar sebelum menyimpan.
            </p>
        </div>
    </div>

</div>

{{-- DAFTAR SARAN AUTOCOMPLETE --}}
<datalist id="cityOptionsList"></datalist>
<datalist id="segmentOptionsList"></datalist>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('correctionSearch');
    const idInput = document.getElementById('filterId');
    const kotaInput = document.getElementById('filterKota');
    const segmenInput = document.getElementById('filterSegmen');

    const tableBody = document.getElementById('correctionTableBody');
    const totalElement = document.getElementById('correctionTotal');
    const pendingElement = document.getElementById('correctionPending');
    const saveButton = document.getElementById('correctionSaveButton');
    const messageElement = document.getElementById('correctionMessage');

    const cityDatalist = document.getElementById('cityOptionsList');
    const segmentDatalist = document.getElementById('segmentOptionsList');

    let rows = [];
    let edits = {};
    let currentPage = 1;
    const perPage = 20;
    let isLoading = false;

    let cityOptions = [];
    let segmentOptions = [];

    // ==========================================
    // HELPER
    // ==========================================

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

    function showMessage(message, type = 'info') {
        messageElement.hidden = false;
        messageElement.className = 'correction-message ' + type;
        messageElement.textContent = message;
    }

    function hideMessage() {
        messageElement.hidden = true;
    }

    function updatePending() {
        const count = Object.keys(edits).length;

        pendingElement.textContent = formatNumber(count);

        saveButton.disabled = count === 0 || isLoading;

        saveButton.textContent = count > 0
            ? `Simpan ${formatNumber(count)} Perubahan`
            : 'Simpan Perubahan';
    }

    function getCurrentValue(row, field) {
        return edits[row.ID_STR_OUTLET]?.[field] ?? row[field] ?? '';
    }

    // ==========================================
    // AUTOCOMPLETE OPTIONS
    // ==========================================

    function normalizeOptions(options) {
        const normalized = options.map(option => {
            if (typeof option === 'object' && option !== null) {
                return String(
                    option.value ?? option.nama ?? option.name ?? ''
                );
            }

            return String(option ?? '');
        }).filter(option => option !== '');

        return [...new Set(normalized)];
    }

    function buildDatalistOptions(options) {
        return normalizeOptions(options).map(option => `
            <option value="${escapeHtml(option)}"></option>
        `).join('');
    }

    // ==========================================
    // LOAD MASTER WILAYAH DAN SEGMENT
    // ==========================================

    async function loadReferenceOptions() {
        try {
            const [cityResponse, segmentResponse] = await Promise.all([
                fetch('/api/references/regions'),
                fetch('/api/references/segments')
            ]);

            const cityResult = await cityResponse.json();
            const segmentResult = await segmentResponse.json();

            if (!cityResponse.ok || !cityResult.success) {
                throw new Error('Gagal mengambil master wilayah.');
            }

            if (!segmentResponse.ok || !segmentResult.success) {
                throw new Error('Gagal mengambil master segment.');
            }

            cityOptions = normalizeOptions(
                cityResult.data.options || []
            );

            // Menggunakan segment resmi dari master database.
            segmentOptions = normalizeOptions(
                segmentResult.data.official || []
            );

            cityDatalist.innerHTML =
                buildDatalistOptions(cityOptions);

            segmentDatalist.innerHTML =
                buildDatalistOptions(segmentOptions);

            return true;

        } catch (error) {
            showMessage(error.message, 'error');
            return false;
        }
    }

    const referenceOptionsPromise = loadReferenceOptions();

    // ==========================================
    // PARAMETER PENCARIAN
    // ==========================================

    function buildSearchParams() {
        const params = new URLSearchParams({
            limit: '300'
        });

        if (searchInput.value.trim()) {
            params.set('nama', searchInput.value.trim());
        }

        if (idInput.value.trim()) {
            params.set('id', idInput.value.trim());
        }

        if (kotaInput.value.trim()) {
            params.set('kota', kotaInput.value.trim());
        }

        if (segmenInput.value.trim()) {
            params.set('segmen', segmenInput.value.trim());
        }

        return params;
    }

    // ==========================================
    // RENDER TABEL
    // ==========================================

    function renderTable() {
        const totalPages = Math.max(1, Math.ceil(rows.length / perPage));

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }

        const start = (currentPage - 1) * perPage;
        const pageRows = rows.slice(start, start + perPage);

        totalElement.textContent = formatNumber(rows.length);

        document.getElementById('correctionResultInfo').textContent =
            `${formatNumber(rows.length)} data ditemukan`;

        document.getElementById('correctionFooterInfo').textContent =
            `Menampilkan ${formatNumber(pageRows.length)} dari ${formatNumber(rows.length)} data`;

        document.getElementById('correctionPageInfo').textContent =
            `${currentPage} / ${totalPages}`;

        document.getElementById('correctionPrev').disabled = currentPage <= 1;
        document.getElementById('correctionNext').disabled = currentPage >= totalPages;

        if (pageRows.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="correction-empty">
                        Tidak ada data master yang ditemukan.
                    </td>
                </tr>
            `;

            updatePending();
            return;
        }

        tableBody.innerHTML = pageRows.map((row, index) => {
            const id = escapeHtml(row.ID_STR_OUTLET);

            return `
                <tr>
                    <td>${start + index + 1}</td>

                    <td>
                        <span class="correction-id">${id}</span>
                    </td>

                    <td>
                        <input
                            class="correction-cell-input"
                            type="text"
                            data-id="${id}"
                            data-field="PNAMLANG_AKHIR"
                            value="${escapeHtml(getCurrentValue(row, 'PNAMLANG_AKHIR'))}"
                        >
                    </td>

                    <td>
                        <div
                            class="correction-address"
                            title="${escapeHtml(row.ALAMAT || '-')}"
                        >${escapeHtml(row.ALAMAT || '-')}</div>
                    </td>

                    <td>
                        <input
                            class="correction-cell-input correction-autocomplete"
                            type="text"
                            list="cityOptionsList"
                            data-id="${id}"
                            data-field="KOTA_BARU"
                            value="${escapeHtml(getCurrentValue(row, 'KOTA_BARU'))}"
                            placeholder="Ketik nama kota..."
                            autocomplete="off"
                        >
                    </td>

                    <td>
                        <input
                            class="correction-cell-input correction-autocomplete"
                            type="text"
                            list="segmentOptionsList"
                            data-id="${id}"
                            data-field="SEGMENT_BARU"
                            value="${escapeHtml(getCurrentValue(row, 'SEGMENT_BARU'))}"
                            placeholder="Ketik segment..."
                            autocomplete="off"
                        >
                    </td>

                    <td class="correction-row-count">
                        ${formatNumber(row.JML_ROW || 1)}
                    </td>
                </tr>
            `;
        }).join('');

        updatePending();
    }

    // ==========================================
    // PENCARIAN DATA
    // ==========================================

    async function searchData() {
        if (isLoading) return;

        const referencesReady = await referenceOptionsPromise;

        if (!referencesReady) {
            showMessage(
                'Master wilayah dan segment belum berhasil dimuat. Silakan muat ulang halaman.',
                'error'
            );
            return;
        }

        if (Object.keys(edits).length > 0) {
            const confirmed = confirm(
                'Masih ada perubahan yang belum disimpan. Jika melanjutkan pencarian, perubahan tersebut akan dibuang. Lanjutkan?'
            );

            if (!confirmed) return;
        }

        const params = buildSearchParams();

        isLoading = true;
        edits = {};
        rows = [];
        currentPage = 1;

        updatePending();
        hideMessage();

        tableBody.innerHTML = `
            <tr>
                <td colspan="7" class="correction-empty">
                    Sedang mengambil data...
                </td>
            </tr>
        `;

        try {
            const response = await fetch(
                `/api/master-outlets/search?${params.toString()}`
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Gagal mengambil data master.');
            }

            rows = result.data || [];
            renderTable();

            if (rows.length === 0) {
                showMessage(
                    'Data master tidak ditemukan. Coba gunakan kata kunci lain.',
                    'info'
                );
            }

        } catch (error) {
            showMessage(error.message, 'error');

            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="correction-empty">
                        Gagal memuat data master.
                    </td>
                </tr>
            `;

        } finally {
            isLoading = false;
            updatePending();
        }
    }

    // ==========================================
    // MENCATAT PERUBAHAN INPUT
    // ==========================================

    function handleCellEdit(event) {
        const input = event.target;

        if (!input.matches('.correction-cell-input')) return;

        const id = input.dataset.id;
        const field = input.dataset.field;

        const row = rows.find(item =>
            String(item.ID_STR_OUTLET) === id
        );

        if (!row) return;

        const originalValue = String(row[field] ?? '');
        const newValue = input.value;

        if (!edits[id]) {
            edits[id] = {};
        }

        if (newValue === originalValue) {
            delete edits[id][field];
        } else {
            edits[id][field] = newValue;
        }

        if (Object.keys(edits[id]).length === 0) {
            delete edits[id];
        }

        updatePending();
    }

    tableBody.addEventListener('input', handleCellEdit);
    tableBody.addEventListener('change', handleCellEdit);

    // ==========================================
    // MUAT ULANG DATA SETELAH DISIMPAN
    // ==========================================

    async function searchDataAfterSave() {
        const params = buildSearchParams();

        const response = await fetch(
            `/api/master-outlets/search?${params.toString()}`
        );

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(
                'Perubahan sudah tersimpan, tetapi data gagal dimuat ulang.'
            );
        }

        rows = result.data || [];
        currentPage = 1;

        renderTable();
    }

    // ==========================================
    // SIMPAN PERUBAHAN
    // ==========================================

    async function saveChanges() {
        if (Object.keys(edits).length === 0 || isLoading) return;

        const payload = {
            edits: edits,
            ganti_id: false
        };

        isLoading = true;
        updatePending();
        hideMessage();

        try {
            const previewResponse = await fetch(
                '/api/master-outlets/corrections/preview',
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                }
            );

            const preview = await previewResponse.json();

            if (!previewResponse.ok || !preview.success) {
                throw new Error(
                    preview.message || 'Gagal memeriksa perubahan.'
                );
            }

            const dataPreview = preview.data || {};
            const masalah = dataPreview.masalah || [];

            if (masalah.length > 0) {
                throw new Error(
                    masalah.map(item =>
                        typeof item === 'string'
                            ? item
                            : JSON.stringify(item)
                    ).join('\n')
                );
            }

            const jumlah = Object.keys(edits).length;

            const confirmed = confirm(
                `Kamu akan menyimpan perubahan untuk ${formatNumber(jumlah)} ID_STR_OUTLET.\n\nPerubahan akan diterapkan pada seluruh baris dengan ID_STR_OUTLET yang sama.\n\nLanjutkan menyimpan?`
            );

            if (!confirmed) return;

            const saveResponse = await fetch(
                '/api/master-outlets/corrections',
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                }
            );

            const result = await saveResponse.json();

            if (!saveResponse.ok || !result.success) {
                throw new Error(
                    result.message || 'Gagal menyimpan perubahan.'
                );
            }

            edits = {};

            showMessage(
                result.message || 'Perubahan berhasil disimpan.',
                'success'
            );

            try {
                await searchDataAfterSave();
            } catch (reloadError) {
                showMessage(
                    'Perubahan berhasil disimpan, tetapi data gagal dimuat ulang. Silakan lakukan pencarian kembali.',
                    'info'
                );
            }

        } catch (error) {
            showMessage(error.message, 'error');

        } finally {
            isLoading = false;
            updatePending();
        }
    }

    // ==========================================
    // TOMBOL PENCARIAN
    // ==========================================

    document.getElementById('correctionSearchButton')
        .addEventListener('click', searchData);

    [
        searchInput,
        idInput,
        kotaInput,
        segmenInput
    ].forEach(input => {
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                searchData();
            }
        });
    });

    // ==========================================
    // RESET
    // ==========================================

    document.getElementById('correctionResetButton')
        .addEventListener('click', function () {

            if (Object.keys(edits).length > 0) {
                const confirmed = confirm(
                    'Perubahan yang belum disimpan akan dibuang. Lanjutkan?'
                );

                if (!confirmed) return;
            }

            searchInput.value = '';
            idInput.value = '';
            kotaInput.value = '';
            segmenInput.value = '';

            edits = {};
            rows = [];
            currentPage = 1;

            renderTable();
            hideMessage();

            tableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="correction-empty">
                        Gunakan kolom pencarian untuk menampilkan data master.
                    </td>
                </tr>
            `;

            document.getElementById('correctionResultInfo').textContent =
                'Belum ada data ditampilkan';

            document.getElementById('correctionFooterInfo').textContent =
                'Menampilkan 0 data';

            document.getElementById('correctionPageInfo').textContent = '1';
        });

    // ==========================================
    // SIMPAN DAN PAGINATION
    // ==========================================

    saveButton.addEventListener('click', saveChanges);

    document.getElementById('correctionPrev')
        .addEventListener('click', function () {
            if (currentPage > 1) {
                currentPage--;
                renderTable();
            }
        });

    document.getElementById('correctionNext')
        .addEventListener('click', function () {
            if (currentPage < Math.ceil(rows.length / perPage)) {
                currentPage++;
                renderTable();
            }
        });

    updatePending();

});
</script>
@endpush
