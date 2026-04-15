<?php
$pageTitle = 'Customer Portal';
$db = getDB();

// Handle customer login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'customer_login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    $stmt = $db->prepare("SELECT * FROM customers WHERE email=? AND is_active=1");
    $stmt->execute([$email]);
    $customer = $stmt->fetch();
    
    if ($customer && $customer['password'] && password_verify($password, $customer['password'])) {
        $_SESSION['customer_id'] = $customer['id'];
        $_SESSION['customer_name'] = $customer['name'];
        $_SESSION['customer_email'] = $customer['email'];
        flash('Selamat datang, ' . sanitize($customer['name']) . '!');
        header('Location: ?p=customer_orders');
        exit;
    } else {
        $loginError = 'Email atau password salah!';
    }
}

// Handle customer registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'customer_register') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    
    // Check if email exists
    $check = $db->prepare("SELECT id FROM customers WHERE email=?");
    $check->execute([$email]);
    
    if ($check->fetch()) {
        $regError = 'Email sudah terdaftar!';
    } elseif (strlen($password) < 6) {
        $regError = 'Password minimal 6 karakter!';
    } else {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO customers (name, email, password, phone, address) VALUES (?,?,?,?,?)")
           ->execute([$name, $email, $hashedPassword, $phone, $address]);
        
        $_SESSION['customer_id'] = $db->lastInsertId();
        $_SESSION['customer_name'] = $name;
        $_SESSION['customer_email'] = $email;
        
        flash('Akun berhasil dibuat! Selamat datang, ' . sanitize($name) . '!');
        header('Location: ?p=customer_orders');
        exit;
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_email']);
    header('Location: ?p=customer_login');
    exit;
}

// Redirect if already logged in
if (isset($_SESSION['customer_id'])) {
    header('Location: ?p=customer_orders');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Login - Qyudimsum</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Plus Jakarta Sans', sans-serif; box-sizing: border-box; }
        body { background: linear-gradient(135deg, #B91C1C, #7F1D1D); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem; }
        .login-card { background: #fff; border-radius: 20px; padding: 2.5rem; max-width: 440px; width: 100%; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
        .login-card h2 { font-weight: 800; color: #B91C1C; margin-bottom: .5rem; }
        .form-control { border-radius: 10px; padding: .75rem 1rem; border: 1.5px solid #e0e0e0; }
        .form-control:focus { border-color: #B91C1C; box-shadow: 0 0 0 0.2rem rgba(185,28,28,.15); }
        .btn-danger { border-radius: 10px; padding: .75rem; font-weight: 700; }
        .nav-tabs .nav-link { border-radius: 10px 10px 0 0; font-weight: 600; }
        .nav-tabs .nav-link.active { background: #B91C1C; color: #fff; border-color: #B91C1C; }
    </style>
</head>
<body>
<div class="login-card">
    <div class="text-center mb-4">
        <i class="bi bi-shop text-danger" style="font-size: 3rem;"></i>
        <h2 class="mt-2">Customer Portal</h2>
        <p class="text-muted small">Login atau daftar untuk tracking pesanan</p>
    </div>
    
    <ul class="nav nav-tabs mb-3" id="authTabs" role="tablist">
        <li class="nav-item flex-fill" role="presentation">
            <button class="nav-link active w-100" id="login-tab" data-bs-toggle="tab" data-bs-target="#login" type="button">Login</button>
        </li>
        <li class="nav-item flex-fill" role="presentation">
            <button class="nav-link w-100" id="register-tab" data-bs-toggle="tab" data-bs-target="#register" type="button">Daftar</button>
        </li>
    </ul>
    
    <div class="tab-content" id="authTabsContent">
        <!-- Login Tab -->
        <div class="tab-pane fade show active" id="login" role="tabpanel">
            <?php if (isset($loginError)): ?>
            <div class="alert alert-danger"><?= $loginError ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="action" value="customer_login">
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" required placeholder="email@example.com">
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required placeholder="Password Anda">
                </div>
                <button type="submit" class="btn btn-danger w-100"><i class="bi bi-box-arrow-in-right me-2"></i>Masuk</button>
            </form>
        </div>
        
        <!-- Register Tab -->
        <div class="tab-pane fade" id="register" role="tabpanel">
            <?php if (isset($regError)): ?>
            <div class="alert alert-danger"><?= $regError ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="action" value="customer_register">
                <div class="mb-2">
                    <label class="form-label small">Nama Lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required placeholder="John Doe">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" required placeholder="email@example.com">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Password <span class="text-danger">*</span></label>
                    <input type="password" name="password" class="form-control" required placeholder="Min. 6 karakter">
                </div>
                <div class="mb-2">
                    <label class="form-label small">No. HP <span class="text-danger">*</span></label>
                    <input type="tel" name="phone" class="form-control" required placeholder="08123456789">
                </div>
                <div class="mb-3">
                    <label class="form-label small">Alamat <span class="text-danger">*</span></label>
                    <textarea name="address" class="form-control" rows="2" required placeholder="Alamat lengkap..."></textarea>
                </div>
                <button type="submit" class="btn btn-danger w-100"><i class="bi bi-person-plus me-2"></i>Daftar</button>
            </form>
        </div>
    </div>
    
    <div class="text-center mt-3">
        <a href="?p=takeaway" class="btn btn-link text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Kembali ke Takeaway</a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php exit; ?>
