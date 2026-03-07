<?php $currentPage = $_GET['p'] ?? 'dashboard'; ?>
<!-- Sidebar Overlay (mobile) -->
<div class="sidebar-overlay d-lg-none" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="brand">
            <div class="brand-icon">
                <i class="bi bi-graph-up-arrow"></i>
            </div>
            <div class="brand-text">
                <span class="brand-name">Cashflow</span>
                <span class="brand-sub">Qyudimsum</span>
            </div>
        </div>
        <button class="btn-close-sidebar d-lg-none" onclick="toggleSidebar()">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div class="sidebar-user">
        <div class="user-avatar">
            <i class="bi bi-person-fill"></i>
        </div>
        <div class="user-info">
            <span class="user-name"><?= sanitize($_SESSION['user_fullname'] ?? 'User') ?></span>
            <span class="user-role"><?= ucfirst($_SESSION['user_role'] ?? 'user') ?></span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Menu Utama</div>
        <a href="?p=dashboard" class="nav-item <?= $currentPage === 'dashboard' ? 'active' : '' ?>" data-testid="nav-dashboard">
            <i class="bi bi-speedometer2"></i>
            <span>Dasbor</span>
        </a>
        <a href="?p=transactions" class="nav-item <?= $currentPage === 'transactions' ? 'active' : '' ?>" data-testid="nav-transactions">
            <i class="bi bi-arrow-left-right"></i>
            <span>Transaksi</span>
        </a>

        <div class="nav-section-label mt-3">Master Data</div>
        <a href="?p=outlets" class="nav-item <?= $currentPage === 'outlets' ? 'active' : '' ?>" data-testid="nav-outlets">
            <i class="bi bi-shop"></i>
            <span>Outlet</span>
        </a>
        <a href="?p=payment_methods" class="nav-item <?= $currentPage === 'payment_methods' ? 'active' : '' ?>" data-testid="nav-payment-methods">
            <i class="bi bi-credit-card-2-front"></i>
            <span>Metode Pembayaran</span>
        </a>
        <a href="?p=categories" class="nav-item <?= $currentPage === 'categories' ? 'active' : '' ?>" data-testid="nav-categories">
            <i class="bi bi-tags"></i>
            <span>Kategori</span>
        </a>

        <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
        <div class="nav-section-label mt-3">Administrasi</div>
        <a href="?p=users" class="nav-item <?= $currentPage === 'users' ? 'active' : '' ?>" data-testid="nav-users">
            <i class="bi bi-people"></i>
            <span>Pengguna</span>
        </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="?p=logout" class="nav-item logout-btn" data-testid="nav-logout" onclick="return confirm('Yakin ingin keluar?')">
            <i class="bi bi-box-arrow-left"></i>
            <span>Keluar</span>
        </a>
    </div>
</aside>

<!-- Main Content Wrapper -->
<div class="main-wrapper">
    <!-- Top Navbar -->
    <nav class="top-navbar">
        <button class="btn-toggle-sidebar d-lg-none" onclick="toggleSidebar()" data-testid="btn-toggle-sidebar">
            <i class="bi bi-list"></i>
        </button>
        <div class="navbar-title">
            <h1 class="page-title"><?= isset($pageTitle) ? sanitize($pageTitle) : 'Dasbor' ?></h1>
        </div>
        <div class="navbar-actions">
            <span class="d-none d-sm-inline text-muted small"><?= date('d F Y') ?></span>
        </div>
    </nav>

    <!-- Flash Message -->
    <?php $flash = getFlash(); if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show mx-4 mt-3" role="alert">
        <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-triangle' ?>-fill me-2"></i>
        <?= sanitize($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Page Content -->
    <main class="page-content">
