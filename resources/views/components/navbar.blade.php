
<header class="navbar">
    <div>
        <p class="breadcrumb">Pages / Dashboard</p>
        <h3>Dashboard</h3>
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

                <a href="#" class="logout-link">
                    <span>↪</span>
                    Logout
                </a>
            </div>
        </div>
    </div>
</header>
