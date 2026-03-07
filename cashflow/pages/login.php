<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { margin:0; padding:0; }
        .login-page { min-height: 100vh; display: flex; }
        @media(max-width:767px){
            .login-left { display: none !important; }
            .login-right { width: 100%; }
        }
    </style>
</head>
<body>
<div class="login-page">
    <!-- Left Branding Panel -->
    <div class="login-left d-none d-md-flex">
        <div class="login-brand">
            <div class="logo-icon">
                <i class="bi bi-graph-up-arrow"></i>
            </div>
            <h1><?= APP_NAME ?></h1>
            <p>Sistem Manajemen Arus Kas<br>untuk Bisnis Dimsum Anda</p>
            <div class="mt-4 d-flex gap-3 justify-content-center flex-wrap">
                <div style="background:rgba(255,255,255,0.1);border-radius:10px;padding:0.75rem 1rem;text-align:center;min-width:100px;">
                    <i class="bi bi-arrow-left-right fs-4 text-white d-block mb-1"></i>
                    <small class="text-white-50">Transaksi</small>
                </div>
                <div style="background:rgba(255,255,255,0.1);border-radius:10px;padding:0.75rem 1rem;text-align:center;min-width:100px;">
                    <i class="bi bi-bar-chart-fill fs-4 text-white d-block mb-1"></i>
                    <small class="text-white-50">Laporan</small>
                </div>
                <div style="background:rgba(255,255,255,0.1);border-radius:10px;padding:0.75rem 1rem;text-align:center;min-width:100px;">
                    <i class="bi bi-receipt fs-4 text-white d-block mb-1"></i>
                    <small class="text-white-50">Nota Digital</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Login Form -->
    <div class="login-right">
        <div class="login-form-wrap">
            <div class="d-md-none text-center mb-4">
                <div style="width:56px;height:56px;background:#B91C1C;border-radius:14px;display:inline-flex;align-items:center;justify-content:center;font-size:1.8rem;color:#fff;">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
                <div class="fw-bold mt-2" style="color:#B91C1C;font-size:1rem;"><?= APP_NAME ?></div>
            </div>

            <h2 class="login-title">Selamat Datang</h2>
            <p class="login-subtitle">Masuk untuk mengelola arus kas bisnis Anda</p>

            <?php if (!empty($loginError)): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2" role="alert" data-testid="login-error">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <?= sanitize($loginError) ?>
            </div>
            <?php endif; ?>

            <form method="POST" action="?p=login" id="loginForm">
                <input type="hidden" name="action" value="login">
                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text border-end-0 bg-white">
                            <i class="bi bi-person text-muted"></i>
                        </span>
                        <input type="text" class="form-control border-start-0 ps-0" id="username" name="username"
                            placeholder="Masukkan username" required autofocus
                            data-testid="login-username-input"
                            value="<?= sanitize($_POST['username'] ?? '') ?>">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text border-end-0 bg-white">
                            <i class="bi bi-lock text-muted"></i>
                        </span>
                        <input type="password" class="form-control border-start-0 ps-0" id="password" name="password"
                            placeholder="Masukkan password" required
                            data-testid="login-password-input">
                        <button type="button" class="input-group-text bg-white border-start-0"
                            onclick="togglePass()" tabindex="-1">
                            <i class="bi bi-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold" data-testid="login-submit-btn">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Masuk
                </button>
            </form>

            <p class="text-center text-muted small mt-4 mb-0">
                <i class="bi bi-shield-lock me-1"></i>
                Default: admin / admin123
            </p>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePass() {
    const p = document.getElementById('password');
    const e = document.getElementById('eyeIcon');
    if (p.type === 'password') {
        p.type = 'text';
        e.classList.replace('bi-eye','bi-eye-slash');
    } else {
        p.type = 'password';
        e.classList.replace('bi-eye-slash','bi-eye');
    }
}
</script>
</body>
</html>
