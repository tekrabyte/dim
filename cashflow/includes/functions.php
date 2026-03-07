<?php
function formatRupiah($amount) {
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function formatDate($date) {
    if (empty($date)) return '-';
    return date('d/m/Y', strtotime($date));
}

function formatDateTime($datetime) {
    if (empty($datetime)) return '-';
    return date('d/m/Y H:i', strtotime($datetime));
}

function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getOutlets() {
    $db = getDB();
    return $db->query("SELECT * FROM outlets WHERE is_active=1 ORDER BY name")->fetchAll();
}

function getPaymentMethods() {
    $db = getDB();
    return $db->query("SELECT * FROM payment_methods WHERE is_enabled=1 ORDER BY name")->fetchAll();
}

function getCategories($type = null) {
    $db = getDB();
    if ($type) {
        $stmt = $db->prepare("SELECT * FROM categories WHERE type=? ORDER BY is_default DESC, name");
        $stmt->execute([$type]);
    } else {
        $stmt = $db->query("SELECT * FROM categories ORDER BY type, is_default DESC, name");
    }
    return $stmt->fetchAll();
}

function getDateRange($filter) {
    $today = date('Y-m-d');
    switch ($filter) {
        case 'daily':
            return [$today, $today];
        case 'weekly':
            return [date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week'))];
        case 'monthly':
        default:
            return [date('Y-m-01'), date('Y-m-t')];
    }
}

function flash($message, $type = 'success') {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function uploadImage($file) {
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) return null;
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($file['type'], $allowedTypes)) return null;
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid('img_') . '.' . $ext;
    $dest = UPLOAD_DIR . $filename;
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return UPLOAD_URL . $filename;
    }
    return null;
}
