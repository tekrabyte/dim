<?php
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/?p=login');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!in_array($_SESSION['user_role'], ['owner','admin','manager'])) {
        header('Location: ' . BASE_URL . '/?p=dashboard');
        exit;
    }
}

function requireRole($roles) {
    requireLogin();
    if (!in_array($_SESSION['user_role'], (array)$roles)) {
        header('Location: ' . BASE_URL . '/?p=dashboard');
        exit;
    }
}

function isOwnerOrAdmin() {
    return in_array($_SESSION['user_role'] ?? '', ['owner','admin','manager']);
}

function getCurrentUser() {
    if (!isLoggedIn()) return null;
    return [
        'id'        => $_SESSION['user_id'],
        'username'  => $_SESSION['user_username'],
        'full_name' => $_SESSION['user_fullname'],
        'role'      => $_SESSION['user_role'],
        'outlet_id' => $_SESSION['user_outlet_id'] ?? null,
    ];
}

function getUserOutletId() {
    return $_SESSION['user_outlet_id'] ?? null;
}

function login($username, $password) {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id']        = $user['id'];
        $_SESSION['user_username']  = $user['username'];
        $_SESSION['user_fullname']  = $user['full_name'];
        $_SESSION['user_role']      = $user['role'];
        $_SESSION['user_outlet_id'] = $user['outlet_id'];
        return true;
    }
    return false;
}

function logout() {
    session_destroy();
    header('Location: ' . BASE_URL . '/?p=login');
    exit;
}
