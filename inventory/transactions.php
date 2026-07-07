<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

$errors = $_SESSION['errors'] ?? [];
$old = $_SESSION['old'] ?? [];
$reopenModal = $_SESSION['reopen_modal'] ?? null;
$reopenId = $_SESSION['reopen_id'] ?? null;
unset($_SESSION['errors'], $_SESSION['old'], $_SESSION['reopen_modal'], $_SESSION['reopen_id']);

$success = $_SESSION['success'] ?? null;
$successMessages = [
    'stockin' => 'Stock added successfully.',
    'stockout' => 'Stock updated successfully.',
    'deleted' => 'Inventory record deleted successfully.',
];
unset($_SESSION['success']);

require_once '../config/database.php';
require_once '../helpers/Validator.php';

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$validator = new Validator($pdo);

// ============================================================
// FETCH PRODUCTS (for the "Product" dropdown in the form)
// ============================================================
$productsStmt = $pdo->query("SELECT id, name FROM products ORDER BY name");
$products = $productsStmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================================
// FETCH INVENTORY (joined with product names)
// ============================================================
$inventorySql = "
    SELECT
        i.id,
        i.product_id,
        i.user_id,
        i.type,
        i.quantity,
        i.remarks,
        p.name AS product,
        u.first_name AS user
    FROM inventory_transactions i
    LEFT JOIN products p ON p.id = i.product_id
    LEFT JOIN users u ON u.id = i.user_id
    ORDER BY i.id DESC
";
$inventoryStmt = $pdo->query($inventorySql);
$rows = $inventoryStmt->fetchAll(PDO::FETCH_ASSOC);

$inventory = [];
foreach ($rows as $r) {
    $inventory[] = [
        'id' => (int) $r['id'],
        'product_id' => (int) $r['product_id'],
        'product' => $r['product'] ?? 'Unknown product',
        'user_id' => (int) $r['user_id'],
        'user' => $r['user'] ?? 'Unknown user',
        'quantity' => (int) $r['quantity'],
        'type' => $r['type'],
        'remarks' => $r['remarks'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "Inventory Transactions" ?> - Retail Management System</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

    <main>
        <div class="app-shell">

            <div class="sidebar-overlay" id="sidebarOverlay"></div>

            <!-- Sidebar -->
            <?php include '../includes/sidebar.php'; ?>

            <!-- ============ MAIN CONTENT ============ -->
            <div class="main-content">

                <div class="topbar">
                    <div class="d-flex align-items-center">
                        <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle menu">
                            <i class="bi bi-list fs-5"></i>
                        </button>
                        <div class="topbar-title">
                            <h1>Inventory Transactions</h1>
                            <p>Monitor your furniture &amp; appliance stocks transactions</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                    </div>
                </div>

                <!-- ============ FILTER BAR + TABLE ============ -->
                <div class="card panel">

                    <div class="info-table">
                        <h4>Inventory Transactions</h4>
                        <div class="filter-bar mb-3">
                            <div class="gap-2 filter-table">
                                <input type="text" id="searchInput" class="form-control" placeholder="Search">
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="product-table w-100">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Product</th>
                                    <th>Type</th>
                                    <th>Quantity</th>
                                    <th>Remarks</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="productTableBody">
                                <!-- rows injected by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div id="emptyState" class="table-empty-state d-none">
                        <i class="bi bi-inbox"></i>
                        No inventory transactions records match your search.
                    </div>

                    <div class="table-footer">
                        <div class="result-count" id="resultCount"></div>
                        <ul class="pagination-custom" id="paginationControls"></ul>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <footer></footer>

    <script src="../assets/js/bootstrap.min.js"></script>
    <script>
        // ============================================================
        // Dataset from the database (via PHP)
        // ============================================================
        const allInventory = <?= json_encode($inventory) ?>;
        const serverErrors = <?= json_encode($errors) ?>;
        const serverOld = <?= json_encode($old) ?>;
        const reopenModal = <?= json_encode($reopenModal) ?>;
        const reopenId = <?= json_encode($reopenId) ?>;
        const PAGE_SIZE = 8;

        let currentPage = 1;
        let filteredInventory = [...allInventory];

        const tbody = document.getElementById('productTableBody');
        const emptyState = document.getElementById('emptyState');
        const resultCount = document.getElementById('resultCount');
        const paginationEl = document.getElementById('paginationControls');
        const searchInput = document.getElementById('searchInput');

        function updateDateTime() {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const now = new Date();
            document.getElementById('topbarDateTime').innerHTML =
                `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()} &nbsp;|&nbsp; ${now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
        }
        setInterval(updateDateTime, 1000);
        updateDateTime();

        function applyFilters() {
            const q = searchInput.value.trim().toLowerCase();

            filteredInventory = allInventory.filter(item => {
                return !q || item.product.toLowerCase().includes(q);
            });

            currentPage = 1;
            render();
        }

        function render() {
            const total = filteredInventory.length;
            const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
            currentPage = Math.min(currentPage, totalPages);

            const start = (currentPage - 1) * PAGE_SIZE;
            const pageItems = filteredInventory.slice(start, start + PAGE_SIZE);

            tbody.innerHTML = '';
            emptyState.classList.toggle('d-none', pageItems.length !== 0);

            pageItems.forEach(item => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="fw-semibold">${item.user}</td>
                    <td class="fw-semibold">${item.product}</td>
                    <td>${item.type}</td>
                    <td>${item.quantity}</td>
                    <td>${item.remarks}</td>
                `;
                tbody.appendChild(tr);
            });

            resultCount.textContent = total === 0
                ? 'No results'
                : `Showing ${start + 1}-${Math.min(start + PAGE_SIZE, total)} of ${total} records`;

            renderPagination(totalPages);
        }

        function renderPagination(totalPages) {
            paginationEl.innerHTML = '';

            const makeBtn = (label, page, opts = {}) => {
                const li = document.createElement('li');
                const btn = document.createElement('button');
                btn.innerHTML = label;
                if (opts.active) btn.classList.add('active');
                if (opts.disabled) btn.disabled = true;
                btn.addEventListener('click', () => { currentPage = page; render(); });
                li.appendChild(btn);
                return li;
            };

            paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-left"></i>', currentPage - 1, { disabled: currentPage === 1 }));

            const pagesToShow = new Set([1, totalPages, currentPage, currentPage - 1, currentPage + 1]);
            let lastShown = 0;

            for (let page = 1; page <= totalPages; page++) {
                if (!pagesToShow.has(page)) continue;
                if (page - lastShown > 1) {
                    const li = document.createElement('li');
                    li.className = 'ellipsis';
                    li.textContent = '…';
                    paginationEl.appendChild(li);
                }
                paginationEl.appendChild(makeBtn(page, page, { active: page === currentPage }));
                lastShown = page;
            }

            paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-right"></i>', currentPage + 1, { disabled: currentPage === totalPages }));
        }

        // ---- live search ----
        searchInput.addEventListener('input', applyFilters);

        // ---- sidebar toggle (mobile) ----
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('sidebarToggle');
        function toggleSidebar() {
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        }
        toggleBtn.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);

        // initial render
        render();
    </script>
</body>

</html>