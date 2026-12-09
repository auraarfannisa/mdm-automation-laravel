
@extends('layouts.app')

@section('title', 'Unggah Data Baru - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Data Management <span>/</span> Unggah Data Baru
        </div>
        <h1>Unggah Data Baru</h1>
        <p>Unggah dan rapikan data outlet baru sebelum dicocokkan dengan data master.</p>
    </div>
</div>

<div class="upload-page" id="uploadPage">

    {{-- TAHAP 1: UPLOAD FILE --}}
    <div class="upload-panel">
        <div class="upload-section-heading">
            <div>
                <span class="upload-step">TAHAP 1</span>
                <h2>Unggah File Excel</h2>
                <p>Pilih file Excel yang berisi data outlet baru.</p>
            </div>
        </div>

        <div class="upload-dropzone" id="uploadDropzone">
            <div class="upload-icon">↑</div>
            <h3>Pilih file Excel untuk diunggah</h3>
            <p>Format file .xlsx dengan ukuran maksimal 50 MB</p>

            <input type="file" id="excelFile" accept=".xlsx" hidden>

            <button type="button" class="btn-secondary" id="chooseFileButton">
                Pilih File
            </button>

            <div class="upload-file-name" id="selectedFileName">
                Belum ada file dipilih
            </div>
        </div>

        <div class="upload-actions">
            <button type="button" class="btn-primary" id="uploadButton" disabled>
                Unggah File
            </button>
        </div>
    </div>

    {{-- TAHAP 2: PILIH WORKSHEET --}}
    <div class="upload-panel" id="sheetSection" hidden>
        <div class="upload-section-heading">
            <div>
                <span class="upload-step">PILIH DATA</span>
                <h2>Pilih Worksheet</h2>
                <p>Pilih worksheet yang akan diproses.</p>
            </div>
        </div>

        <div class="upload-form-group">
            <label for="sheetSelect">Worksheet Excel</label>
            <select id="sheetSelect">
                <option value="">Pilih worksheet</option>
            </select>
        </div>

        <div class="upload-actions">
            <button type="button" class="btn-secondary" id="previewButton" disabled>
                Lihat Preview
            </button>

            <button type="button" class="btn-primary" id="cleanseButton" disabled>
                Jalankan Cleansing
            </button>
        </div>
    </div>

    {{-- PREVIEW EXCEL --}}
    <div class="upload-panel" id="previewSection" hidden>
        <div class="upload-section-heading">
            <div>
                <span class="upload-step">PREVIEW</span>
                <h2>Preview Data Excel</h2>
                <p id="previewDescription">Periksa struktur data sebelum cleansing.</p>
            </div>

            <span class="preview-badge" id="previewRowCount">0 baris</span>
        </div>

        <div class="table-responsive">
            <table class="outlet-table upload-preview-table">
                <thead id="previewTableHead"></thead>
                <tbody id="previewTableBody"></tbody>
            </table>
        </div>

        <p class="upload-note">
            Preview menampilkan maksimal 10 baris pertama dari worksheet.
        </p>
    </div>

    {{-- HASIL CLEANSING --}}
    <div class="upload-panel" id="resultSection" hidden>

        <div class="upload-section-heading">
            <div>
                <span class="upload-step">HASIL CLEANSING</span>
                <h2>Pemeriksaan Hasil Cleansing</h2>
                <p>
                    Periksa seluruh data hasil cleansing. Kamu dapat mengubah
                    Nama Outlet, Kota, dan Segmen langsung melalui tabel.
                </p>
            </div>

            <span class="upload-status-success">Cleansing Selesai</span>
        </div>

        {{-- RINGKASAN HASIL --}}
        <div class="upload-result-stats cleansing-summary">

            <button type="button"
                class="upload-result-card cleansing-stat active"
                data-filter="all">
                <span>Total Data</span>
                <strong id="resultTotalRows">0</strong>
                <small>Seluruh data</small>
            </button>

            <button type="button"
                class="upload-result-card cleansing-stat"
                data-filter="review">
                <span>Perlu Pemeriksaan</span>
                <strong id="resultTotalAnomalies">0</strong>
                <small>Perlu ditinjau</small>
            </button>

            <button type="button"
                class="upload-result-card cleansing-stat"
                data-filter="automatic">
                <span>Informasi Otomatis</span>
                <strong id="resultTotalAuto">0</strong>
                <small>Perubahan otomatis</small>
            </button>

            <button type="button"
                class="upload-result-card cleansing-stat"
                data-filter="clean">
                <span>Data Bersih</span>
                <strong id="resultTotalClean">0</strong>
                <small>Tidak ada catatan</small>
            </button>

        </div>

        {{-- INFORMASI PERSIAPAN --}}
        <div id="prepareInfo" class="upload-prepare-info" hidden></div>

        {{-- KATEGORI PEMERIKSAAN --}}
        <div class="cleansing-groups-section">

            <div class="cleansing-groups-heading">
                <div>
                    <h3>Kategori Pemeriksaan</h3>
                    <p>
                        Pilih kategori untuk melihat data yang perlu diperiksa,
                        informasi otomatis, maupun data bersih.
                    </p>
                </div>
            </div>

            {{-- Kartu kategori dibuat otomatis oleh JavaScript --}}
            <div id="cleansingGroups" class="cleansing-groups"></div>

        </div>

        {{-- TABEL DATA CLEANSING --}}
        <div class="cleansing-table-section">

            <div class="cleansing-table-heading">
                <div>
                    <span class="upload-step">RINCIAN DATA</span>
                    <h3 id="cleansingTableTitle">Seluruh Data</h3>
                    <p id="cleansingTableDescription">
                        Periksa dan koreksi data hasil cleansing.
                    </p>
                </div>

                <div class="cleansing-table-tools">
                    <input
                        type="search"
                        id="cleansingSearch"
                        placeholder="Cari nama outlet, kota, segmen..."
                        autocomplete="off"
                    >
                </div>
            </div>

            <div class="cleansing-table-meta">
                <span id="cleansingVisibleCount">0 data ditampilkan</span>
                <span>Geser tabel ke samping untuk melihat seluruh kolom</span>
            </div>

            <div id="cleansingRecords" class="cleansing-table-wrapper">
                <p>Data cleansing akan ditampilkan di sini.</p>
            </div>

        </div>

        {{-- LANJUT KE MATCHING --}}
        <div class="upload-actions cleansing-next-action">
            <button type="button" class="btn-primary" id="continueToMatchingButton">
                Lanjut: Cocokkan dengan Master
            </button>
        </div>

    </div>

    {{-- ALERT --}}
    <div class="upload-alert" id="uploadAlert" role="alert" hidden></div>

    {{-- LOADING --}}
    <div class="upload-loading" id="uploadLoading" hidden>
        Sedang memproses data, mohon tunggu...
    </div>

</div>

@endsection
