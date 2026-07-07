<?php
require_once '../includes/session.php';
require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

// ── Session flash data ────────────────────────────────────
$errors      = $_SESSION['errors']       ?? [];
$old         = $_SESSION['old']          ?? [];
$reopenModal = $_SESSION['reopen_modal'] ?? null;
$reopenId    = $_SESSION['reopen_id']    ?? null;
unset($_SESSION['errors'], $_SESSION['old'], $_SESSION['reopen_modal'], $_SESSION['reopen_id']);

$success = $_SESSION['success'] ?? null;
$successMessages = [
    'claimed' => 'Warranty claimed and stock returned to inventory successfully.',
];
unset($_SESSION['success']);

require_once '../config/database.php';

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

// ── Auto-expire warranties past their end date ────────────
$pdo->query("
    UPDATE warranties
    SET status = 'expired'
    WHERE status = 'active'
      AND warranty_end < CURDATE()
");

// ── Fetch warranties ──────────────────────────────────────
$stmt = $pdo->query("
    SELECT
        w.id,
        w.sale_item_id,
        w.warranty_start,
        w.warranty_end,
        w.status,
        w.notes,
        w.created_at,

        si.quantity,
        si.price,
        si.product_id,

        p.name AS product_name,
        p.sku  AS product_sku,

        CONCAT(c.first_name, ' ', c.last_name) AS customer_name,
        c.phone AS customer_phone,
        c.email AS customer_email,

        s.receipt_number,
        s.sale_date
    FROM warranties w
    JOIN sale_items si ON si.id = w.sale_item_id
    JOIN products   p  ON p.id  = si.product_id
    JOIN customers  c  ON c.id  = w.customer_id
    JOIN sales      s  ON s.id  = si.sale_id
    ORDER BY w.created_at DESC
");

$rows       = $stmt->fetchAll(PDO::FETCH_ASSOC);
$warranties = [];
foreach ($rows as $r) {
    $warranties[] = [
        'id'              => (int)$r['id'],
        'sale_item_id'    => (int)$r['sale_item_id'],
        'product_id'      => (int)$r['product_id'],
        'product_name'    => $r['product_name'],
        'product_sku'     => $r['product_sku']     ?? '',
        'customer_name'   => $r['customer_name']   ?? 'N/A',
        'customer_phone'  => $r['customer_phone']  ?? '',
        'customer_email'  => $r['customer_email']  ?? '',
        'receipt_number'  => $r['receipt_number']  ?? '',
        'sale_date'       => $r['sale_date']        ?? '',
        'quantity'        => (int)$r['quantity'],
        'price'           => $r['price'],
        'warranty_start'  => $r['warranty_start'],
        'warranty_end'    => $r['warranty_end'],
        'status'          => $r['status'],
        'notes'           => $r['notes']           ?? '',
        'created_at'      => $r['created_at'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warranties - Retail Management System</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/warranty.css">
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
                        <h1>Warranties</h1>
                        <p>Track and manage product warranties</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                </div>
            </div>

            <div class="card panel">

                <?php if ($success && isset($successMessages[$success])): ?>
                    <div class="alert-success-custom" id="successAlert">
                        <i class="bi bi-check-circle"></i>
                        <?= htmlspecialchars($successMessages[$success]) ?>
                    </div>
                <?php endif; ?>

                <div class="info-table">
                    <h4>Warranty Records</h4>
                    <div class="filter-bar mb-3">
                        <div class="d-flex gap-2 filter-table">
                            <input type="text" id="searchInput" class="form-control"
                                   placeholder="Search product, customer, receipt…"
                                   style="max-width:280px;">
                            <select id="filterStatus" class="form-select" style="max-width:160px;">
                                <option value="">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="expired">Expired</option>
                                <option value="claimed">Claimed</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="product-table w-100">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Customer</th>
                                <th>Receipt #</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Days Left</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="warrantyTableBody"></tbody>
                    </table>
                </div>

                <div id="emptyState" class="table-empty-state d-none">
                    <i class="bi bi-shield-x"></i>
                    No warranty records match your search.
                </div>

                <div class="table-footer">
                    <div class="result-count" id="resultCount"></div>
                    <ul class="pagination-custom" id="paginationControls"></ul>
                </div>
            </div>

        </div>
    </div>
</main>

<!-- ===== VIEW DETAIL MODAL ===== -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-shield-check me-1" style="color:#882727"></i>
                    Warranty Detail
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="section-label">Product</div>
                        <div class="w-summary-row">
                            <span class="lbl">Name</span>
                            <span class="val" id="vProduct">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">SKU</span>
                            <span class="val" id="vSku">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Qty Purchased</span>
                            <span class="val" id="vQty">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Unit Price</span>
                            <span class="val" id="vPrice">—</span>
                        </div>

                        <div class="section-label mt-3">Sale</div>
                        <div class="w-summary-row">
                            <span class="lbl">Receipt #</span>
                            <span class="val" id="vReceipt">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Sale Date</span>
                            <span class="val" id="vSaleDate">—</span>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="section-label">Customer</div>
                        <div class="w-summary-row">
                            <span class="lbl">Name</span>
                            <span class="val" id="vCustomer">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Phone</span>
                            <span class="val" id="vPhone">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Email</span>
                            <span class="val" id="vEmail">—</span>
                        </div>

                        <div class="section-label mt-3">Warranty</div>
                        <div class="w-summary-row">
                            <span class="lbl">Status</span>
                            <span class="val" id="vStatus">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Start Date</span>
                            <span class="val" id="vStart">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">End Date</span>
                            <span class="val" id="vEnd">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Days Remaining</span>
                            <span class="val" id="vDays">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Notes</span>
                            <span class="val" id="vNotes">—</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn-view-all" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn-custom" id="btnViewToClaim" style="display:none;">
                    <i class="bi bi-shield-fill-check me-1"></i> Claim Warranty
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ===== CLAIM FORM MODAL ===== -->
<div class="modal fade" id="claimModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content form-modal-content">
            <form action="action.php" method="post" id="claimForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="form_action" value="claim">
                <input type="hidden" name="id" id="claimId" value="">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-shield-fill-check me-1" style="color:#882727"></i>
                        Claim Warranty
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div id="formGeneralError" class="alert alert-danger d-none py-2 small"></div>

                    <!-- Summary -->
                    <div class="mb-3" style="font-size:0.87rem;">
                        <div class="w-summary-row">
                            <span class="lbl">Product</span>
                            <span class="val" id="cProduct">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Customer</span>
                            <span class="val" id="cCustomer">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Qty</span>
                            <span class="val" id="cQty">—</span>
                        </div>
                        <div class="w-summary-row">
                            <span class="lbl">Warranty Ends</span>
                            <span class="val" id="cEnd">—</span>
                        </div>
                    </div>

                    <div class="return-info mb-3">
                        <i class="bi bi-arrow-return-left me-1"></i>
                        <strong><span id="cQtyReturn">0</span> unit(s)</strong> of this product will be
                        returned to inventory stock as a <strong>return</strong> transaction.
                    </div>

                    <div class="claim-warning mb-3">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        This action <strong>cannot be undone</strong>. The warranty will be permanently
                        marked as <strong>Claimed</strong>.
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label-custom">Claim Notes <span class="req">*</span></label>
                            <textarea name="notes" id="fieldNotes" class="form-control" rows="3"
                                      placeholder="Describe the reason for the warranty claim…"></textarea>
                            <div class="invalid-feedback d-block" data-error-for="notes"></div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-view-all" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-custom" id="claimSubmitBtn">
                        <i class="bi bi-check-lg me-1"></i> Confirm Claim
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="../assets/js/bootstrap.min.js"></script>
<script>
// ── Dataset (PHP → JS) ────────────────────────────────────
const allWarranties = <?= json_encode($warranties) ?>;
const serverErrors  = <?= json_encode($errors) ?>;
const serverOld     = <?= json_encode($old) ?>;
const reopenModal   = <?= json_encode($reopenModal) ?>;
const reopenId      = <?= json_encode($reopenId) ?>;
const PAGE_SIZE     = 8;

let currentPage  = 1;
let filteredList = [...allWarranties];

// ── DOM ───────────────────────────────────────────────────
const tbody        = document.getElementById('warrantyTableBody');
const emptyState   = document.getElementById('emptyState');
const resultCount  = document.getElementById('resultCount');
const paginationEl = document.getElementById('paginationControls');
const searchInput  = document.getElementById('searchInput');
const filterStatus = document.getElementById('filterStatus');
const claimForm    = document.getElementById('claimForm');

const viewModalEl  = document.getElementById('viewModal');
const claimModalEl = document.getElementById('claimModal');
const viewModal    = new bootstrap.Modal(viewModalEl);
const claimModal   = new bootstrap.Modal(claimModalEl);

// ── Formatters ────────────────────────────────────────────
function fmt(n) {
    return '₱' + parseFloat(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtDate(str) {
    if (!str) return '—';
    const [y, m, d] = str.split('-');
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    return `${months[+m - 1]} ${+d}, ${y}`;
}

function fmtDatetime(str) {
    if (!str) return '—';
    const d = new Date(str);
    return d.toLocaleDateString('en-PH', { month:'short', day:'numeric', year:'numeric' })
         + ' ' + d.toLocaleTimeString('en-PH', { hour:'2-digit', minute:'2-digit' });
}

function daysRemaining(endStr) {
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const end   = new Date(endStr); end.setHours(0, 0, 0, 0);
    return Math.ceil((end - today) / 86400000);
}

function daysPill(days, status) {
    if (status !== 'active')
        return '<span class="text-muted" style="font-size:0.78rem;">—</span>';
    if (days <= 0)
        return `<span class="days-pill days-expired">Expired</span>`;
    if (days <= 30)
        return `<span class="days-pill days-warn">${days}d left</span>`;
    return `<span class="days-pill days-ok">${days}d left</span>`;
}

function statusBadge(status) {
    const map = {
        active:  { cls: 'badge-active',  icon: 'bi-shield-check',      label: 'Active'  },
        expired: { cls: 'badge-expired', icon: 'bi-shield-slash',      label: 'Expired' },
        claimed: { cls: 'badge-claimed', icon: 'bi-shield-fill-check', label: 'Claimed' },
    };
    const s = map[status] ?? { cls: '', icon: 'bi-shield', label: status };
    return `<span class="badge-warranty ${s.cls}"><i class="bi ${s.icon}"></i>${s.label}</span>`;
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

// ── Filter ────────────────────────────────────────────────
function applyFilters() {
    const q      = searchInput.value.trim().toLowerCase();
    const status = filterStatus.value;

    filteredList = allWarranties.filter(w => {
        const matchQ = !q ||
            w.product_name.toLowerCase().includes(q)  ||
            w.customer_name.toLowerCase().includes(q) ||
            w.receipt_number.toLowerCase().includes(q)||
            w.product_sku.toLowerCase().includes(q);
        const matchS = !status || w.status === status;
        return matchQ && matchS;
    });

    currentPage = 1;
    render();
}

// ── Render ────────────────────────────────────────────────
function render() {
    const total      = filteredList.length;
    const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    currentPage      = Math.min(currentPage, totalPages);
    const start      = (currentPage - 1) * PAGE_SIZE;
    const pageItems  = filteredList.slice(start, start + PAGE_SIZE);

    tbody.innerHTML = '';
    emptyState.classList.toggle('d-none', pageItems.length !== 0);

    pageItems.forEach(w => {
        const days = daysRemaining(w.warranty_end);
        const tr   = document.createElement('tr');

        tr.innerHTML = `
            <td>
                <div class="fw-semibold" style="font-size:0.875rem;">${w.product_name}</div>
                <div style="font-size:0.73rem;color:#64748b;">${w.product_sku}</div>
            </td>
            <td>${w.customer_name}</td>
            <td style="font-size:0.82rem;color:#882727;font-weight:600;">${w.receipt_number || '—'}</td>
            <td style="font-size:0.82rem;">${fmtDate(w.warranty_start)}</td>
            <td style="font-size:0.82rem;">${fmtDate(w.warranty_end)}</td>
            <td>${daysPill(days, w.status)}</td>
            <td>${statusBadge(w.status)}</td>
            <td class="text-end pe-3">
                <button class="action-icon-btn btn-view-row" title="View details">
                    <i class="bi bi-eye"></i>
                </button>
                ${w.status === 'active'
                    ? `<button class="action-icon-btn btn-claim-row" title="Claim warranty">
                           <i class="bi bi-shield-fill-check"></i>
                       </button>`
                    : ''}
            </td>`;

        tr.querySelector('.btn-view-row').addEventListener('click', () => openViewModal(w));
        const claimBtn = tr.querySelector('.btn-claim-row');
        if (claimBtn) claimBtn.addEventListener('click', () => openClaimModal(w));

        tbody.appendChild(tr);
    });

    resultCount.textContent = total === 0
        ? 'No results'
        : `Showing ${start + 1}–${Math.min(start + PAGE_SIZE, total)} of ${total} record${total !== 1 ? 's' : ''}`;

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

// ── Form error helpers (mirrors customer page) ────────────
function resetFormErrors() {
    claimForm.querySelectorAll('[data-error-for]').forEach(el => el.textContent = '');
    claimForm.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    const ge = document.getElementById('formGeneralError');
    ge.classList.add('d-none');
    ge.textContent = '';
}

function showFormErrors(errors) {
    resetFormErrors();
    Object.entries(errors || {}).forEach(([field, message]) => {
        const errEl = claimForm.querySelector(`[data-error-for="${field}"]`);
        if (errEl) {
            errEl.textContent = message;
            const input = claimForm.querySelector(`[name="${field}"]`);
            if (input) input.classList.add('is-invalid');
        } else {
            const ge = document.getElementById('formGeneralError');
            ge.textContent = message;
            ge.classList.remove('d-none');
        }
    });
}

// ── View modal ────────────────────────────────────────────
function openViewModal(w) {
    const days = daysRemaining(w.warranty_end);

    document.getElementById('vProduct').textContent  = w.product_name;
    document.getElementById('vSku').textContent      = w.product_sku  || '—';
    document.getElementById('vQty').textContent      = w.quantity;
    document.getElementById('vPrice').textContent    = fmt(w.price);
    document.getElementById('vReceipt').textContent  = w.receipt_number || '—';
    document.getElementById('vSaleDate').textContent = fmtDatetime(w.sale_date);
    document.getElementById('vCustomer').textContent = w.customer_name;
    document.getElementById('vPhone').textContent    = w.customer_phone || '—';
    document.getElementById('vEmail').textContent    = w.customer_email || '—';
    document.getElementById('vStatus').innerHTML     = statusBadge(w.status);
    document.getElementById('vStart').textContent    = fmtDate(w.warranty_start);
    document.getElementById('vEnd').textContent      = fmtDate(w.warranty_end);
    document.getElementById('vDays').innerHTML       = daysPill(days, w.status);
    document.getElementById('vNotes').textContent    = w.notes?.trim() || '—';

    const claimBtn = document.getElementById('btnViewToClaim');
    if (w.status === 'active') {
        claimBtn.style.display = 'inline-flex';
        claimBtn.onclick = () => { viewModal.hide(); openClaimModal(w); };
    } else {
        claimBtn.style.display = 'none';
    }

    viewModal.show();
}

// ── Claim modal ───────────────────────────────────────────
function openClaimModal(w, prefillOld = null, prefillErrors = null) {
    claimForm.reset();
    resetFormErrors();

    document.getElementById('claimId').value         = w.id;
    document.getElementById('cProduct').textContent  = w.product_name;
    document.getElementById('cCustomer').textContent = w.customer_name;
    document.getElementById('cQty').textContent      = w.quantity;
    document.getElementById('cEnd').textContent      = fmtDate(w.warranty_end);
    document.getElementById('cQtyReturn').textContent = w.quantity;

    if (prefillOld?.notes) {
        document.getElementById('fieldNotes').value = prefillOld.notes;
    }
    if (prefillErrors) showFormErrors(prefillErrors);

    claimModal.show();
}

// ── Reopen on redirect-back (mirrors customer page) ───────
if (reopenModal === 'claim' && reopenId !== null) {
    const w = allWarranties.find(x => x.id === reopenId);
    if (w) openClaimModal(w, serverOld, serverErrors);
}

// ── Auto-dismiss success banner ───────────────────────────
const successAlert = document.getElementById('successAlert');
if (successAlert) {
    setTimeout(() => successAlert.remove(), 4000);
}

// ── Events ────────────────────────────────────────────────
searchInput.addEventListener('input',   applyFilters);
filterStatus.addEventListener('change', applyFilters);

// ── Sidebar ───────────────────────────────────────────────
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