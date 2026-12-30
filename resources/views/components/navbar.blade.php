
@php
    $currentPath = trim(request()->path(), '/');

    $pageTitles = [
        '' => 'Dashboard',
        'dashboard' => 'Dashboard',
        'master-outlet' => 'Master Outlet',
        'master-outlet-preview' => 'Master Outlet',
        'unggah-data-baru' => 'Unggah Data Baru',
        'koreksi-data-master' => 'Koreksi Data Master',
        'unduh-data' => 'Unduh Data',
        'riwayat-aktivitas' => 'Riwayat Aktivitas',
        'monitoring/riwayat-penyimpanan' => 'Riwayat Penyimpanan',
    ];

    $pageTitle = $pageTitles[$currentPath]
        ?? ucwords(str_replace(['-', '_'], ' ', basename($currentPath)));
@endphp

<header class="navbar">
    <div>
        <p class="breadcrumb">Pages / {{ $pageTitle }}</p>
        <h3>{{ $pageTitle }}</h3>
    </div>

    <div class="navbar-right">
        <span class="date-label">MDM Automation System</span>

        <div class="profile-dropdown">
            <button class="profile-trigger" type="button"
                onclick="document.getElementById('profileMenu').classList.toggle('show')">
                <div class="navbar-avatar">A</div>
                <div class="profile-info">
                    <strong>Administrator</strong>
                    <span>Admin</span>
                </div>
                <span class="profile-arrow">⌄</span>
            </button>

            <div class="profile-menu" id="profileMenu">
                <div class="profile-menu-header">
                    <strong>Administrator</strong>
                    <span>admin@mdm.com</span>
                </div>

                <a href="#">
                    <span>⚙</span>
                    Pengaturan Akun
                </a>

                <div class="profile-menu-divider"></div>

<form action="{{ route('logout') }}" method="POST">
    @csrf
    <button type="submit" class="logout-link">
        <span>↪</span>
        Logout
    </button>
</form>
            </div>
        </div>
    </div>
</header>
