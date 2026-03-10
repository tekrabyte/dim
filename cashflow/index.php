<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Handle logout
if (isset($_GET['p']) && $_GET['p'] === 'logout') {
    logout();
}

// Handle API requests
if (isset($_GET['api'])) {
    $apiRoute = $_GET['api'];
    $apiFile  = __DIR__ . '/api/' . preg_replace('/[^a-z_]/', '', $apiRoute) . '.php';
    if (file_exists($apiFile)) {
        include $apiFile;
    } else {
        jsonResponse(['error' => 'API not found'], 404);
    }
    exit;
}

// Handle static file requests (images/css/js)
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($requestUri !== '/' && $requestUri !== '/index.php') {
    $filePath = __DIR__ . $requestUri;
    if (is_file($filePath)) {
        return false; // PHP built-in server handles this
    }
}

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if (login($username, $password)) {
        flash('Selamat datang, ' . sanitize($_SESSION['user_fullname']) . '!');
        header('Location: ?p=dashboard');
        exit;
    } else {
        $loginError = 'Username atau password salah!';
    }
}

$page = preg_replace('/[^a-z_]/', '', $_GET['p'] ?? '');
if (empty($page)) $page = isLoggedIn() ? 'dashboard' : 'login';

// Login page (no auth required)
if ($page === 'login') {
    if (isLoggedIn()) {
        header('Location: ?p=dashboard');
        exit;
    }
    include __DIR__ . '/pages/login.php';
    exit;
}

// All other pages require login
requireLogin();

$validPages = [
    'dashboard', 'transactions', 'outlets', 'payment_methods', 'categories', 'users', 'nota',
    'products', 'inventory', 'category_brand', 'tables', 'customers', 'reports', 'promos', 'settings_app',
    'pos', 'kiosk'
];
if (!in_array($page, $validPages)) {
    $page = 'dashboard';
}

// Admin/Manager-only pages
$adminPages = ['outlets','payment_methods','categories','users','products','inventory','category_brand','tables','customers','reports','promos','settings_app'];
if (in_array($page, $adminPages)) {
    requireAdmin();
}

// POS: kasir sees own outlet, owner/admin/manager sees all
// Kiosk: public-facing but requires login context

$pageFile = __DIR__ . '/pages/' . $page . '.php';
if (file_exists($pageFile)) {
    include $pageFile;
} else {
    include __DIR__ . '/pages/dashboard.php';
}
