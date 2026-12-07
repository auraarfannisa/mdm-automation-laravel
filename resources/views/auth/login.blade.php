
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - MDM Automation</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-body">

    <div class="login-container">
        <div class="login-card">

            <div class="login-brand">
                <div class="login-logo">M</div>
                <h2>MDM Automation</h2>
                <p>Master Data Management System</p>
            </div>

            <div class="login-heading">
                <h1>Welcome Back!</h1>
                <p>Silakan masuk menggunakan akun Anda.</p>
            </div>

            <form>
                <div class="login-form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Masukkan username"
                    >
                </div>

                <div class="login-form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Masukkan password"
                    >
                </div>

                <button type="button" class="login-button">
                    Login
                </button>
            </form>

            <div class="login-footer">
                <span>Silakan hubungi Administrator jika mengalami kendala akses.</span>
            </div>

        </div>

        <div class="login-copyright">
            © 2026 MDM Automation. All rights reserved.
        </div>
    </div>

</body>
</html>
