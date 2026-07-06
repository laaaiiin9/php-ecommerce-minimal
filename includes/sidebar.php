<?php
require_once 'session.php';
define("BASE_URL", "");
?>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <span class="logo-icon"><i class="bi bi-shop"></i></span>
        <div>
            <div class="logo-text">RMS</div>
            <div class="brand-sub">Admin Panel</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <a href="<?= BASE_URL ?>/dashboard.php" class="nav-link-side active"><i class="bi bi-grid-1x2"></i> Dashboard</a>
        <a href="<?= BASE_URL ?>/products/index.php" class="nav-link-side"><i class="bi bi-box-seam"></i> Products</a>
        <a href="<?= BASE_URL ?>/inventory/index.php" class="nav-link-side"><i class="bi bi-clipboard-data"></i> Inventory</a>
        <a href="#" class="nav-link-side"><i class="bi bi-receipt"></i> Orders</a>
        <a href="#" class="nav-link-side"><i class="bi bi-cart4"></i> POS</a>

        <!--
        <div class="sidebar-section-label">Catalog</div>
        <a href="#" class="nav-link-side" data-bs-toggle="collapse" data-bs-target="#menuProducts" aria-expanded="true">
            <i class="bi bi-box-seam"></i> Products <i class="bi bi-chevron-down chevron"></i>
        </a>
        <ul class="nav-submenu collapse show" id="menuProducts">
            <li><a href="#" class="nav-link-sub active">All Products</a></li>
            <li><a href="#" class="nav-link-sub">Add Product</a></li>
            <li><a href="#" class="nav-link-sub">Categories</a></li>
            <li><a href="#" class="nav-link-sub">Brands</a></li>
        </ul>

        <div class="sidebar-section-label">Operations</div>
        <a href="#" class="nav-link-side"><i class="bi bi-receipt"></i> Orders</a>
        <a href="#" class="nav-link-side"><i class="bi bi-people"></i> Customers</a>

        <a href="#" class="nav-link-side" data-bs-toggle="collapse" data-bs-target="#menuInventory"
            aria-expanded="false">
            <i class="bi bi-clipboard-data"></i> Inventory <i class="bi bi-chevron-down chevron"></i>
        </a>
        <ul class="nav-submenu collapse" id="menuInventory">
            <li><a href="#" class="nav-link-sub">Stock Levels</a></li>
            <li><a href="#" class="nav-link-sub">Inventory Adjustment</a></li>
            <li><a href="#" class="nav-link-sub">Stock Transfers</a></li>
        </ul>

        <a href="#" class="nav-link-side"><i class="bi bi-person-badge"></i> Employees</a>

        <div class="sidebar-section-label">Insights</div>
        <a href="#" class="nav-link-side"><i class="bi bi-bar-chart"></i> Sales Reports</a>
        <a href="#" class="nav-link-side"><i class="bi bi-shield-check"></i> Warranty Claims</a>
        -->

        <div class="sidebar-section-label">System</div>
        <a href="#" class="nav-link-side"><i class="bi bi-gear"></i> Settings</a>
        <a href="#" class="nav-link-side"><i class="bi bi-person-circle"></i> Users</a>
        <a href="<?= BASE_URL ?>/logout.php" class="nav-link-side"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </nav>

    <div class="sidebar-user">
        <img src="https://i.pravatar.cc/72?img=12" alt="Admin avatar">
        <div>
            <div class="user-name"><?= htmlspecialchars($_SESSION['user']['first_name']) ?></div>
            <div class="user-role"><span class="status-dot"></span>Online</div>
        </div>
    </div>
</aside>