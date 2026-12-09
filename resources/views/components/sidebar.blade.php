
<aside class="sidebar">

    {{-- LOGO --}}
    <div class="sidebar-brand">
        <div class="brand-icon">M</div>
        <div>
            <h2>MDM Automation</h2>
            <span>Master Data Management</span>
        </div>
    </div>

    <nav class="sidebar-menu">

        {{-- MAIN MENU --}}
        <p class="menu-heading">MAIN MENU</p>

        <a href="{{ url('/') }}"
           class="menu-item {{ request()->url() === url('/') ? 'active' : '' }}">
            <span class="menu-icon">▦</span>
            <span>Dashboard</span>
        </a>

        <a href="/master-outlet-preview"
           class="menu-item {{ request()->is('master-outlet-preview*') ? 'active' : '' }}">
            <span class="menu-icon">▣</span>
            <span>Master Outlet</span>
        </a>


        {{-- DATA MANAGEMENT --}}
        <p class="menu-heading">DATA MANAGEMENT</p>

        <details class="menu-group"
            {{ request()->is('unggah-data-baru*') || request()->is('koreksi-data-master*') ? 'open' : '' }}>

            <summary class="menu-item">
                <span class="menu-icon">▤</span>
                <span class="menu-title">Data Management</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">

                <a href="/unggah-data-baru"
                   class="submenu-item {{ request()->is('unggah-data-baru*') ? 'active' : '' }}">
                    Unggah Data Baru
                </a>

                <a href="/koreksi-data-master"
                   class="submenu-item {{ request()->is('koreksi-data-master*') ? 'active' : '' }}">
                    Koreksi Data Master
                </a>

            </div>
        </details>

        {{-- MONITORING --}}
        <p class="menu-heading">MONITORING</p>

        <details class="menu-group"
            {{ request()->is('monitoring/*') ||
               request()->is('export/*') ||
               request()->is('unduh-data*') ||
               request()->is('riwayat-aktivitas*') ? 'open' : '' }}>

            <summary class="menu-item">
                <span class="menu-icon">◷</span>
                <span class="menu-title">Riwayat & Unduh</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">

                {{-- RIWAYAT MONITORING --}}
                <a href="/monitoring/riwayat-penyimpanan"
                   class="submenu-item {{ request()->is('monitoring/riwayat-penyimpanan*') ? 'active' : '' }}">
                    Riwayat Penyimpanan
                </a>

                <a href="/monitoring/riwayat-perubahan"
                   class="submenu-item {{ request()->is('monitoring/riwayat-perubahan*') ? 'active' : '' }}">
                    Riwayat Perubahan per Outlet
                </a>

                <a href="/monitoring/riwayat-ganti-id"
                   class="submenu-item {{ request()->is('monitoring/riwayat-ganti-id*') ? 'active' : '' }}">
                    Riwayat Ganti ID
                </a>

                <a href="/monitoring/riwayat-koreksi-kota"
                   class="submenu-item {{ request()->is('monitoring/riwayat-koreksi-kota*') ? 'active' : '' }}">
                    Riwayat Koreksi Kota
                </a>

                {{-- RIWAYAT & UNDUHAN DARI FRONTEND --}}
                <a href="{{ route('history.download') }}"
                   class="submenu-item {{ request()->is('unduh-data*') ? 'active' : '' }}">
                    Unduh Data
                </a>

                <a href="{{ route('history.activity') }}"
                   class="submenu-item {{ request()->is('riwayat-aktivitas*') ? 'active' : '' }}">
                    Riwayat Aktivitas
                </a>

                {{-- EXPORT --}}
                <a href="/export/master"
                   class="submenu-item {{ request()->is('export/master*') ? 'active' : '' }}">
                    Unduh Master
                </a>

                <a href="/export/outlet-ber-id-baru"
                   class="submenu-item {{ request()->is('export/outlet-ber-id-baru*') ? 'active' : '' }}">
                    Unduh Outlet Ber-ID Baru
                </a>

            </div>
        </details>

        {{-- MONITORING --}}
        <p class="menu-heading">MONITORING</p>

        <details class="menu-group"
            {{ request()->is('unduh-data*') || request()->is('riwayat-aktivitas*') ? 'open' : '' }}>

            <summary class="menu-item">
                <span class="menu-icon">◷</span>
                <span class="menu-title">Riwayat & Unduh</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">
                <a href="{{ route('history.download') }}"
                class="submenu-item {{ request()->is('unduh-data*') ? 'active' : '' }}">
                    Unduh Data
                </a>

                <a href="{{ route('history.activity') }}"
                class="submenu-item {{ request()->is('riwayat-aktivitas*') ? 'active' : '' }}">
                    Riwayat Aktivitas
                </a>
            </div>
        </details>

            <div class="submenu">

                {{-- RIWAYAT --}}
                <a href="/monitoring/riwayat-penyimpanan"
                   class="submenu-item {{ request()->is('monitoring/riwayat-penyimpanan*') ? 'active' : '' }}">
                    Riwayat Penyimpanan
                </a>

                <a href="/monitoring/riwayat-perubahan"
                   class="submenu-item {{ request()->is('monitoring/riwayat-perubahan*') ? 'active' : '' }}">
                    Riwayat Perubahan per Outlet
                </a>

                <a href="/monitoring/riwayat-ganti-id"
                   class="submenu-item {{ request()->is('monitoring/riwayat-ganti-id*') ? 'active' : '' }}">
                    Riwayat Ganti ID
                </a>

                <a href="/monitoring/riwayat-koreksi-kota"
                   class="submenu-item {{ request()->is('monitoring/riwayat-koreksi-kota*') ? 'active' : '' }}">
                    Riwayat Koreksi Kota
                </a>

                {{-- UNDUH --}}
                <a href="/export/master"
                   class="submenu-item {{ request()->is('export/master*') ? 'active' : '' }}">
                    Unduh Master
                </a>

                <a href="/export/outlet-ber-id-baru"
                   class="submenu-item {{ request()->is('export/outlet-ber-id-baru*') ? 'active' : '' }}">
                    Unduh Outlet Ber-ID Baru
                </a>

            </div>
        </details>

        {{-- SYSTEM --}}
        <p class="menu-heading">SYSTEM</p>

        <details class="menu-group"
            {{ request()->is('pengaturan/*') ? 'open' : '' }}>

            <summary class="menu-item">
                <span class="menu-icon">⚙</span>
                <span class="menu-title">Pengaturan</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">

                <a href="/pengaturan/pedoman-penamaan-id"
                   class="submenu-item {{ request()->is('pengaturan/pedoman-penamaan-id*') ? 'active' : '' }}">
                    Pedoman Penamaan ID
                </a>

                <a href="/pengaturan/daftar-wilayah"
                   class="submenu-item {{ request()->is('pengaturan/daftar-wilayah*') ? 'active' : '' }}">
                    Daftar Wilayah
                </a>

                <a href="/pengaturan/pedoman-segmentasi"
                   class="submenu-item {{ request()->is('pengaturan/pedoman-segmentasi*') ? 'active' : '' }}">
                    Pedoman Segmentasi
                </a>

            </div>
        </details>

    </nav>


    {{-- ADMINISTRATOR --}}
    <div class="sidebar-footer">
        <div class="profile-avatar">A</div>
        <div>
            <strong>Administrator</strong>
            <span>Admin MDM</span>
        </div>
    </div>

</aside>
