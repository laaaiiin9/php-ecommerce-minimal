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
        <a href="<?= BASE_URL ?>/dashboard.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="#" class="nav-link-side" data-bs-toggle="collapse" data-bs-target="#menuProducts" aria-expanded="false">
            <i class="bi bi-box-seam"></i> Products <i class="bi bi-chevron-down chevron"></i>
        </a>
        <ul class="nav-submenu collapse" id="menuProducts">
            <li><a href="<?= BASE_URL ?>/products/index.php"
                    class="nav-link-sub <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/products/index.php' ? 'active' : '' ?>">Products</a>
            </li>
            <li><a href="<?= BASE_URL ?>/categories/index.php"
                    class="nav-link-sub <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/categories/index.php' ? 'active' : '' ?>">Categories</a>
            </li>
            <li><a href="<?= BASE_URL ?>/brands/index.php"
                    class="nav-link-sub <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/brands/index.php' ? 'active' : '' ?>">Brands</a>
            </li>
        </ul>

        <a href="#" class="nav-link-side" data-bs-toggle="collapse" data-bs-target="#menuInventory"
            aria-expanded="false">
            <i class="bi bi-clipboard-data"></i> Inventory <i class="bi bi-chevron-down chevron"></i>
        </a>
        <ul class="nav-submenu collapse" id="menuInventory">
            <li><a href="<?= BASE_URL ?>/inventory/index.php"
                    class="nav-link-sub <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/inventory/index.php' ? 'active' : '' ?>">Inventory</a>
            </li>
            <li><a href="<?= BASE_URL ?>/inventory/transactions.php"
                    class="nav-link-sub <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/inventory/transactions.php' ? 'active' : '' ?>">Inventory
                    Transactions</a></li>
        </ul>

        <a href="<?= BASE_URL ?>/customers/index.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/customers/index.php' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> Customers
        </a>
        <a href="<?= BASE_URL ?>/suppliers/index.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/suppliers/index.php' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> Suppliers
        </a>
        <a href="<?= BASE_URL ?>/pos/orders.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/pos/orders.php' ? 'active' : '' ?>">
            <i class="bi bi-receipt"></i> Orders
        </a>
        <a href="<?= BASE_URL ?>/pos/index.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/pos/index.php' ? 'active' : '' ?>">
            <i class="bi bi-cart4"></i> POS
        </a>
        <a href="<?= BASE_URL ?>/warranties/index.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/warranties/index.php' ? 'active' : '' ?>">
            <i class="bi bi-shield-check"></i> Warranty
        </a>
        <?php if ($_SESSION['user']['role'] == 'employee') { ?>
        <a href="<?= BASE_URL ?>/attendance/employee.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/attendance/employee.php' ? 'active' : '' ?>">
            <i class="bi bi-person-badge"></i> Attendance
        </a>
        <?php } else { ?>
        <a href="<?= BASE_URL ?>/attendance/index.php"
            class="nav-link-side <?= parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/attendance/index.php' ? 'active' : '' ?>">
            <i class="bi bi-person-badge"></i> Employee Attendance
        </a>
        <?php } ?>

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