<?php
require 'includes/auth_check.php';
require 'includes/role_check.php';
requireRole(['employee', 'admin']);

require_once 'config/database.php';

/*
|--------------------------------------------------------------------------
| Config
|--------------------------------------------------------------------------
*/
const LOW_STOCK_THRESHOLD = 10; // items at or below this stock count are "low stock"

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

// Formats a month-over-month percentage change into the "xx.x% from last month" string
function formatDelta(float $current, float $previous): array
{
    if ($previous == 0) {
        $percent = $current > 0 ? 100 : 0;
    } else {
        $percent = (($current - $previous) / $previous) * 100;
    }
    $direction = $percent >= 0 ? 'up' : 'down';
    $text = number_format(abs($percent), 1) . '% from last month';
    return ['direction' => $direction, 'text' => $text];
}

// Maps a payment_status value (the only status the schema tracks) onto the
// existing status-pill CSS classes/labels used by the dashboard UI.
function mapPaymentStatusToPill(string $paymentStatus): array
{
    return match ($paymentStatus) {
        'paid' => ['label' => 'Paid', 'class' => 'completed'],
        'partial' => ['label' => 'Partial', 'class' => 'pending'],
        'unpaid' => ['label' => 'Unpaid', 'class' => 'cancelled'],
        default => ['label' => ucfirst($paymentStatus), 'class' => 'pending'],
    };
}

// Rough icon guess based on category name, since products/categories have no icon column
function iconForCategory(?string $categoryName): string
{
    $categoryName = strtolower($categoryName ?? '');
    return match (true) {
        str_contains($categoryName, 'sofa'), str_contains($categoryName, 'chair'), str_contains($categoryName, 'living') => 'bi-house-door',
        str_contains($categoryName, 'dining'), str_contains($categoryName, 'table') => 'bi-columns-gap',
        str_contains($categoryName, 'fridge'), str_contains($categoryName, 'refrigerator'), str_contains($categoryName, 'freezer') => 'bi-snow2',
        str_contains($categoryName, 'wash'), str_contains($categoryName, 'laundry') => 'bi-droplet',
        default => 'bi-box-seam',
    };
}

/*
|--------------------------------------------------------------------------
| Date ranges for month-over-month comparisons
|--------------------------------------------------------------------------
*/
$thisMonthStart = date('Y-m-01 00:00:00');
$nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));
$lastMonthStart = date('Y-m-01 00:00:00', strtotime('-1 month'));

/*
|--------------------------------------------------------------------------
| Stat: Total Orders (sales this month vs last month)
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE sale_date >= ? AND sale_date < ?");
$stmt->execute([$thisMonthStart, $nextMonthStart]);
$ordersThisMonth = (int) $stmt->fetchColumn();

$stmt->execute([$lastMonthStart, $thisMonthStart]);
$ordersLastMonth = (int) $stmt->fetchColumn();

$ordersDelta = formatDelta($ordersThisMonth, $ordersLastMonth);

/*
|--------------------------------------------------------------------------
| Stat: Total Sales (revenue this month vs last month)
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM sales WHERE sale_date >= ? AND sale_date < ?");
$stmt->execute([$thisMonthStart, $nextMonthStart]);
$salesThisMonth = (float) $stmt->fetchColumn();

$stmt->execute([$lastMonthStart, $thisMonthStart]);
$salesLastMonth = (float) $stmt->fetchColumn();

$salesDelta = formatDelta($salesThisMonth, $salesLastMonth);

/*
|--------------------------------------------------------------------------
| Stat: Total Customers (all-time count, growth compares new signups)
|--------------------------------------------------------------------------
*/
$totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE created_at >= ? AND created_at < ?");
$stmt->execute([$thisMonthStart, $nextMonthStart]);
$newCustomersThisMonth = (int) $stmt->fetchColumn();

$stmt->execute([$lastMonthStart, $thisMonthStart]);
$newCustomersLastMonth = (int) $stmt->fetchColumn();

$customersDelta = formatDelta($newCustomersThisMonth, $newCustomersLastMonth);

/*
|--------------------------------------------------------------------------
| Stat: Low Stock Items
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE stock <= ?");
$stmt->execute([LOW_STOCK_THRESHOLD]);
$lowStockCount = (int) $stmt->fetchColumn();

/*
|--------------------------------------------------------------------------
| Assemble stat cards
|--------------------------------------------------------------------------
*/
$stats = [
    [
        'label' => 'Total Orders',
        'value' => number_format($ordersThisMonth),
        'delta' => $ordersDelta['text'],
        'direction' => $ordersDelta['direction'],
        'icon' => 'bi-bag',
        'color' => 'var(--brand)',
    ],
    [
        'label' => 'Total Sales',
        'value' => '₱' . number_format($salesThisMonth, 2),
        'delta' => $salesDelta['text'],
        'direction' => $salesDelta['direction'],
        'icon' => 'bi-currency-exchange',
        'color' => 'var(--green)',
    ],
    [
        'label' => 'Total Customers',
        'value' => number_format($totalCustomers),
        'delta' => $customersDelta['text'],
        'direction' => $customersDelta['direction'],
        'icon' => 'bi-people',
        'color' => 'var(--plum)',
    ],
    [
        'label' => 'Low Stock Items',
        'value' => number_format($lowStockCount),
        'delta' => 'View all items',
        'icon' => 'bi-box-seam',
        'color' => 'var(--amber)',
        'warn' => true,
    ],
];

/*
|--------------------------------------------------------------------------
| Recent Orders (latest 5 sales, joined with customer)
|--------------------------------------------------------------------------
*/
$stmt = $pdo->query("
    SELECT s.id, s.receipt_number, s.total, s.sale_date, s.payment_status,
           c.first_name, c.last_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    ORDER BY s.sale_date DESC
    LIMIT 5
");
$orders = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $pill = mapPaymentStatusToPill($row['payment_status']);
    $customerName = $row['first_name']
        ? trim($row['first_name'] . ' ' . $row['last_name'])
        : 'Walk-in Customer';

    $orders[] = [
        'id' => $row['receipt_number'] ?: ('#ORD-' . str_pad((string) $row['id'], 6, '0', STR_PAD_LEFT)),
        'customer' => $customerName,
        'date' => date('M j, Y', strtotime($row['sale_date'])),
        'total' => '₱' . number_format((float) $row['total'], 2),
        'status' => $pill['class'],
        'status_label' => $pill['label'],
    ];
}

/*
|--------------------------------------------------------------------------
| Low Stock Products (lowest stock first)
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT p.name, p.sku, p.image, i.stock, cat.name AS category_name
    FROM inventory i
    JOIN products p ON p.id = i.product_id
    LEFT JOIN categories cat ON cat.id = p.category_id
    WHERE i.stock <= ?
    ORDER BY i.stock ASC
    LIMIT 4
");
$stmt->execute([LOW_STOCK_THRESHOLD]);
$lowStock = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $lowStock[] = [
        'name' => $row['name'],
        'sku' => $row['sku'],
        'stock' => (int) $row['stock'],
        'icon' => iconForCategory($row['category_name']),
        'image' => $row['image'],
    ];
}

/*
|--------------------------------------------------------------------------
| Quick actions (static — not data driven)
|--------------------------------------------------------------------------
*/
$quickActions = [
    ['label' => 'Add New Product', 'icon' => 'bi-plus-lg', 'color' => 'var(--brand)'],
    ['label' => 'Add New Category', 'icon' => 'bi-tag', 'color' => 'var(--green)'],
    ['label' => 'Create New Order', 'icon' => 'bi-cart-plus', 'color' => '#2f6fae'],
    ['label' => 'Add New Employee', 'icon' => 'bi-person-plus', 'color' => 'var(--plum)'],
    ['label' => 'Inventory Adjustment', 'icon' => 'bi-box-seam', 'color' => 'var(--amber)'],
    ['label' => 'View Sales Report', 'icon' => 'bi-graph-up', 'color' => '#2f8f8a'],
];

/*
|--------------------------------------------------------------------------
| Sales trend for the current month (daily totals), for a future chart
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT DATE(sale_date) AS day, SUM(total) AS day_total
    FROM sales
    WHERE sale_date >= ? AND sale_date < ?
    GROUP BY DATE(sale_date)
    ORDER BY day ASC
");
$stmt->execute([$thisMonthStart, $nextMonthStart]);
$salesLabels = [];
$salesData = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $salesLabels[] = date('M j', strtotime($row['day']));
    $salesData[] = (float) $row['day_total'];
}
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
                        <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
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
                                    <div class="stat-label"><?= htmlspecialchars($s['label']) ?></div>
                                    <div class="stat-value"><?= htmlspecialchars($s['value']) ?></div>
                                </div>
                                <div class="stat-delta <?= isset($s['warn']) ? 'warn' : ($s['direction'] ?? 'up') ?>">
                                    <?php if (!isset($s['warn'])): ?>
                                        <i
                                            class="bi bi-arrow-<?= ($s['direction'] ?? 'up') === 'up' ? 'up' : 'down' ?>-short"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($s['delta']) ?>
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
                                <a href="pos/orders.php" class="btn-view-all text-decoration-none">View All Orders</a>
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
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($orders)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center text-muted py-4">No orders yet.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($orders as $o): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?= htmlspecialchars($o['id']) ?></td>
                                                    <td><?= htmlspecialchars($o['customer']) ?></td>
                                                    <td><?= htmlspecialchars($o['date']) ?></td>
                                                    <td><?= htmlspecialchars($o['total']) ?></td>
                                                    <td><span
                                                            class="status-pill <?= htmlspecialchars($o['status']) ?>"><?= htmlspecialchars($o['status_label']) ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card panel">
                            <div class="panel-header">
                                <h2>Low Stock Products</h2>
                                <a href="products/index.php" class="btn-view-all text-decoration-none">View All</a>
                            </div>
                            <?php if (empty($lowStock)): ?>
                                <p class="text-muted px-2">No low stock items right now.</p>
                            <?php else: ?>
                                <?php foreach ($lowStock as $p): ?>
                                    <div class="stock-item">
                                        <div class="product-cell">
                                            <div class="product-thumb"><img src="../<?= $p['image'] ?>" alt="<?= $p['image'] ?>"
                                                loading="lazy">
                                            </div>
                                            <div>
                                                <div class="product-name"><?= htmlspecialchars($p['name']) ?></div>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="stock-sku">SKU: <?= htmlspecialchars($p['sku']) ?></div>
                                        </div>
                                        <div class="stock-count">Stock: <b><?= $p['stock'] ?></b></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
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

        function updateDateTime() {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const now = new Date();
            document.getElementById('topbarDateTime').innerHTML =
                `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()} &nbsp;|&nbsp; ${now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
        }
        setInterval(updateDateTime, 1000);
        updateDateTime();

        function toggleSidebar() {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        }
        toggleBtn.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);

        // Sales trend data, ready for a Chart.js canvas if you add one
        const salesLabels = <?= json_encode($salesLabels) ?>;
        const salesData = <?= json_encode($salesData) ?>;
    </script>
</body>

</html>