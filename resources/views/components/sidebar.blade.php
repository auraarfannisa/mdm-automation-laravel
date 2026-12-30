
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

        {{-- SYSTEM: PEDOMAN --}}
        <p class="menu-heading">SYSTEM</p>

        <details class="menu-group"
            {{ request()->is('pedoman-penggunaan*') ? 'open' : '' }}>

            <summary class="menu-item">
                <span class="menu-icon">📖</span>
                <span class="menu-title">Pedoman Penggunaan</span>
                <span class="menu-arrow">⌄</span>
            </summary>

            <div class="submenu">
                <a href="{{ route('guide.usage') }}"
                   class="submenu-item {{ request()->is('pedoman-penggunaan*') ? 'active' : '' }}">
                    Panduan Aplikasi
                </a>
            </div>
        </details>

        {{-- SYSTEM: ADMIN ONLY --}}
        @auth
            @if(auth()->user()->role === 'Admin')
                <a href="{{ route('users.index') }}"
                   class="menu-item {{ request()->is('manajemen-pengguna*') ? 'active' : '' }}">
                    <span class="menu-icon">⚙</span>
                    <span>Manajemen Pengguna</span>
                </a>
            @endif
        @endauth

    </nav>

    {{-- USER PROFILE --}}
    <div class="sidebar-footer">
        <div class="profile-avatar">
            {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
        </div>

        <div>
            <strong>{{ auth()->user()->name ?? 'Pengguna' }}</strong>
            <span>{{ auth()->user()->role ?? 'User' }} MDM</span>
        </div>
    </div>

</aside>
