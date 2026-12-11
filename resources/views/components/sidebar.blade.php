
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

        <a href="/"
           class="menu-item {{ request()->is('/') ? 'active' : '' }}">
            <span class="menu-icon">▦</span>
            <span>Dashboard</span>
        </a>

        <a href="/master-outlet-preview"
           class="menu-item {{ request()->is('master-outlet-preview') ? 'active' : '' }}">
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
            {{ request()->is('unduh-data*') || request()->is('monitoring/riwayat-penyimpanan*') || request()->is('riwayat-aktivitas*') ? 'open' : '' }}>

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

                <a href="{{ route('monitoring.riwayat-penyimpanan') }}"
                class="submenu-item {{ request()->is('monitoring/riwayat-penyimpanan*') ? 'active' : '' }}">
                    Riwayat Penyimpanan
                </a>

                <a href="{{ route('history.activity') }}"
                class="submenu-item {{ request()->is('riwayat-aktivitas*') ? 'active' : '' }}">
                    Riwayat Aktivitas
                </a>
            </div>
        </details>

        {{-- SYSTEM --}}
        <p class="menu-heading">SYSTEM</p>

        <details class="menu-group">

            <summary class="menu-item">
                <span class="menu-icon">⚙</span>
                <span class="menu-title">Pengaturan</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">
                <a href="{{ route('history.download') }}"
                class="submenu-item {{ request()->is('unduh-data*') ? 'active' : '' }}">
                    Unduh Data
                </a>

                <a href="{{ route('monitoring.riwayat-penyimpanan') }}"
                class="submenu-item {{ request()->is('monitoring/riwayat-penyimpanan*') ? 'active' : '' }}">
                    Riwayat Penyimpanan
                </a>

                <a href="{{ route('history.activity') }}"
                class="submenu-item {{ request()->is('riwayat-aktivitas*') ? 'active' : '' }}">
                    Riwayat Aktivitas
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
