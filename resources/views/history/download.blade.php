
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
            <p>Unduh data master outlet dan arsip hasil cleansing yang telah tersimpan.</p>
        </div>
    </div>

    {{-- INFORMASI --}}
    <div class="download-intro">
        <div class="download-intro-icon">↓</div>
        <div>
            <h3>Pusat Unduhan Data</h3>
            <p>
                Tersedia data master outlet terbaru dan riwayat hasil cleansing
                yang telah berhasil disimpan ke database master.
            </p>
        </div>
    </div>

    {{-- PILIHAN UNDUHAN --}}
    <div class="download-section-heading">
        <div>
            <h2>Data yang Tersedia</h2>
            <p>Pilih data dan format file yang ingin kamu unduh.</p>
        </div>
    </div>

    <div class="download-grid">

        {{-- KARTU 1: MASTER OUTLET --}}
        <div class="download-card">

            <div class="download-card-top">
                <div class="download-icon download-icon-blue">
                    <span>▤</span>
                </div>
                <span class="download-number">01</span>
            </div>

            <div class="download-card-content">
                <h3>Data Master Outlet</h3>
                <p>
                    Unduh seluruh data outlet yang tersimpan
                    di database master MDM Automation.
                </p>
            </div>

            <div class="download-card-info">
                <div>
                    <span class="info-label">Cakupan Data</span>
                    <strong>Seluruh data master outlet</strong>
                </div>

                <div>
                    <span class="info-label">Format Tersedia</span>
                    <strong>Excel (.xlsx) dan CSV (.csv)</strong>
                </div>
            </div>

            <div class="download-card-footer">
                <span class="download-status status-blue">
                    Data Master
                </span>

                <div class="download-format-actions">
                    <a
                        href="{{ url('/api/export/master-outlets?format=xlsx') }}"
                        class="download-format-link"
                    >
                        ↓ Excel
                    </a>

                    <a
                        href="{{ url('/api/export/master-outlets?format=csv') }}"
                        class="download-format-link"
                    >
                        ↓ CSV
                    </a>
                </div>
            </div>

        </div>

        {{-- KARTU 2: RIWAYAT CLEANSING --}}
        <div class="download-card cleansing-history-card">

            <div class="download-card-top">
                <div class="download-icon download-icon-purple">
                    <span>▧</span>
                </div>
                <span class="download-number">02</span>
            </div>

            <div class="download-card-content">
                <h3>Riwayat Hasil Cleansing</h3>
                <p>
                    Lihat dan unduh hasil cleansing dari proses sebelumnya
                    yang sudah berhasil disimpan ke master.
                </p>
            </div>

            <div class="history-summary">
                <div>
                    <span class="info-label">Total Arsip Tersimpan</span>
                    <strong id="cleansing-history-count">Memuat...</strong>
                </div>
                <span class="history-storage-label">
                    <span class="storage-dot"></span>
                    Tersimpan di Database
                </span>
            </div>

            <div class="history-list-header">
                <strong>Daftar Riwayat</strong>
                <button type="button" id="refresh-cleansing-history">
                    ↻ Muat Ulang
                </button>
            </div>

            <div id="cleansing-history-list" class="cleansing-history-list">
                <div class="history-message">
                    Memuat riwayat hasil cleansing...
                </div>
            </div>

        </div>

    </div>

    {{-- CATATAN --}}
    <div class="download-note">
        <div class="download-note-icon">i</div>
        <div>
            <h4>Informasi Unduhan</h4>
            <p>
                Arsip hasil cleansing hanya dibuat setelah proses penyimpanan
                ke master berhasil. Arsip tersimpan di database sehingga tetap
                tersedia meskipun draft proses cleansing sudah dihapus.
            </p>
        </div>
    </div>

</div>

<style>
.download-page {
    width: 100%;
}

.download-intro {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    padding: 22px 24px;
    margin-bottom: 30px;
    background: #eff6ff;
    border: 1px solid #dbeafe;
    border-radius: 14px;
}

.download-intro-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border-radius: 11px;
    background: #dbeafe;
    color: #2563eb;
    font-size: 25px;
    font-weight: 700;
}

.download-intro h3 {
    margin: 0 0 5px;
    color: #1e3a8a;
    font-size: 16px;
    font-weight: 700;
}

.download-intro p {
    margin: 0;
    color: #475569;
    font-size: 13px;
    line-height: 1.6;
}

.download-section-heading {
    margin-bottom: 18px;
}

.download-section-heading h2 {
    margin: 0 0 5px;
    color: #0f172a;
    font-size: 19px;
    font-weight: 700;
}

.download-section-heading p {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

.download-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    align-items: start;
}

.download-card {
    min-width: 0;
    padding: 23px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, 0.035);
}

.download-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 21px;
}

.download-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    border-radius: 12px;
    font-size: 23px;
    font-weight: 700;
}

.download-icon-blue {
    background: #eff6ff;
    color: #2563eb;
}

.download-icon-purple {
    background: #f5f3ff;
    color: #7c3aed;
}

.download-number {
    color: #cbd5e1;
    font-size: 14px;
    font-weight: 700;
}

.download-card-content h3 {
    margin: 0 0 8px;
    color: #0f172a;
    font-size: 17px;
    font-weight: 700;
}

.download-card-content p {
    min-height: 42px;
    margin: 0;
    color: #64748b;
    font-size: 13px;
    line-height: 1.65;
}

.download-card-info {
    display: grid;
    gap: 15px;
    margin-top: 23px;
    padding: 17px;
    background: #f8fafc;
    border: 1px solid #f1f5f9;
    border-radius: 11px;
}

.download-card-info > div,
.history-summary > div {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.info-label {
    color: #94a3b8;
    font-size: 11px;
    font-weight: 600;
}

.download-card-info strong,
.history-summary strong {
    color: #334155;
    font-size: 13px;
    font-weight: 600;
}

.download-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 20px;
}

.download-status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.status-blue {
    color: #2563eb;
    background: #eff6ff;
}

.download-format-actions {
    display: flex;
    gap: 8px;
}

.download-format-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 9px 13px;
    border: 1px solid #dbeafe;
    border-radius: 8px;
    background: #eff6ff;
    color: #2563eb;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
    transition: 0.2s;
}

.download-format-link:hover {
    background: #2563eb;
    border-color: #2563eb;
    color: #fff;
}

/* RIWAYAT CLEANSING */

.history-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 23px;
    padding: 16px;
    background: #faf5ff;
    border: 1px solid #ede9fe;
    border-radius: 11px;
}

.history-summary strong {
    color: #6d28d9;
    font-size: 17px;
}

.history-storage-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #64748b;
    font-size: 10px;
    font-weight: 600;
}

.storage-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #16a34a;
}

.history-list-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 22px;
    margin-bottom: 12px;
}

.history-list-header strong {
    color: #334155;
    font-size: 13px;
}

.history-list-header button {
    padding: 6px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 7px;
    background: #fff;
    color: #64748b;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
}

.history-list-header button:hover {
    background: #f8fafc;
    color: #2563eb;
}

.cleansing-history-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.history-item {
    padding: 15px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
}

.history-item-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}

.history-file-name {
    min-width: 0;
    color: #334155;
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.history-date {
    margin-top: 5px;
    color: #94a3b8;
    font-size: 11px;
}

.history-row-count {
    flex-shrink: 0;
    padding: 5px 8px;
    border-radius: 7px;
    background: #f1f5f9;
    color: #475569;
    font-size: 10px;
    font-weight: 600;
}

.history-item-actions {
    display: flex;
    gap: 8px;
    margin-top: 13px;
}

.history-item-actions a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 11px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 600;
}

.history-download-excel {
    background: #eff6ff;
    color: #2563eb;
}

.history-download-csv {
    background: #f0fdf4;
    color: #15803d;
}

.history-item-actions a:hover {
    filter: brightness(0.96);
}

.history-message {
    padding: 22px 15px;
    border: 1px dashed #cbd5e1;
    border-radius: 10px;
    color: #94a3b8;
    text-align: center;
    font-size: 12px;
    line-height: 1.6;
}

.history-error {
    color: #dc2626;
    background: #fef2f2;
    border-color: #fecaca;
}

.download-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-top: 25px;
    padding: 17px 19px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #f8fafc;
}

.download-note-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 23px;
    height: 23px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #e2e8f0;
    color: #475569;
    font-size: 12px;
    font-weight: 700;
}

.download-note h4 {
    margin: 0 0 5px;
    color: #334155;
    font-size: 12px;
    font-weight: 700;
}

.download-note p {
    margin: 0;
    color: #64748b;
    font-size: 12px;
    line-height: 1.6;
}

@media (max-width: 900px) {
    .download-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 520px) {
    .download-card {
        padding: 17px;
    }

    .history-summary {
        align-items: flex-start;
        flex-direction: column;
    }

    .history-item-top {
        flex-direction: column;
    }

    .download-card-footer {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const historyList = document.getElementById('cleansing-history-list');
    const historyCount = document.getElementById('cleansing-history-count');
    const refreshButton = document.getElementById('refresh-cleansing-history');

    const historyUrl = "{{ url('/api/export/cleansing/history') }}";
    const downloadBaseUrl = "{{ url('/api/export/cleansing') }}";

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

    function formatDate(value) {
        if (!value) return '-';

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return new Intl.DateTimeFormat('id-ID', {
            day: '2-digit',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'Asia/Jakarta'
        }).format(date) + ' WIB';
    }

    function showMessage(message, isError = false) {
        historyList.innerHTML = `
            <div class="history-message ${isError ? 'history-error' : ''}">
                ${escapeHtml(message)}
            </div>
        `;
    }

    async function loadCleansingHistory() {
        historyCount.textContent = 'Memuat...';
        refreshButton.disabled = true;
        showMessage('Memuat riwayat hasil cleansing...');

        try {
            const response = await fetch(historyUrl, {
                headers: {
                    'Accept': 'application/json'
                }
            });

            const result = await response.json();

            if (!response.ok || result.success === false) {
                throw new Error(result.message || 'Gagal mengambil riwayat cleansing.');
            }

            let records = Array.isArray(result)
                ? result
                : (Array.isArray(result.data)
                    ? result.data
                    : (Array.isArray(result.history) ? result.history : []));

            historyCount.textContent = records.length + ' Arsip';

            if (records.length === 0) {
                showMessage('Belum ada arsip hasil cleansing. Arsip akan muncul setelah proses cleansing berhasil disimpan ke master.');
                return;
            }

            historyList.innerHTML = records.map(function (item) {
                const id = encodeURIComponent(item.id);
                const fileName = escapeHtml(item.nama_file || 'Hasil Cleansing');
                const date = escapeHtml(formatDate(item.waktu));
                const totalRows = Number(item.total_rows || 0).toLocaleString('id-ID');

                return `
                    <div class="history-item">
                        <div class="history-item-top">
                            <div>
                                <div class="history-file-name">${fileName}</div>
                                <div class="history-date">${date}</div>
                            </div>

                            <span class="history-row-count">
                                ${totalRows} Baris
                            </span>
                        </div>

                        <div class="history-item-actions">
                            <a
                                href="${downloadBaseUrl}/${id}/download?format=xlsx"
                                class="history-download-excel"
                            >
                                ↓ Excel
                            </a>

                            <a
                                href="${downloadBaseUrl}/${id}/download?format=csv"
                                class="history-download-csv"
                            >
                                ↓ CSV
                            </a>
                        </div>
                    </div>
                `;
            }).join('');

        } catch (error) {
            historyCount.textContent = '-';
            showMessage(
                error.message || 'Tidak dapat memuat riwayat. Silakan coba lagi.',
                true
            );
        } finally {
            refreshButton.disabled = false;
        }
    }

    refreshButton.addEventListener('click', loadCleansingHistory);

    loadCleansingHistory();
});
</script>

@endsection
