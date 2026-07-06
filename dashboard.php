<?php
require 'includes/auth_check.php';
require 'includes/role_check.php';
requireRole(['employee', 'admin']);

require_once 'config/database.php';
// Sample data — replace with real values from your controller/model
$stats = [
    ['label' => 'Total Orders', 'value' => '128', 'delta' => '12.5% from last month', 'icon' => 'bi-bag', 'color' => 'var(--brand)'],
    ['label' => 'Total Sales', 'value' => '₱250,560.00', 'delta' => '15.8% from last month', 'icon' => 'bi-currency-exchange', 'color' => 'var(--green)'],
    ['label' => 'Total Customers', 'value' => '256', 'delta' => '8.3% from last month', 'icon' => 'bi-people', 'color' => 'var(--plum)'],
    ['label' => 'Low Stock Items', 'value' => '18', 'delta' => 'View all items', 'icon' => 'bi-box-seam', 'color' => 'var(--amber)', 'warn' => true],
];

$orders = [
    ['id' => '#ORD-000128', 'customer' => 'Juan Dela Cruz', 'date' => 'May 21, 2025', 'total' => '₱12,500.00', 'status' => 'pending'],
    ['id' => '#ORD-000127', 'customer' => 'Maria Santos', 'date' => 'May 20, 2025', 'total' => '₱8,400.00', 'status' => 'confirmed'],
    ['id' => '#ORD-000126', 'customer' => 'Pedro Reyes', 'date' => 'May 20, 2025', 'total' => '₱15,000.00', 'status' => 'preparing'],
    ['id' => '#ORD-000125', 'customer' => 'Ana Garcia', 'date' => 'May 19, 2025', 'total' => '₱22,300.00', 'status' => 'completed'],
    ['id' => '#ORD-000124', 'customer' => 'Roberto Lee', 'date' => 'May 19, 2025', 'total' => '₱9,600.00', 'status' => 'cancelled'],
];

$lowStock = [
    ['name' => 'Sofa Set Gray', 'sku' => 'SF-GR-001', 'stock' => 3, 'icon' => 'bi-house-door'],
    ['name' => 'Dining Table Set', 'sku' => 'DT-001', 'stock' => 4, 'icon' => 'bi-columns-gap'],
    ['name' => 'Refrigerator 2 Door', 'sku' => 'REF-200', 'stock' => 2, 'icon' => 'bi-snow2'],
    ['name' => 'Washing Machine 8kg', 'sku' => 'WM-008', 'stock' => 5, 'icon' => 'bi-droplet'],
];

$quickActions = [
    ['label' => 'Add New Product', 'icon' => 'bi-plus-lg', 'color' => 'var(--brand)'],
    ['label' => 'Add New Category', 'icon' => 'bi-tag', 'color' => 'var(--green)'],
    ['label' => 'Create New Order', 'icon' => 'bi-cart-plus', 'color' => '#2f6fae'],
    ['label' => 'Add New Employee', 'icon' => 'bi-person-plus', 'color' => 'var(--plum)'],
    ['label' => 'Inventory Adjustment', 'icon' => 'bi-box-seam', 'color' => 'var(--amber)'],
    ['label' => 'View Sales Report', 'icon' => 'bi-graph-up', 'color' => '#2f8f8a'],
];

$salesLabels = ['May 1', 'May 6', 'May 11', 'May 16', 'May 21', 'May 26', 'May 31'];
$salesData = [8200, 15400, 12100, 19800, 24500, 20100, 28900, 26300, 22000, 30500, 27800, 24900, 31200, 29800, 33500, 26800, 30200, 35100, 32400, 29900, 34800];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "Dashboard" ?> - Retail Management System</title>
    <link rel="stylesheet" href="../../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>

<body>

    <main>
        <div class="app-shell">

            <div class="sidebar-overlay" id="sidebarOverlay"></div>

            <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

            <!-- Main Content -->
            <div class="main-content">
                <div class="topbar">
                    <div class="d-flex align-items-center">
                        <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle menu">
                            <i class="bi bi-list fs-5"></i>
                        </button>
                        <div class="topbar-title">
                            <h1>Dashboard</h1>
                            <p>Welcome back, <?= htmlspecialchars($_SESSION['user']['first_name']) ?>!</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="topbar-search d-none d-md-block">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" placeholder="Search here...">
                        </div>
                        <button class="topbar-icon-btn">
                            <i class="bi bi-bell"></i>
                            <span class="badge-dot">3</span>
                        </button>
                        <span class="topbar-date d-none d-sm-inline">May 21, 2025 &nbsp;|&nbsp; Wednesday</span>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <?php foreach ($stats as $s): ?>
                        <div class="col-6 col-lg-3">
                            <div class="card stat-card">
                                <div class="stat-icon" style="background-color: <?= $s['color'] ?>;">
                                    <i class="<?= $s['icon'] ?>"></i>
                                </div>
                                <div>
                                    <div class="stat-label"><?= $s['label'] ?></div>
                                    <div class="stat-value"><?= $s['value'] ?></div>
                                </div>
                                <div class="stat-delta <?= isset($s['warn']) ? 'warn' : 'up' ?>">
                                    <?php if (!isset($s['warn'])): ?><i class="bi bi-arrow-up-short"></i><?php endif; ?>
                                    <?= $s['delta'] ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-lg-8">
                        <div class="card panel">
                            <div class="panel-header">
                                <h2>Recent Orders</h2>
                                <button class="btn-view-all">View All Orders</button>
                            </div>
                            <div class="table-responsive">
                                <table class="orders-table">
                                    <thead>
                                        <tr>
                                            <th>Order ID</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Total</th>
                                            <th>Status</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orders as $o): ?>
                                            <tr>
                                                <td class="fw-semibold"><?= $o['id'] ?></td>
                                                <td><?= $o['customer'] ?></td>
                                                <td><?= $o['date'] ?></td>
                                                <td><?= $o['total'] ?></td>
                                                <td><span
                                                        class="status-pill <?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span>
                                                </td>
                                                <td><button class="action-eye"><i class="bi bi-eye"></i></button></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card panel">
                            <div class="panel-header">
                                <h2>Low Stock Products</h2>
                                <button class="btn-view-all">View All</button>
                            </div>
                            <?php foreach ($lowStock as $p): ?>
                                <div class="stock-item">
                                    <div class="stock-thumb"><i class="<?= $p['icon'] ?>"></i></div>
                                    <div>
                                        <div class="stock-name"><?= $p['name'] ?></div>
                                        <div class="stock-sku">SKU: <?= $p['sku'] ?></div>
                                    </div>
                                    <div class="stock-count">Stock: <b><?= $p['stock'] ?></b></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <footer></footer>

    <script src="../../assets/js/bootstrap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js"></script>
    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('sidebarToggle');

        function toggleSidebar() {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        }
        toggleBtn.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);
    </script>
</body>

</html>