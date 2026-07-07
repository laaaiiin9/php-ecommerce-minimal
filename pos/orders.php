<?php
require_once '../includes/session.php';
require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';

// ============================================================
// FETCH SALES (joined with customer + employee)
// ============================================================
$salesStmt = $pdo->query("
    SELECT
        s.id,
        s.receipt_number,
        s.sale_date,
        s.subtotal,
        s.total,
        s.payment_type,
        s.payment_status,
        s.balance,
        CONCAT(c.first_name, ' ', c.last_name) AS customer_name,
        CONCAT(u.first_name, ' ', u.last_name)  AS employee_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    LEFT JOIN users     u ON u.id = s.employee_id
    ORDER BY s.sale_date DESC, s.id DESC
");
$salesRows = $salesStmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================================
// FETCH ALL SALE ITEMS for those sales (one query, keyed by sale_id)
// ============================================================
$itemsStmt = $pdo->query("
    SELECT
        si.sale_id,
        p.name  AS product_name,
        p.sku,
        si.quantity,
        si.price,
        si.subtotal
    FROM sale_items si
    JOIN products p ON p.id = si.product_id
    ORDER BY si.id ASC
");
$allItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

// Group items by sale_id
$itemsBySale = [];
foreach ($allItems as $it) {
    $itemsBySale[$it['sale_id']][] = $it;
}

// Merge items into each sale row
$sales = [];
foreach ($salesRows as $s) {
    $s['items'] = $itemsBySale[$s['id']] ?? [];
    $sales[]    = $s;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Retail Management System</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* ── Status badges ───────────────────────────────────── */
        .badge-paid     { background:#dcfce7; color:#15803d; }
        .badge-partial  { background:#fef9c3; color:#a16207; }
        .badge-unpaid   { background:#fee2e2; color:#b91c1c; }
        .badge-status {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: capitalize;
        }
        .badge-type {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #e0f2fe;
            color: #0369a1;
        }
        .badge-type.down { background:#ede9fe; color:#6d28d9; }

        /* ── Items sub-table inside detail modal ─────────────── */
        .items-subtable { width:100%; font-size:0.83rem; border-collapse:collapse; }
        .items-subtable th {
            background: #f8fafc;
            color: #64748b;
            font-weight: 600;
            padding: 7px 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        .items-subtable td {
            padding: 7px 10px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }
        .items-subtable tr:last-child td { border-bottom: none; }
        .items-subtable .text-end { text-align:right; }

        /* ── Detail modal summary rows ───────────────────────── */
        .order-summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 5px 0;
            font-size: 0.875rem;
            color: #475569;
            border-bottom: 1px dashed #f1f5f9;
        }
        .order-summary-row:last-child { border-bottom: none; }
        .order-summary-row .label  { font-weight: 500; }
        .order-summary-row .value  { font-weight: 600; color: #1e293b; }
        .order-summary-row.total .value { color: #882727; font-size: 1rem; }
        .order-summary-row.balance .value { color: #dc2626; }

        /* ── Clickable row ───────────────────────────────────── */
        #orderTableBody tr { cursor: pointer; }
        #orderTableBody tr:hover td { background: #fdf8f8; }
    </style>
</head>
<body>
<main>
    <div class="app-shell">
        <div class="sidebar-overlay" id="sidebarOverlay"></div>
        <?php include '../includes/sidebar.php'; ?>

        <div class="main-content">

            <div class="topbar">
                <div class="d-flex align-items-center">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle menu">
                        <i class="bi bi-list fs-5"></i>
                    </button>
                    <div class="topbar-title">
                        <h1>Orders</h1>
                        <p>Monitor product sales</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                </div>
            </div>

            <!-- ── FILTER BAR + TABLE ─────────────────────────── -->
            <div class="card panel">
                <div class="info-table">
                    <h4>Sales Orders</h4>
                    <div class="filter-bar mb-3">
                        <div class="d-flex gap-2 filter-table">
                            <input type="text" id="searchInput" class="form-control"
                                   placeholder="Search receipt, customer, cashier…" style="max-width:280px;">
                            <select id="filterStatus" class="form-select" style="max-width:160px;">
                                <option value="">All Statuses</option>
                                <option value="paid">Paid</option>
                                <option value="partial">Partial</option>
                                <option value="unpaid">Unpaid</option>
                            </select>
                            <select id="filterType" class="form-select" style="max-width:180px;">
                                <option value="">All Payment Types</option>
                                <option value="full">Full Payment</option>
                                <option value="down_payment">Down Payment</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="product-table w-100">
                        <thead>
                            <tr>
                                <th>Receipt #</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Cashier</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Balance</th>
                            </tr>
                        </thead>
                        <tbody id="orderTableBody">
                            <!-- rows injected by JS -->
                        </tbody>
                    </table>
                </div>

                <div id="emptyState" class="table-empty-state d-none">
                    <i class="bi bi-bag-x"></i>
                    No orders match your search.
                </div>

                <div class="table-footer">
                    <div class="result-count" id="resultCount"></div>
                    <ul class="pagination-custom" id="paginationControls"></ul>
                </div>
            </div>

        </div><!-- /main-content -->
    </div>
</main>

<!-- ===== ORDER DETAIL MODAL ===== -->
<div class="modal fade" id="orderDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    Order Detail — <span id="modalReceiptNo" class="fw-bold"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <!-- Meta row -->
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <div class="order-summary-row">
                            <span class="label">Customer</span>
                            <span class="value" id="modalCustomer">—</span>
                        </div>
                        <div class="order-summary-row">
                            <span class="label">Cashier</span>
                            <span class="value" id="modalCashier">—</span>
                        </div>
                        <div class="order-summary-row">
                            <span class="label">Date</span>
                            <span class="value" id="modalDate">—</span>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="order-summary-row">
                            <span class="label">Payment Type</span>
                            <span class="value" id="modalType">—</span>
                        </div>
                        <div class="order-summary-row">
                            <span class="label">Payment Status</span>
                            <span class="value" id="modalStatus">—</span>
                        </div>
                        <div class="order-summary-row total">
                            <span class="label">Total</span>
                            <span class="value" id="modalTotal">—</span>
                        </div>
                        <div class="order-summary-row balance d-none" id="modalBalanceRow">
                            <span class="label">Balance Due</span>
                            <span class="value" id="modalBalance">—</span>
                        </div>
                    </div>
                </div>

                <!-- Items table -->
                <h6 class="fw-bold text-muted mb-2" style="font-size:0.8rem;text-transform:uppercase;letter-spacing:.05em;">
                    Items Ordered
                </h6>
                <div class="table-responsive" style="border-radius:8px;border:1px solid #e2e8f0;">
                    <table class="items-subtable">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="modalItemsBody"></tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/bootstrap.min.js"></script>
<script>
// ── Dataset (PHP → JS) ────────────────────────────────────
const allSales = <?= json_encode($sales) ?>;
const PAGE_SIZE = 10;

let currentPage       = 1;
let filteredSales     = [...allSales];

// ── DOM refs ─────────────────────────────────────────────
const tbody        = document.getElementById('orderTableBody');
const emptyState   = document.getElementById('emptyState');
const resultCount  = document.getElementById('resultCount');
const paginationEl = document.getElementById('paginationControls');
const searchInput  = document.getElementById('searchInput');
const filterStatus = document.getElementById('filterStatus');
const filterType   = document.getElementById('filterType');

const detailModal  = new bootstrap.Modal(document.getElementById('orderDetailModal'));

// ── Helpers ───────────────────────────────────────────────
function fmt(n) {
    return '₱' + parseFloat(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtDate(str) {
    if (!str) return '—';
    const d = new Date(str);
    return d.toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
         + ' ' + d.toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' });
}

function statusBadge(status) {
    const cls = status === 'paid' ? 'badge-paid' : status === 'partial' ? 'badge-partial' : 'badge-unpaid';
    return `<span class="badge-status ${cls}">${status}</span>`;
}

function typeBadge(type) {
    const label = type === 'down_payment' ? 'Down Payment' : 'Full';
    const cls   = type === 'down_payment' ? 'down' : '';
    return `<span class="badge-type ${cls}">${label}</span>`;
}

// ── DateTime ticker ───────────────────────────────────────
function updateDateTime() {
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const now = new Date();
    document.getElementById('topbarDateTime').innerHTML =
        `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()} &nbsp;|&nbsp;
         ${now.toLocaleTimeString([], { hour:'2-digit', minute:'2-digit', second:'2-digit' })}`;
}
setInterval(updateDateTime, 1000);
updateDateTime();

// ── Filter + search ───────────────────────────────────────
function applyFilters() {
    const q      = searchInput.value.trim().toLowerCase();
    const status = filterStatus.value;
    const type   = filterType.value;

    filteredSales = allSales.filter(s => {
        const matchQ = !q ||
            (s.receipt_number && s.receipt_number.toLowerCase().includes(q)) ||
            (s.customer_name  && s.customer_name.toLowerCase().includes(q))  ||
            (s.employee_name  && s.employee_name.toLowerCase().includes(q));

        const matchStatus = !status || s.payment_status === status;
        const matchType   = !type   || s.payment_type   === type;

        return matchQ && matchStatus && matchType;
    });

    currentPage = 1;
    render();
}

// ── Render table ──────────────────────────────────────────
function render() {
    const total      = filteredSales.length;
    const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    currentPage      = Math.min(currentPage, totalPages);

    const start     = (currentPage - 1) * PAGE_SIZE;
    const pageItems = filteredSales.slice(start, start + PAGE_SIZE);

    tbody.innerHTML = '';
    emptyState.classList.toggle('d-none', pageItems.length !== 0);

    pageItems.forEach(s => {
        const itemCount = s.items.length;
        const unitCount = s.items.reduce((a, i) => a + parseInt(i.quantity), 0);

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="fw-semibold" style="font-size:0.82rem;color:#882727;">${s.receipt_number ?? '—'}</td>
            <td style="font-size:0.82rem;white-space:nowrap;">${fmtDate(s.sale_date)}</td>
            <td>${s.customer_name ?? '<span class="text-muted">N/A</span>'}</td>
            <td>${s.employee_name ?? '<span class="text-muted">N/A</span>'}</td>
            <td style="font-size:0.82rem;color:#64748b;">
                ${itemCount} item${itemCount !== 1 ? 's' : ''}
                <span class="text-muted">(${unitCount} unit${unitCount !== 1 ? 's' : ''})</span>
            </td>
            <td class="fw-bold">${fmt(s.total)}</td>
            <td>${typeBadge(s.payment_type)}</td>
            <td>${statusBadge(s.payment_status)}</td>
            <td class="fw-semibold ${parseFloat(s.balance) > 0 ? 'text-danger' : 'text-muted'}">
                ${parseFloat(s.balance) > 0 ? fmt(s.balance) : '—'}
            </td>`;

        tr.addEventListener('click', () => openDetail(s));
        tbody.appendChild(tr);
    });

    resultCount.textContent = total === 0
        ? 'No results'
        : `Showing ${start + 1}–${Math.min(start + PAGE_SIZE, total)} of ${total} order${total !== 1 ? 's' : ''}`;

    renderPagination(totalPages);
}

// ── Pagination ────────────────────────────────────────────
function renderPagination(totalPages) {
    paginationEl.innerHTML = '';

    const makeBtn = (label, page, opts = {}) => {
        const li  = document.createElement('li');
        const btn = document.createElement('button');
        btn.innerHTML = label;
        if (opts.active)   btn.classList.add('active');
        if (opts.disabled) btn.disabled = true;
        btn.addEventListener('click', () => { currentPage = page; render(); });
        li.appendChild(btn);
        return li;
    };

    paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-left"></i>', currentPage - 1, { disabled: currentPage === 1 }));

    const pagesToShow = new Set([1, totalPages, currentPage, currentPage - 1, currentPage + 1]);
    let lastShown = 0;
    for (let pg = 1; pg <= totalPages; pg++) {
        if (!pagesToShow.has(pg)) continue;
        if (pg - lastShown > 1) {
            const li = document.createElement('li');
            li.className = 'ellipsis';
            li.textContent = '…';
            paginationEl.appendChild(li);
        }
        paginationEl.appendChild(makeBtn(pg, pg, { active: pg === currentPage }));
        lastShown = pg;
    }

    paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-right"></i>', currentPage + 1, { disabled: currentPage === totalPages }));
}

// ── Order detail modal ────────────────────────────────────
function openDetail(s) {
    document.getElementById('modalReceiptNo').textContent  = s.receipt_number ?? '—';
    document.getElementById('modalCustomer').textContent   = s.customer_name  ?? 'N/A';
    document.getElementById('modalCashier').textContent    = s.employee_name  ?? 'N/A';
    document.getElementById('modalDate').textContent       = fmtDate(s.sale_date);
    document.getElementById('modalTotal').textContent      = fmt(s.total);

    // Type badge
    document.getElementById('modalType').innerHTML   = typeBadge(s.payment_type);
    document.getElementById('modalStatus').innerHTML = statusBadge(s.payment_status);

    // Balance row
    const balRow = document.getElementById('modalBalanceRow');
    if (parseFloat(s.balance) > 0) {
        balRow.classList.remove('d-none');
        document.getElementById('modalBalance').textContent = fmt(s.balance);
    } else {
        balRow.classList.add('d-none');
    }

    // Items
    const itemsBody = document.getElementById('modalItemsBody');
    itemsBody.innerHTML = '';
    if (s.items.length === 0) {
        itemsBody.innerHTML = `<tr><td colspan="5" class="text-center text-muted py-3">No items found.</td></tr>`;
    } else {
        s.items.forEach(it => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="fw-semibold">${it.product_name}</td>
                <td class="text-muted" style="font-size:0.78rem;">${it.sku ?? '—'}</td>
                <td class="text-end">${it.quantity}</td>
                <td class="text-end">${fmt(it.price)}</td>
                <td class="text-end fw-semibold">${fmt(it.subtotal)}</td>`;
            itemsBody.appendChild(tr);
        });

        // Totals footer row
        const tfr = document.createElement('tr');
        tfr.style.borderTop = '2px solid #e2e8f0';
        tfr.innerHTML = `
            <td colspan="4" class="text-end fw-bold pt-2" style="color:#882727;">Order Total</td>
            <td class="text-end fw-bold pt-2" style="color:#882727;">${fmt(s.total)}</td>`;
        itemsBody.appendChild(tfr);
    }

    detailModal.show();
}

// ── Event listeners ───────────────────────────────────────
searchInput.addEventListener('input',  applyFilters);
filterStatus.addEventListener('change', applyFilters);
filterType.addEventListener('change',   applyFilters);

// ── Sidebar toggle ────────────────────────────────────────
const sidebar   = document.getElementById('sidebar');
const overlay   = document.getElementById('sidebarOverlay');
const toggleBtn = document.getElementById('sidebarToggle');
function toggleSidebar() { sidebar.classList.toggle('show'); overlay.classList.toggle('show'); }
toggleBtn.addEventListener('click', toggleSidebar);
overlay.addEventListener('click',   toggleSidebar);

// ── Init ──────────────────────────────────────────────────
render();
</script>
</body>
</html>