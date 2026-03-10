<?php 
$currentPage = $_GET['p'] ?? 'dashboard'; 
$userRole = $_SESSION['user_role'] ?? 'user';
$isAdmin = in_array($userRole, ['owner','admin','manager']);
?>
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
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>

        <?php if ($isAdmin): ?>
        <div class="nav-section-label mt-3">Master Data</div>
        <a href="?p=outlets" class="nav-item <?= $currentPage === 'outlets' ? 'active' : '' ?>" data-testid="nav-outlets">
            <i class="bi bi-shop"></i>
            <span>Outlets</span>
        </a>
        <a href="?p=products" class="nav-item <?= $currentPage === 'products' ? 'active' : '' ?>" data-testid="nav-products">
            <i class="bi bi-box-seam"></i>
            <span>Products</span>
        </a>
        <a href="?p=users" class="nav-item <?= $currentPage === 'users' ? 'active' : '' ?>" data-testid="nav-staff">
            <i class="bi bi-people"></i>
            <span>Staff</span>
        </a>
        <a href="?p=inventory" class="nav-item <?= $currentPage === 'inventory' ? 'active' : '' ?>" data-testid="nav-inventory">
            <i class="bi bi-boxes"></i>
            <span>Inventory</span>
        </a>
        <a href="?p=category_brand" class="nav-item <?= $currentPage === 'category_brand' ? 'active' : '' ?>" data-testid="nav-category-brand">
            <i class="bi bi-tags"></i>
            <span>Kategori & Brand</span>
        </a>
        <a href="?p=payment_methods" class="nav-item <?= $currentPage === 'payment_methods' ? 'active' : '' ?>" data-testid="nav-payment-methods">
            <i class="bi bi-credit-card"></i>
            <span>Payments</span>
        </a>

        <div class="nav-section-label mt-3">Keuangan</div>
        <a href="?p=transactions" class="nav-item <?= $currentPage === 'transactions' ? 'active' : '' ?>" data-testid="nav-transactions">
            <i class="bi bi-currency-dollar"></i>
            <span>Cashflow</span>
        </a>

        <div class="nav-section-label mt-3">Operasional</div>
        <a href="?p=tables" class="nav-item <?= $currentPage === 'tables' ? 'active' : '' ?>" data-testid="nav-tables">
            <i class="bi bi-layout-wtf"></i>
            <span>Table Management</span>
        </a>
        <a href="?p=customers" class="nav-item <?= $currentPage === 'customers' ? 'active' : '' ?>" data-testid="nav-customers">
            <i class="bi bi-person-check"></i>
            <span>Customers</span>
        </a>
        <a href="?p=reports" class="nav-item <?= $currentPage === 'reports' ? 'active' : '' ?>" data-testid="nav-reports">
            <i class="bi bi-file-earmark-text"></i>
            <span>Reports</span>
        </a>
        <a href="?p=promos" class="nav-item <?= $currentPage === 'promos' ? 'active' : '' ?>" data-testid="nav-promos">
            <i class="bi bi-megaphone"></i>
            <span>Promos</span>
        </a>
        <a href="?p=settings_app" class="nav-item <?= $currentPage === 'settings_app' ? 'active' : '' ?>" data-testid="nav-settings">
            <i class="bi bi-gear"></i>
            <span>Settings</span>
        </a>
        <?php endif; ?>

        <div class="nav-section-label mt-3">Penjualan</div>
        <a href="?p=pos" class="nav-item <?= $currentPage === 'pos' ? 'active' : '' ?>" data-testid="nav-pos">
            <i class="bi bi-cart3"></i>
            <span>POS</span>
        </a>
        <?php if ($isAdmin): ?>
        <a href="?p=kiosk" class="nav-item <?= $currentPage === 'kiosk' ? 'active' : '' ?>" data-testid="nav-kiosk">
            <i class="bi bi-display"></i>
            <span>Kiosk</span>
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
            <h1 class="page-title"><?= isset($pageTitle) ? sanitize($pageTitle) : 'Dashboard' ?></h1>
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
