
import Chart from 'chart.js/auto';

/* =====================================================
   CHART DASHBOARD
===================================================== */

const chartContainer = document.getElementById('segmentCharts');

if (chartContainer) {
    const segmentLabels = JSON.parse(chartContainer.dataset.labels || '[]');
    const segmentTotals = JSON.parse(chartContainer.dataset.totals || '[]');

    const colors = [
        '#3B82F6', '#10B981', '#F59E0B', '#EF4444',
        '#8B5CF6', '#06B6D4', '#EC4899', '#64748B'
    ];

    if (segmentLabels.length && segmentTotals.length) {
        const barCanvas = document.getElementById('segmentBarChart');

        if (barCanvas) {
            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: segmentLabels,
                    datasets: [{
                        label: 'Jumlah Outlet',
                        data: segmentTotals,
                        backgroundColor: colors,
                        borderRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 }
                        }
                    }
                }
            });
        }

        const doughnutCanvas = document.getElementById('segmentDoughnutChart');

        if (doughnutCanvas) {
            new Chart(doughnutCanvas, {
                type: 'doughnut',
                data: {
                    labels: segmentLabels,
                    datasets: [{
                        data: segmentTotals,
                        backgroundColor: colors,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' }
                    }
                }
            });
        }
    }
}


/* =====================================================
   UPLOAD DATA BARU
===================================================== */

const uploadPage = document.getElementById('uploadPage');

if (uploadPage) {
    const fileInput = document.getElementById('excelFile');
    const chooseFileButton = document.getElementById('chooseFileButton');
    const uploadButton = document.getElementById('uploadButton');
    const selectedFileName = document.getElementById('selectedFileName');

    const sheetSection = document.getElementById('sheetSection');
    const sheetSelect = document.getElementById('sheetSelect');
    const previewButton = document.getElementById('previewButton');
    const cleanseButton = document.getElementById('cleanseButton');

    const previewSection = document.getElementById('previewSection');
    const resultSection = document.getElementById('resultSection');

    const uploadAlert = document.getElementById('uploadAlert');
    const uploadLoading = document.getElementById('uploadLoading');

    const searchInput = document.getElementById('cleansingSearch');
    const recordsContainer = document.getElementById('cleansingRecords');
    const groupsContainer = document.getElementById('cleansingGroups');

    let uploadToken = null;
    let selectedFilter = 'all';
    let selectedGroup = null;

    let allRows = [];
    let groupRows = {};
    let groupOrder = [];

    let daftarKota = [];

    const editableFields = [
        'PNAMLANG_AKHIR',
        'KOTA_BARU',
        'SEGMENT_BARU'
    ];

    const columnLabels = {
        BARIS_EXCEL: 'Baris Excel',
        PNAMLANG_AKHIR: 'Nama Outlet',
        KOTA_BARU: 'Kota',
        SEGMENT_BARU: 'Segmen',
        _STATUS_REVIEW: 'Status',
        _PRIORITAS_REVIEW: 'Prioritas',
        _CATATAN_REVIEW: 'Catatan Pemeriksaan'
    };


    /* =====================================================
       ALERT DAN LOADING
    ===================================================== */

    function showAlert(message, type = 'error') {
        uploadAlert.textContent = message;
        uploadAlert.hidden = false;

        if (type === 'success') {
            uploadAlert.style.background = '#F0FDF4';
            uploadAlert.style.borderColor = '#BBF7D0';
            uploadAlert.style.color = '#15803D';
        } else if (type === 'info') {
            uploadAlert.style.background = '#EFF6FF';
            uploadAlert.style.borderColor = '#BFDBFE';
            uploadAlert.style.color = '#1D4ED8';
        } else {
            uploadAlert.style.background = '#FEF2F2';
            uploadAlert.style.borderColor = '#FECACA';
            uploadAlert.style.color = '#B91C1C';
        }
    }

    function clearAlert() {
        uploadAlert.textContent = '';
        uploadAlert.hidden = true;
    }

    function setLoading(
        loading,
        message = 'Sedang memproses data, mohon tunggu...'
    ) {
        uploadLoading.textContent = message;
        uploadLoading.hidden = !loading;

        uploadButton.disabled = loading || !fileInput.files.length;
        previewButton.disabled = loading || !sheetSelect.value;
        cleanseButton.disabled = loading || !sheetSelect.value;
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('id-ID');
    }

    function formatValue(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }

        return String(value);
    }


    /* =====================================================
       API REQUEST
    ===================================================== */

    async function apiRequest(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.headers || {})
            }
        });

        let result;

        try {
            result = await response.json();
        } catch {
            throw new Error('Server mengembalikan respons yang tidak valid.');
        }

        if (!response.ok || result.success === false) {
            let message = result.message || 'Terjadi kesalahan pada server.';

            if (result.error) {
                message += '\nDetail: ' + result.error;
            }

            if (result.errors) {
                message += ' ' + Object.values(result.errors).flat().join(' ');
            }

            throw new Error(message);
        }

        return result;
    }


    /* =====================================================
       MASTER WILAYAH
    ===================================================== */

    async function loadKotaMaster() {
        try {
            const result = await apiRequest('/api/import/wilayah');

            daftarKota = Array.isArray(result.data?.kota)
                ? result.data.kota
                : [];

            const datalist = document.createElement('datalist');
            datalist.id = 'masterWilayahOptions';

            daftarKota.forEach(kota => {
                const option = document.createElement('option');
                option.value = kota;
                datalist.appendChild(option);
            });

            document.getElementById('masterWilayahOptions')?.remove();
            document.body.appendChild(datalist);

            console.log(
                `Master wilayah berhasil dimuat: ${daftarKota.length} kota`
            );

        } catch (error) {
            console.error('Gagal memuat master wilayah:', error);
            showAlert('Daftar master wilayah gagal dimuat: ' + error.message);
        }
    }

    loadKotaMaster();


    /* =====================================================
       TABEL PREVIEW EXCEL
    ===================================================== */

    function renderTable(headElement, bodyElement, headers, rows) {
        headElement.replaceChildren();
        bodyElement.replaceChildren();

        const headerRow = document.createElement('tr');

        headers.forEach(header => {
            const th = document.createElement('th');

            th.textContent =
                columnLabels[header] || header.replaceAll('_', ' ');

            headerRow.appendChild(th);
        });

        headElement.appendChild(headerRow);

        rows.forEach(row => {
            const tr = document.createElement('tr');

            headers.forEach((header, index) => {
                const td = document.createElement('td');

                const value = Array.isArray(row)
                    ? row[index]
                    : row?.[header];

                td.textContent = formatValue(value);
                tr.appendChild(td);
            });

            bodyElement.appendChild(tr);
        });
    }


    /* =====================================================
       MEMUAT HASIL CLEANSING
    ===================================================== */

    async function loadCleansingReview() {
        if (!uploadToken) {
            throw new Error('Token upload tidak ditemukan.');
        }

        const summaryResult = await apiRequest(
            `/api/import/${uploadToken}/result`
        );

        const summary = summaryResult.data;

        document.getElementById('resultTotalRows').textContent =
            formatNumber(summary.total_rows);

        document.getElementById('resultTotalAnomalies').textContent =
            formatNumber(summary.total_anomali);

        document.getElementById('resultTotalAuto').textContent =
            formatNumber(summary.total_otomatis);

        document.getElementById('resultTotalClean').textContent =
            formatNumber(summary.total_bersih);

        const prepareInfo = document.getElementById('prepareInfo');

        if (summary.prepare_info && Object.keys(summary.prepare_info).length) {
            prepareInfo.textContent = JSON.stringify(
                summary.prepare_info,
                null,
                2
            );

            prepareInfo.hidden = false;
        } else {
            prepareInfo.hidden = true;
        }

        const anomalyResult = await apiRequest(
            `/api/import/${uploadToken}/anomalies`
        );

        const data = anomalyResult.data || {};

        groupRows = data.groups || {};

        groupOrder = Array.isArray(data.urutan_grup)
            ? data.urutan_grup
            : Object.keys(groupRows);

        const orderedGroups = [
            ...groupOrder.filter(group => groupRows[group]),
            ...Object.keys(groupRows).filter(
                group => !groupOrder.includes(group)
            )
        ];

        allRows = orderedGroups.flatMap(
            group => groupRows[group] || []
        );

        selectedGroup = null;

        renderCleansingGroups();
        updateFilterCards();
        renderCleansingTable();
    }


    /* =====================================================
       DESKRIPSI KATEGORI
    ===================================================== */

    function getGroupDescription(group) {
        const descriptions = {
            'Kota diubah otomatis':
                'Kota diperbarui secara otomatis berdasarkan informasi wilayah.',

            'Kota diduga salah ketik':
                'Kota terindikasi memiliki kesalahan penulisan.',

            'Alamat tidak sesuai kota':
                'Informasi alamat dan kota perlu diperiksa kesesuaiannya.',

            'CUST_ID kembar di file (isi berbeda)':
                'Terdapat CUST_ID yang sama dengan informasi berbeda.',

            'CUST_ID sudah ada di master dengan kota lain':
                'CUST_ID ditemukan di master dengan informasi kota berbeda.',

            'Kota harus dipilih manual':
                'Kota perlu ditentukan berdasarkan pilihan wilayah resmi.',

            'Riwayat koreksi kota':
                'Data memiliki riwayat perubahan atau koreksi kota.',

            'Segmen tidak sesuai CHANNEL OUTLET':
                'Segmen perlu diperiksa berdasarkan CHANNEL OUTLET.',

            'Nama kosong':
                'Nama outlet belum tersedia dan perlu dilengkapi.',

            'Nama masih kotor':
                'Nama outlet masih memerlukan pembersihan.',

            'Segmen kosong / tidak ada di pedoman':
                'Segmen belum tersedia atau tidak sesuai pedoman.',

            'Kota ditentukan dari alamat':
                'Informasi kota diperoleh berdasarkan alamat outlet.',

            'Kota kosong / bukan nama resmi pedoman':
                'Kota kosong atau belum sesuai nama resmi wilayah.'
        };

        if (group === 'Catatan lain') {
            return 'Data memiliki catatan pemeriksaan lainnya.';
        }

        if (group === 'Kota diubah otomatis (bukti kuat, info saja)') {
            return 'Kota berhasil disesuaikan secara otomatis berdasarkan bukti kuat.';
        }

        if (group === 'Data bersih (tanpa catatan)') {
            return 'Data tidak memiliki catatan masalah dari proses cleansing.';
        }

        return descriptions[group] ||
            'Periksa informasi data pada kategori ini.';
    }


    /* =====================================================
       PRIORITAS KATEGORI
    ===================================================== */

    function getGroupPriority(group, rows) {
        if (group === 'Kota diubah otomatis (bukti kuat, info saja)') {
            return 'automatic';
        }

        if (group === 'Data bersih (tanpa catatan)') {
            return 'clean';
        }

        const highGroups = [
            'Kota diduga salah ketik',
            'Kota diubah otomatis'
        ];

        const mediumGroups = [
            'Alamat tidak sesuai kota',
            'CUST_ID kembar di file (isi berbeda)',
            'CUST_ID sudah ada di master dengan kota lain',
            'Kota harus dipilih manual',
            'Riwayat koreksi kota',
            'Segmen tidak sesuai CHANNEL OUTLET'
        ];

        const lowGroups = [
            'Nama kosong',
            'Nama masih kotor',
            'Segmen kosong / tidak ada di pedoman',
            'Kota ditentukan dari alamat',
            'Kota kosong / bukan nama resmi pedoman'
        ];

        if (highGroups.includes(group)) return 'high';
        if (mediumGroups.includes(group)) return 'medium';
        if (lowGroups.includes(group)) return 'low';

        const priorities = rows.map(row =>
            String(row._PRIORITAS_REVIEW || '').toLowerCase()
        );

        if (priorities.some(value =>
            value.includes('tinggi') || value.includes('high')
        )) {
            return 'high';
        }

        if (priorities.some(value =>
            value.includes('sedang') || value.includes('medium')
        )) {
            return 'medium';
        }

        return 'low';
    }


    /* =====================================================
       KARTU KATEGORI PEMERIKSAAN
    ===================================================== */

    function renderCleansingGroups() {
        if (!groupsContainer) return;

        groupsContainer.replaceChildren();

        const orderedGroups = [
            ...groupOrder.filter(group => groupRows[group]),
            ...Object.keys(groupRows).filter(
                group => !groupOrder.includes(group)
            )
        ];

        if (!orderedGroups.length) {
            const empty = document.createElement('div');

            empty.className = 'cleansing-groups-empty';
            empty.textContent = 'Tidak ada kategori pemeriksaan.';

            groupsContainer.appendChild(empty);
            return;
        }

        const prioritySettings = {
            high: {
                label: 'Prioritas Tinggi',
                icon: '!',
                className: 'priority-high'
            },
            medium: {
                label: 'Prioritas Sedang',
                icon: '⌕',
                className: 'priority-medium'
            },
            low: {
                label: 'Prioritas Rendah',
                icon: '✎',
                className: 'priority-low'
            },
            automatic: {
                label: 'Informasi Otomatis',
                icon: '↻',
                className: 'priority-automatic'
            },
            clean: {
                label: 'Data Bersih',
                icon: '✓',
                className: 'priority-clean'
            }
        };

        orderedGroups.forEach(group => {
            const rows = groupRows[group] || [];
            const priority = getGroupPriority(group, rows);
            const setting = prioritySettings[priority];

            const card = document.createElement('button');

            card.type = 'button';
            card.className = `cleansing-group-card ${setting.className}`;

            if (selectedGroup === group) {
                card.classList.add('active');
            }

            card.setAttribute(
                'aria-pressed',
                selectedGroup === group ? 'true' : 'false'
            );

            /* Bagian atas kartu */
            const top = document.createElement('div');
            top.className = 'cleansing-group-top';

            const icon = document.createElement('span');
            icon.className = 'cleansing-group-icon';
            icon.textContent = setting.icon;

            const status = document.createElement('span');
            status.className = 'cleansing-group-status';
            status.textContent = setting.label;

            top.append(icon, status);

            /* Judul kategori */
            const title = document.createElement('strong');
            title.className = 'cleansing-group-title';
            title.textContent = group;

            /* Deskripsi kategori */
            const description = document.createElement('p');
            description.className = 'cleansing-group-description';
            description.textContent = getGroupDescription(group);

            /* Bagian bawah kartu */
            const footer = document.createElement('div');
            footer.className = 'cleansing-group-footer';

            const count = document.createElement('div');
            count.className = 'cleansing-group-count';

            const number = document.createElement('strong');
            number.textContent = formatNumber(rows.length);

            const unit = document.createElement('span');
            unit.textContent = 'data';

            count.append(number, unit);

            const detail = document.createElement('span');
            detail.className = 'cleansing-group-action';
            detail.textContent = 'Lihat data →';

            footer.append(count, detail);

            card.append(top, title, description, footer);

            card.addEventListener('click', () => {
                selectedGroup = group;
                selectedFilter = 'group';

                updateFilterCards();
                renderCleansingGroups();
                renderCleansingTable();

                document.querySelector('.cleansing-table-section')
                    ?.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
            });

            groupsContainer.appendChild(card);
        });
    }


    /* =====================================================
       FILTER KARTU RINGKASAN
    ===================================================== */

    function updateFilterCards() {
        document.querySelectorAll('.cleansing-stat').forEach(card => {
            card.classList.toggle(
                'active',
                !selectedGroup &&
                card.dataset.filter === selectedFilter
            );
        });

        const titles = {
            all: 'Seluruh Data',
            review: 'Data Perlu Pemeriksaan',
            automatic: 'Informasi Otomatis',
            clean: 'Data Bersih'
        };

        const descriptions = {
            all: 'Menampilkan seluruh data hasil cleansing.',
            review: 'Data yang masih memerlukan pemeriksaan atau koreksi manual.',
            automatic: 'Data yang mengalami perubahan otomatis berdasarkan informasi yang tersedia.',
            clean: 'Data yang tidak memiliki catatan masalah.'
        };

        const titleElement = document.getElementById('cleansingTableTitle');

        const descriptionElement = document.getElementById(
            'cleansingTableDescription'
        );

        if (selectedGroup) {
            titleElement.textContent = selectedGroup;

            descriptionElement.textContent =
                getGroupDescription(selectedGroup);

            return;
        }

        titleElement.textContent =
            titles[selectedFilter] || 'Seluruh Data';

        descriptionElement.textContent =
            descriptions[selectedFilter] || '';
    }

    document.querySelectorAll('.cleansing-stat').forEach(card => {
        card.addEventListener('click', () => {
            selectedGroup = null;
            selectedFilter = card.dataset.filter;

            updateFilterCards();
            renderCleansingGroups();
            renderCleansingTable();
        });
    });


    /* =====================================================
       FILTER DATA DAN PENCARIAN
    ===================================================== */

    function getFilteredRows() {
        let rows;

        if (selectedGroup) {
            rows = groupRows[selectedGroup] || [];
        } else {
            rows = allRows;

            if (selectedFilter === 'review') {
                rows = rows.filter(row =>
                    row._STATUS_REVIEW === 'Perlu diperiksa'
                );
            } else if (selectedFilter === 'automatic') {
                rows = rows.filter(row =>
                    row._STATUS_REVIEW === 'Informasi otomatis'
                );
            } else if (selectedFilter === 'clean') {
                rows = rows.filter(row =>
                    row._STATUS_REVIEW === 'Bersih'
                );
            }
        }

        const keyword = searchInput.value.trim().toLowerCase();

        if (keyword) {
            rows = rows.filter(row =>
                Object.entries(row).some(([key, value]) => {
                    if (key.startsWith('_')) {
                        return false;
                    }

                    return String(value ?? '')
                        .toLowerCase()
                        .includes(keyword);
                })
            );
        }

        return rows;
    }


    /* =====================================================
       RENDER TABEL CLEANSING
    ===================================================== */

    function renderCleansingTable() {
        const rows = getFilteredRows();

        recordsContainer.replaceChildren();

        const totalFiltered = selectedGroup
            ? (groupRows[selectedGroup] || []).length
            : selectedFilter === 'review'
                ? allRows.filter(row =>
                    row._STATUS_REVIEW === 'Perlu diperiksa'
                ).length
                : selectedFilter === 'automatic'
                    ? allRows.filter(row =>
                        row._STATUS_REVIEW === 'Informasi otomatis'
                    ).length
                    : selectedFilter === 'clean'
                        ? allRows.filter(row =>
                            row._STATUS_REVIEW === 'Bersih'
                        ).length
                        : allRows.length;

        document.getElementById('cleansingVisibleCount').textContent =
            `${formatNumber(rows.length)} dari ${formatNumber(totalFiltered)} data ditampilkan`;

        if (!rows.length) {
            const empty = document.createElement('div');

            empty.className = 'cleansing-empty';
            empty.textContent =
                'Tidak ada data yang sesuai dengan filter atau pencarian.';

            recordsContainer.appendChild(empty);
            return;
        }

        const wrapper = document.createElement('div');

        wrapper.className = 'cleansing-spreadsheet-scroll';

        const table = document.createElement('table');

        table.className = 'cleansing-spreadsheet';

        const thead = document.createElement('thead');
        const tbody = document.createElement('tbody');

        const dataHeaders = Object.keys(rows[0]).filter(key =>
            !key.startsWith('_') &&
            key !== 'BARIS_EXCEL'
        );

        const displayHeaders = [
            'BARIS_EXCEL',
            ...dataHeaders,
            '_STATUS_REVIEW',
            '_PRIORITAS_REVIEW',
            '_CATATAN_REVIEW',
            'AKSI'
        ];

        const headerRow = document.createElement('tr');

        displayHeaders.forEach(header => {
            const th = document.createElement('th');

            th.textContent = header === 'AKSI'
                ? 'Aksi'
                : columnLabels[header] || header.replaceAll('_', ' ');

            headerRow.appendChild(th);
        });

        thead.appendChild(headerRow);

        rows.forEach(row => {
            const tr = document.createElement('tr');

            tr.dataset.barisExcel = row.BARIS_EXCEL ?? '';

            displayHeaders.forEach(header => {
                const td = document.createElement('td');

                if (header === 'BARIS_EXCEL') {
                    td.className = 'cleansing-row-number';
                    td.textContent = formatValue(row.BARIS_EXCEL);
                }

                else if (editableFields.includes(header)) {
                    if (header === 'KOTA_BARU') {
                        const select = document.createElement('select');

                        select.className = 'cleansing-cell-input';
                        select.dataset.field = header;
                        select.dataset.originalValue = row[header] ?? '';

                        const currentOption = document.createElement('option');

                        currentOption.value = row[header] ?? '';
                        currentOption.textContent = row[header] || 'Pilih kota';

                        select.appendChild(currentOption);

                        daftarKota.forEach(kota => {
                            const option = document.createElement('option');

                            option.value = kota;
                            option.textContent = kota;

                            select.appendChild(option);
                        });

                        select.value = row[header] ?? '';

                        td.appendChild(select);
                    } else {
                        const input = document.createElement('input');

                        input.type = 'text';
                        input.className = 'cleansing-cell-input';
                        input.value = row[header] ?? '';
                        input.dataset.field = header;
                        input.dataset.originalValue = row[header] ?? '';

                        input.title = 'Klik untuk mengubah nilai';

                        td.appendChild(input);
                    }
                }

                else if (header === '_STATUS_REVIEW') {
                    const badge = document.createElement('span');

                    const status = row[header] || '-';

                    badge.className = 'cleansing-status';

                    if (status === 'Perlu diperiksa') {
                        badge.classList.add('status-review');
                    } else if (status === 'Informasi otomatis') {
                        badge.classList.add('status-automatic');
                    } else {
                        badge.classList.add('status-clean');
                    }

                    badge.textContent = status;
                    td.appendChild(badge);
                }

                else if (header === '_PRIORITAS_REVIEW') {
                    td.textContent = row[header] || '-';
                }

                else if (header === '_CATATAN_REVIEW') {
                    td.className = 'cleansing-note-cell';
                    td.textContent = row[header] || '-';
                }

                else if (header === 'AKSI') {
                    const button = document.createElement('button');

                    button.type = 'button';
                    button.className = 'cleansing-save-button';
                    button.textContent = 'Simpan';

                    button.addEventListener('click', () => {
                        saveCleansingRow(tr, button);
                    });

                    td.appendChild(button);
                }

                else {
                    td.textContent = formatValue(row[header]);
                }

                tr.appendChild(td);
            });

            tbody.appendChild(tr);
        });

        table.append(thead, tbody);
        wrapper.appendChild(table);
        recordsContainer.appendChild(wrapper);
    }


    /* =====================================================
       SIMPAN KOREKSI DATA
    ===================================================== */

    async function saveCleansingRow(rowElement, saveButton) {
        const barisExcel = rowElement.dataset.barisExcel;

        if (!barisExcel) {
            showAlert('Nomor baris Excel tidak ditemukan.');
            return;
        }

        const inputs = rowElement.querySelectorAll('.cleansing-cell-input');
        const changes = {};

        for (const input of inputs) {
            const field = input.dataset.field;
            const currentValue = input.value.trim();
            const originalValue = input.dataset.originalValue ?? '';

            if (field === 'KOTA_BARU' && currentValue !== originalValue) {
                const kotaResmi = daftarKota.find(
                    kota => kota.toLowerCase() === currentValue.toLowerCase()
                );

                if (!kotaResmi) {
                    showAlert(
                        'Kota tidak ditemukan dalam master wilayah. Silakan pilih kota yang tersedia.'
                    );
                    return;
                }

                changes[field] = kotaResmi;
                continue;
            }

            if (currentValue !== originalValue) {
                changes[field] = currentValue;
            }
        }

        if (!Object.keys(changes).length) {
            showAlert('Tidak ada perubahan pada baris ini.', 'info');
            return;
        }

        saveButton.disabled = true;
        saveButton.textContent = 'Menyimpan...';

        try {
            await apiRequest(`/api/import/${uploadToken}/edit`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    baris_excel: Number(barisExcel),
                    ...changes
                })
            });

            showAlert(
                `Koreksi baris ${barisExcel} berhasil disimpan.`,
                'success'
            );

            await loadCleansingReview();

        } catch (error) {
            showAlert(error.message);

            saveButton.disabled = false;
            saveButton.textContent = 'Simpan';
        }
    }


    /* =====================================================
       PENCARIAN
    ===================================================== */

    searchInput.addEventListener('input', () => {
        renderCleansingTable();
    });


    /* =====================================================
       PILIH FILE
    ===================================================== */

    chooseFileButton.addEventListener('click', () => {
        fileInput.click();
    });

    fileInput.addEventListener('change', () => {
        clearAlert();

        const file = fileInput.files[0];

        uploadToken = null;

        allRows = [];
        groupRows = {};
        groupOrder = [];

        selectedFilter = 'all';
        selectedGroup = null;

        sheetSection.hidden = true;
        previewSection.hidden = true;
        resultSection.hidden = true;

        sheetSelect.replaceChildren();
        sheetSelect.add(new Option('Pilih worksheet', ''));

        previewButton.disabled = true;
        cleanseButton.disabled = true;

        if (groupsContainer) {
            groupsContainer.replaceChildren();
        }

        if (!file) {
            selectedFileName.textContent = 'Belum ada file dipilih';
            uploadButton.disabled = true;
            return;
        }

        selectedFileName.textContent = file.name;
        uploadButton.disabled = false;
    });


    /* =====================================================
       UPLOAD EXCEL
    ===================================================== */

    uploadButton.addEventListener('click', async () => {
        const file = fileInput.files[0];

        if (!file) {
            showAlert('Pilih file Excel terlebih dahulu.');
            return;
        }

        if (!file.name.toLowerCase().endsWith('.xlsx')) {
            showAlert('Format file harus .xlsx.');
            return;
        }

        clearAlert();
        setLoading(true, 'Sedang mengunggah file Excel...');

        try {
            const formData = new FormData();

            formData.append('file', file);

            const result = await apiRequest('/api/import/upload', {
                method: 'POST',
                body: formData
            });

            uploadToken = result.data.token;

            sheetSelect.replaceChildren();
            sheetSelect.add(new Option('Pilih worksheet', ''));

            result.data.sheets.forEach(sheet => {
                sheetSelect.add(new Option(sheet, sheet));
            });

            sheetSection.hidden = false;
            previewSection.hidden = true;
            resultSection.hidden = true;

            showAlert(
                'File berhasil diunggah. Silakan pilih worksheet.',
                'info'
            );

        } catch (error) {
            showAlert(error.message);

        } finally {
            setLoading(false);
            uploadButton.disabled = !fileInput.files.length;
        }
    });


    /* =====================================================
       PILIH WORKSHEET
    ===================================================== */

    sheetSelect.addEventListener('change', () => {
        clearAlert();

        previewSection.hidden = true;
        resultSection.hidden = true;

        previewButton.disabled = !sheetSelect.value;
        cleanseButton.disabled = !sheetSelect.value;
    });


    /* =====================================================
       PREVIEW EXCEL
    ===================================================== */

    previewButton.addEventListener('click', async () => {
        if (!uploadToken || !sheetSelect.value) {
            showAlert('Unggah file dan pilih worksheet terlebih dahulu.');
            return;
        }

        clearAlert();
        setLoading(true, 'Sedang membaca preview worksheet...');

        try {
            const result = await apiRequest('/api/import/preview', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    token: uploadToken,
                    sheet: sheetSelect.value
                })
            });

            const data = result.data;

            renderTable(
                document.getElementById('previewTableHead'),
                document.getElementById('previewTableBody'),
                data.header || [],
                data.preview || []
            );

            document.getElementById('previewRowCount').textContent =
                `${formatNumber(data.total_rows)} baris`;

            document.getElementById('previewDescription').textContent =
                `Worksheet: ${sheetSelect.value}`;

            previewSection.hidden = false;
            resultSection.hidden = true;

        } catch (error) {
            showAlert(error.message);

        } finally {
            setLoading(false);
        }
    });


    /* =====================================================
       JALANKAN CLEANSING
    ===================================================== */

    cleanseButton.addEventListener('click', async () => {
        if (!uploadToken || !sheetSelect.value) {
            showAlert('Unggah file dan pilih worksheet terlebih dahulu.');
            return;
        }

        clearAlert();

        const confirmed = window.confirm(
            `Jalankan cleansing untuk worksheet "${sheetSelect.value}"?`
        );

        if (!confirmed) return;

        selectedFilter = 'all';
        selectedGroup = null;
        searchInput.value = '';

        setLoading(true, 'Sedang menjalankan cleansing data...');

        try {
            const result = await apiRequest('/api/import/cleanse', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    token: uploadToken,
                    sheet: sheetSelect.value
                })
            });

            resultSection.hidden = false;
            previewSection.hidden = true;

            await loadCleansingReview();

            showAlert(
                result.message || 'Cleansing berhasil.',
                'success'
            );

            resultSection.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });

        } catch (error) {
            showAlert(error.message);

        } finally {
            setLoading(false);
        }
    });
}
