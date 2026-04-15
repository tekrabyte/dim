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
if (empty($page)) $page = 'kiosk'; // Default to kiosk for public access

// Login page (admin/staff access)
if ($page === 'login') {
    if (isLoggedIn()) {
        header('Location: ?p=dashboard');
        exit;
    }
    include __DIR__ . '/pages/login.php';
    exit;
}

// Public pages (no auth required): kiosk, dinein, takeaway, customer_login, customer_orders
$publicPages = ['kiosk', 'dinein', 'takeaway', 'customer_login', 'customer_orders', 'login'];
if (!in_array($page, $publicPages)) {
    requireLogin();
}

// Handle dashboard order status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_action'])) {
    requireLogin();
    $orderId = (int)($_POST['order_id'] ?? 0);
    $orderAction = $_POST['order_action'];
    $db = getDB();
    $statusMap = ['process'=>'processing', 'ready'=>'ready', 'complete'=>'completed', 'cancel'=>'canceled'];
    if (isset($statusMap[$orderAction]) && $orderId > 0) {
        $db->prepare("UPDATE pos_orders SET status=? WHERE id=?")->execute([$statusMap[$orderAction], $orderId]);
        // If completing, also update table status
        if ($orderAction === 'complete') {
            $tableId = $db->prepare("SELECT table_id FROM pos_orders WHERE id=?")->fetch()['table_id'] ?? null;
            if ($tableId) $db->prepare("UPDATE `tables` SET status='available' WHERE id=?")->execute([$tableId]);
        }
        flash('Status pesanan diupdate!');
    }
    header('Location: ?p=dashboard'); exit;
}

$validPages = [
    'dashboard', 'transactions', 'outlets', 'payment_methods', 'categories', 'users', 'nota',
    'products', 'inventory', 'category_brand', 'tables', 'customers', 'reports', 'promos', 'settings_app', 'settings',
    'pos', 'kiosk', 'dinein', 'takeaway', 'customer_login', 'customer_orders'
];
if (!in_array($page, $validPages)) {
    $page = 'dashboard';
}

// Admin/Manager-only pages
$adminPages = ['outlets','payment_methods','categories','users','products','inventory','category_brand','tables','customers','reports','promos','settings_app','settings'];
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
