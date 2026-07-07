<?php
require_once '../includes/session.php';
require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';

$_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));

$catStmt = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$prodStmt = $pdo->query("
    SELECT p.id, p.name, p.sku, p.barcode, p.selling_price, p.image, p.status,
           c.id AS category_id, c.name AS category_name,
           COALESCE(i.stock, 0) AS stock
    FROM products p
    JOIN categories c ON p.category_id = c.id
    LEFT JOIN inventory i ON i.product_id = p.id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
");
$products = $prodStmt->fetchAll(PDO::FETCH_ASSOC);

$custStmt = $pdo->query("SELECT id, first_name, last_name, phone FROM customers ORDER BY first_name ASC, last_name ASC");
$customers = $custStmt->fetchAll(PDO::FETCH_ASSOC);

$partialStmt = $pdo->query("
    SELECT s.id, s.receipt_number, s.total, s.balance, s.sale_date,
           CONCAT(c.first_name, ' ', c.last_name) AS customer_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    WHERE s.payment_status = 'partial' AND s.balance > 0
    ORDER BY s.sale_date DESC
");
$partialSales = $partialStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS - Retail Management System</title>
    <link rel="stylesheet" href="../assets/css/bootstrap.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/pos.css">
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
                        <h1>Point of Sale (POS)</h1>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button class="btn btn-sm btn-outline-warning position-relative" id="btnOpenRecordPayment">
                        <i class="bi bi-cash-coin"></i> Record Payment
                        <?php if (count($partialSales) > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                <?= count($partialSales) ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                </div>
            </div>

            <div class="pos-container">
                <div class="pos-left">
                    <div class="pos-search-wrapper mb-2">
                        <input type="text" id="posSearch" class="form-control form-control-lg pe-5"
                               placeholder="Search by name, SKU or scan barcode (Enter to scan)..." autofocus>
                        <i class="bi bi-qr-code-scan barcode-icon" id="btnBarcodeSim" title="Barcode Simulator"></i>
                    </div>

                    <div class="pos-categories" id="categoriesContainer">
                        <div class="cat-tab active" data-category-id="all">All Items</div>
                        <?php foreach ($categories as $cat): ?>
                            <div class="cat-tab" data-category-id="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pos-grid-scroll">
                        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-2" id="productsGrid"></div>
                        <div class="pos-grid-footer">
                            <div class="pos-result-count" id="posResultCount"></div>
                            <ul class="pagination-custom" id="posPaginationControls"></ul>
                        </div>
                    </div>
                </div>

                <div class="pos-right">
                    <div class="cart-header">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="m-0 fw-bold"><i class="bi bi-cart3 me-1" style="color:#882727"></i> Current Sale</h5>
                            <button class="btn btn-sm btn-outline-danger" id="btnClearSale">
                                <i class="bi bi-trash"></i> Clear
                            </button>
                        </div>
                        <select class="form-select form-select-sm" id="customerSelect">
                            <option value="">— Select Customer —</option>
                            <?php foreach ($customers as $cust): ?>
                                <option value="<?= $cust['id'] ?>">
                                    <?= htmlspecialchars($cust['first_name'] . ' ' . $cust['last_name']) ?>
                                    <?= $cust['phone'] ? '(' . htmlspecialchars($cust['phone']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="cart-items-wrapper" id="cartItemsWrapper">
                        <div class="text-center text-muted py-4" id="cartEmptyState">
                            <i class="bi bi-cart-x fs-1 d-block mb-2"></i>
                            Cart is empty. Click a product to add.
                        </div>
                    </div>

                    <div class="cart-totals">
                        <div class="totals-row grand-total" style="border-top:none; padding-top:0;">
                            <span>Total</span><span id="lblTotal">₱0.00</span>
                        </div>

                        <div class="pos-input-group">
                            <label for="selectPaymentType">Payment Type</label>
                            <select id="selectPaymentType" class="form-select">
                                <option value="full">Full Payment</option>
                                <option value="down_payment">Down Payment</option>
                            </select>
                        </div>

                        <div class="pos-input-group d-none" id="downPaymentGroup">
                            <label for="inputDownPayment">Down Amt (₱)</label>
                            <input type="number" id="inputDownPayment" class="form-control" placeholder="Amount to pay now" min="0" step="any">
                        </div>

                        <div class="pos-input-group">
                            <label for="selectPaymentMethod">Method</label>
                            <select id="selectPaymentMethod" class="form-select">
                                <option value="cash">Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="credit_card">Credit Card</option>
                                <option value="debit_card">Debit Card</option>
                            </select>
                        </div>

                        <div class="pos-input-group d-none" id="referenceNumberGroup">
                            <label for="inputReferenceNumber">Ref. No.</label>
                            <input type="text" id="inputReferenceNumber" class="form-control" placeholder="Reference code">
                        </div>

                        <div id="fullPaymentFields">
                            <div class="pos-input-group">
                                <label for="inputPaymentAmount">Amount (₱)</label>
                                <input type="number" id="inputPaymentAmount" class="form-control" placeholder="Cash tendered" min="0" step="any">
                            </div>
                            <div class="totals-row fw-bold mt-1 pt-1 border-top">
                                <span>Change</span>
                                <span class="text-success fs-6" id="lblChange">₱0.00</span>
                            </div>
                        </div>

                        <div class="totals-row fw-bold d-none" id="balanceRow">
                            <span>Balance Due</span>
                            <span class="text-danger" id="lblBalanceDue">₱0.00</span>
                        </div>
                    </div>

                    <div class="cart-footer-btns">
                        <button class="btn-pos-action btn-pay-f5" id="btnPayCheckout">
                            <i class="bi bi-wallet2"></i> Pay (F5)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="clearSaleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <div style="width:36px;height:36px;border-radius:50%;background:#fee2e2;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <i class="bi bi-trash text-danger"></i>
                    </div>
                    <h5 class="modal-title fw-bold mb-0">Clear Sale?</h5>
                </div>
            </div>
            <div class="modal-body pt-2 pb-2">
                <p class="text-muted small mb-0">All items in the current cart will be removed. This cannot be undone.</p>
            </div>
            <div class="modal-footer border-0 pt-0 gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger flex-fill" id="btnConfirmClear">Clear Cart</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="posAlertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <div class="d-flex align-items-center gap-2" id="posAlertIconWrap">
                    <div id="posAlertIconCircle" style="width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:#fee2e2;">
                        <i id="posAlertIcon" class="bi bi-exclamation-triangle text-danger"></i>
                    </div>
                    <h5 class="modal-title fw-bold mb-0" id="posAlertTitle">Notice</h5>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2 pb-2">
                <p class="text-muted small mb-0" id="posAlertMessage"></p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-custom px-4" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="receiptModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:400px">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-check-circle-fill text-success me-1"></i> Sale Completed!</h5>
                <button type="button" class="btn-close" id="receiptModalCloseX" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="receipt-body" id="receiptPrintArea">
                    <div class="receipt-header">
                        <div class="receipt-title">ETLC Home FurniCorp</div>
                        <div style="font-size:0.73rem">123 FurniCorp Plaza, Metro Manila</div>
                        <div class="receipt-divider"></div>
                        <div style="font-size:0.78rem;font-weight:bold;text-transform:uppercase">SALES RECEIPT</div>
                    </div>
                    <div style="font-size:0.78rem;margin-bottom:8px">
                        <div class="receipt-row"><span>Receipt #:</span><span id="recNo" style="font-weight:bold">-</span></div>
                        <div class="receipt-row"><span>Date:</span><span id="recDate">-</span></div>
                        <div class="receipt-row"><span>Cashier:</span><span id="recCashier">-</span></div>
                        <div class="receipt-row"><span>Customer:</span><span id="recCustomer">-</span></div>
                    </div>
                    <div class="receipt-divider"></div>
                    <div id="receiptItemsContainer"></div>
                    <div class="receipt-divider"></div>
                    <div style="font-size:0.83rem;font-weight:600">
                        <div class="receipt-row" style="font-size:0.95rem;font-weight:bold"><span>TOTAL:</span><span id="recTotal">₱0.00</span></div>
                        <div class="receipt-divider"></div>
                        <div class="receipt-row"><span>Payment Type:</span><span id="recPaymentType" style="text-transform:uppercase">-</span></div>
                        <div class="receipt-row"><span>Method:</span><span id="recMethod">-</span></div>
                        <div class="receipt-row"><span>Amount Paid:</span><span id="recAmountPaid">₱0.00</span></div>
                        <div class="receipt-row" id="recChangeRow"><span>Change:</span><span id="recChange">₱0.00</span></div>
                        <div class="receipt-row text-danger d-none" id="recBalanceRow"><span>Balance Due:</span><span id="recBalance">₱0.00</span></div>
                    </div>
                    <div class="receipt-divider" style="margin-top:12px"></div>
                    <div class="text-center" style="font-size:0.72rem;margin-top:8px">
                        Thank you for shopping with us!<br>Please keep this receipt for warranty.
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button class="btn btn-outline-secondary btn-sm" id="btnReceiptPrint"><i class="bi bi-printer me-1"></i> Print</button>
                <button class="btn btn-custom btn-sm px-4" id="btnReceiptClose">Done (Esc)</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content form-modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-cash-coin me-1"></i> Record Additional Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- List of partial sales -->
                <div id="partialSalesSection">
                    <p class="text-muted small mb-3">Select a sale with outstanding balance to record a payment:</p>
                    <?php if (empty($partialSales)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-check-circle fs-2 d-block mb-2 text-success"></i>
                            No outstanding balances found.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive mb-3">
                            <table class="product-table w-100">
                                <thead>
                                    <tr>
                                        <th>Receipt #</th>
                                        <th>Customer</th>
                                        <th>Sale Date</th>
                                        <th>Total</th>
                                        <th>Balance</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($partialSales as $ps): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= htmlspecialchars($ps['receipt_number']) ?></td>
                                            <td><?= htmlspecialchars($ps['customer_name'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars(date('M d, Y', strtotime($ps['sale_date']))) ?></td>
                                            <td>₱<?= number_format($ps['total'], 2) ?></td>
                                            <td class="fw-bold text-danger">₱<?= number_format($ps['balance'], 2) ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-custom py-0 px-2 btn-select-sale"
                                                    data-sale-id="<?= $ps['id'] ?>"
                                                    data-receipt="<?= htmlspecialchars($ps['receipt_number']) ?>"
                                                    data-customer="<?= htmlspecialchars($ps['customer_name'] ?? 'N/A') ?>"
                                                    data-balance="<?= $ps['balance'] ?>">
                                                    Pay
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="paymentFormSection" class="d-none">
                    <div class="alert alert-info py-2 small mb-3" id="paymentSaleInfo"></div>
                    <div id="paymentFormError" class="alert alert-danger py-2 small d-none"></div>
                    <input type="hidden" id="paymentSaleId" value="">
                    <input type="hidden" id="paymentMaxBalance" value="">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label-custom">Payment Amount (₱) <span class="req">*</span></label>
                            <input type="number" id="paymentAmountInput" class="form-control" min="0.01" step="any" placeholder="Enter amount">
                        </div>
                        <div class="col-12">
                            <label class="form-label-custom">Payment Method <span class="req">*</span></label>
                            <select id="paymentMethodInput" class="form-select">
                                <option value="cash">Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="credit_card">Credit Card</option>
                                <option value="debit_card">Debit Card</option>
                            </select>
                        </div>
                        <div class="col-12" id="paymentRefGroup">
                            <label class="form-label-custom">Reference / Auth Number</label>
                            <input type="text" id="paymentRefInput" class="form-control" placeholder="Reference code (required for digital)">
                        </div>
                    </div>
                    <div class="mt-3 d-flex gap-2">
                        <button class="btn btn-secondary btn-sm" id="btnBackToSaleList">← Back</button>
                        <button class="btn btn-custom btn-sm px-4" id="btnSubmitPayment">
                            <i class="bi bi-check-lg me-1"></i> Record Payment
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="barcodeSimModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-qr-code-scan"></i> Barcode Simulator</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Click a barcode/SKU to simulate a scan:</p>
                <div class="list-group list-group-flush" id="barcodeSimList" style="max-height:250px;overflow-y:auto;"></div>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/bootstrap.min.js"></script>
<script>
const allProducts  = <?= json_encode($products) ?>;
const allCustomers = <?= json_encode($customers) ?>;
const csrfToken    = "<?= $_SESSION['csrf_token'] ?>";

let cart = [];
let activeCategoryId = 'all';
let searchQuery  = '';
let currentPage  = 1;
const PAGE_SIZE  = 8;

const productsGrid        = document.getElementById('productsGrid');
const categoriesContainer = document.getElementById('categoriesContainer');
const posSearch           = document.getElementById('posSearch');
const paginationEl        = document.getElementById('posPaginationControls');
const posResultCount      = document.getElementById('posResultCount');
const cartItemsWrapper    = document.getElementById('cartItemsWrapper');
const cartEmptyState      = document.getElementById('cartEmptyState');
const customerSelect      = document.getElementById('customerSelect');
const selectPaymentType   = document.getElementById('selectPaymentType');
const selectPaymentMethod = document.getElementById('selectPaymentMethod');
const referenceNumberGroup  = document.getElementById('referenceNumberGroup');
const inputReferenceNumber  = document.getElementById('inputReferenceNumber');
const inputPaymentAmount  = document.getElementById('inputPaymentAmount');
const inputDownPayment    = document.getElementById('inputDownPayment');
const downPaymentGroup    = document.getElementById('downPaymentGroup');
const balanceRow          = document.getElementById('balanceRow');
const fullPaymentFields   = document.getElementById('fullPaymentFields');
const lblTotal            = document.getElementById('lblTotal');
const lblChange           = document.getElementById('lblChange');
const lblBalanceDue       = document.getElementById('lblBalanceDue');

const receiptModal        = new bootstrap.Modal(document.getElementById('receiptModal'));
const barcodeSimModal     = new bootstrap.Modal(document.getElementById('barcodeSimModal'));
const recordPaymentModal  = new bootstrap.Modal(document.getElementById('recordPaymentModal'));
const clearSaleModal      = new bootstrap.Modal(document.getElementById('clearSaleModal'));
const posAlertModal       = new bootstrap.Modal(document.getElementById('posAlertModal'));

function fmt(n) {
    return '₱' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function showAlert(message, title = 'Notice', type = 'error') {
    const iconCircle = document.getElementById('posAlertIconCircle');
    const icon       = document.getElementById('posAlertIcon');
    const titleEl    = document.getElementById('posAlertTitle');
    const msgEl      = document.getElementById('posAlertMessage');

    if (type === 'error') {
        iconCircle.style.background = '#fee2e2';
        icon.className = 'bi bi-exclamation-triangle text-danger';
    } else if (type === 'warning') {
        iconCircle.style.background = '#fef3c7';
        icon.className = 'bi bi-exclamation-circle text-warning';
    } else {
        iconCircle.style.background = '#dbeafe';
        icon.className = 'bi bi-info-circle text-primary';
    }

    titleEl.textContent = title;
    msgEl.textContent   = message;
    posAlertModal.show();
}

function showSuccessAlert(message) {
    const existing = document.getElementById('posSuccessToast');
    if (existing) existing.remove();

    const el = document.createElement('div');
    el.id        = 'posSuccessToast';
    el.className = 'alert-success-custom';
    el.innerHTML = `<i class="bi bi-check-circle"></i> ${message}`;
    document.body.appendChild(el);

    setTimeout(() => {
        el.classList.add('hiding');
        setTimeout(() => el.remove(), 350);
    }, 3500);
}

function updateDateTime() {
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const now = new Date();
    document.getElementById('topbarDateTime').innerHTML =
        `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()} &nbsp;|&nbsp; ${now.toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',second:'2-digit'})}`;
}
setInterval(updateDateTime, 1000);
updateDateTime();

function getFiltered() {
    return allProducts.filter(p => {
        const catOk = activeCategoryId === 'all' || p.category_id == activeCategoryId;
        const q = searchQuery.trim().toLowerCase();
        const searchOk = !q ||
            p.name.toLowerCase().includes(q) ||
            (p.sku && p.sku.toLowerCase().includes(q)) ||
            (p.barcode && p.barcode.toLowerCase().includes(q));
        return catOk && searchOk;
    });
}

function renderProductsGrid() {
    const filtered   = getFiltered();
    const total      = filtered.length;
    const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    currentPage = Math.min(currentPage, totalPages);
    const start     = (currentPage - 1) * PAGE_SIZE;
    const pageItems = filtered.slice(start, start + PAGE_SIZE);

    productsGrid.innerHTML = '';

    if (pageItems.length === 0) {
        productsGrid.innerHTML = `<div class="col-12 text-center py-5 text-muted"><i class="bi bi-search fs-2 d-block mb-2"></i>No products match.</div>`;
        renderPagination(1, 0);
        return;
    }

    pageItems.forEach(p => {
        const stock = parseInt(p.stock);
        let stockClass = 'stock-high', stockText = `Stock: ${stock}`;
        if (stock === 0)      { stockClass = 'stock-out'; stockText = 'Out of Stock'; }
        else if (stock <= 5)  { stockClass = 'stock-low'; stockText = `Stock: ${stock} (Low)`; }

        let imgHtml = '';
        if (p.image) {
            const src = p.image.startsWith('assets') ? '../' + p.image : p.image;
            imgHtml = `<img src="${src}" alt="${p.name}" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">`;
        }
        const initials = p.name.split(' ').map(n => n[0]).join('').substring(0,3).toUpperCase();
        const col = document.createElement('div');
        col.className = 'col';
        col.innerHTML = `
            <div class="product-pos-card${stock===0?' disabled':''}" data-pid="${p.id}">
                ${stock===0?'<div class="out-of-stock-overlay">Out of Stock</div>':''}
                <div class="product-pos-image-container">
                    ${imgHtml}
                    <div class="product-pos-placeholder" style="${p.image?'display:none':''}">
                        ${initials}<span>${p.sku||''}</span>
                    </div>
                </div>
                <div class="product-pos-body">
                    <div class="product-pos-title" title="${p.name}">${p.name}</div>
                    <div class="product-pos-price">₱${parseFloat(p.selling_price).toLocaleString('en-US',{minimumFractionDigits:2})}</div>
                    <div class="product-pos-stock ${stockClass}">${stockText}</div>
                </div>
            </div>`;
        if (stock > 0) {
            col.querySelector('.product-pos-card').addEventListener('click', () => addToCart(p));
        }
        productsGrid.appendChild(col);
    });

    renderPagination(totalPages, total, start);
}

function renderPagination(totalPages, total, start) {
    paginationEl.innerHTML = '';

    if (total !== undefined) {
        posResultCount.textContent = total === 0
            ? 'No results'
            : `Showing ${start+1}–${Math.min(start+PAGE_SIZE, total)} of ${total}`;
    }

    const makeBtn = (label, page, opts = {}) => {
        const li  = document.createElement('li');
        const btn = document.createElement('button');
        btn.innerHTML = label;
        if (opts.active)   btn.classList.add('active');
        if (opts.disabled) btn.disabled = true;
        btn.addEventListener('click', () => { currentPage = page; renderProductsGrid(); });
        li.appendChild(btn);
        return li;
    };

    paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-left"></i>', currentPage - 1, { disabled: currentPage === 1 }));

    const pagesToShow = new Set([1, totalPages, currentPage, currentPage-1, currentPage+1]);
    let lastShown = 0;
    for (let pg = 1; pg <= totalPages; pg++) {
        if (!pagesToShow.has(pg)) continue;
        if (pg - lastShown > 1) {
            const li = document.createElement('li');
            li.className = 'ellipsis'; li.textContent = '…';
            paginationEl.appendChild(li);
        }
        paginationEl.appendChild(makeBtn(pg, pg, { active: pg === currentPage }));
        lastShown = pg;
    }

    paginationEl.appendChild(makeBtn('<i class="bi bi-chevron-right"></i>', currentPage + 1, { disabled: currentPage === totalPages }));
}

function addToCart(product) {
    const existing = cart.find(i => i.product_id === product.id);
    const stock    = parseInt(product.stock);
    if (existing) {
        if (existing.qty < stock) existing.qty++;
        else { showAlert(`Max stock reached (${stock} units).`, 'Stock Limit', 'warning'); return; }
    } else {
        cart.push({
            product_id: product.id,
            name: product.name,
            sku: product.sku,
            selling_price: parseFloat(product.selling_price),
            image: product.image,
            qty: 1,
            stock
        });
    }
    renderCart();
    cartItemsWrapper.scrollTop = cartItemsWrapper.scrollHeight;
}

function updateCartQty(productId, qty) {
    const item = cart.find(i => i.product_id === productId);
    if (!item) return;
    qty = parseInt(qty);
    if (isNaN(qty) || qty <= 0) { removeFromCart(productId); return; }
    if (qty > item.stock) {
        showAlert(`Only ${item.stock} unit(s) available for this item.`, 'Stock Limit', 'warning');
        item.qty = item.stock;
    } else {
        item.qty = qty;
    }
    renderCart();
}

function removeFromCart(productId) {
    cart = cart.filter(i => i.product_id !== productId);
    renderCart();
}

function renderCart() {
    cartItemsWrapper.innerHTML = '';
    if (cart.length === 0) {
        cartEmptyState.style.display = 'block';
        calculateTotals();
        return;
    }
    cartEmptyState.style.display = 'none';
    cart.forEach(item => {
        const total = item.selling_price * item.qty;
        let imgHtml = '';
        if (item.image) {
            const src = item.image.startsWith('assets') ? '../' + item.image : item.image;
            imgHtml = `<img src="${src}" class="cart-item-img" alt="${item.name}">`;
        } else {
            const initials = item.name.split(' ').map(n=>n[0]).join('').substring(0,2).toUpperCase();
            imgHtml = `<div class="cart-item-img-placeholder">${initials}</div>`;
        }
        const row = document.createElement('div');
        row.className = 'cart-item-row';
        row.innerHTML = `
            ${imgHtml}
            <div class="cart-item-info">
                <div class="cart-item-name" title="${item.name}">${item.name}</div>
                <div class="cart-item-sku">${item.sku||'N/A'}</div>
                <div class="cart-item-price">₱${item.selling_price.toLocaleString('en-US',{minimumFractionDigits:2})}</div>
            </div>
            <div class="cart-qty-ctrl">
                <button class="qty-minus" type="button"><i class="bi bi-dash"></i></button>
                <input type="text" class="qty-input" value="${item.qty}">
                <button class="qty-plus" type="button"><i class="bi bi-plus"></i></button>
            </div>
            <div class="cart-item-total">₱${total.toLocaleString('en-US',{minimumFractionDigits:2})}</div>
            <i class="bi bi-x-circle cart-item-remove"></i>`;
        row.querySelector('.qty-minus').addEventListener('click', () => updateCartQty(item.product_id, item.qty - 1));
        row.querySelector('.qty-plus').addEventListener('click',  () => updateCartQty(item.product_id, item.qty + 1));
        const inp = row.querySelector('.qty-input');
        inp.addEventListener('change', e => updateCartQty(item.product_id, e.target.value));
        inp.addEventListener('keydown', e => { if (e.key === 'Enter') e.target.blur(); });
        row.querySelector('.cart-item-remove').addEventListener('click', () => removeFromCart(item.product_id));
        cartItemsWrapper.appendChild(row);
    });
    calculateTotals();
}

let currentTotal = 0;

function calculateTotals() {
    currentTotal = cart.reduce((s, i) => s + i.selling_price * i.qty, 0);
    lblTotal.textContent = fmt(currentTotal);
    updatePaymentUI();
}

function updatePaymentUI() {
    const isDown = selectPaymentType.value === 'down_payment';

    downPaymentGroup.classList.toggle('d-none', !isDown);
    balanceRow.classList.toggle('d-none', !isDown);
    fullPaymentFields.classList.toggle('d-none', isDown);

    if (isDown) {
        const paid = parseFloat(inputDownPayment.value) || 0;
        const bal  = Math.max(0, currentTotal - paid);
        lblBalanceDue.textContent = fmt(bal);
    } else {
        const paid   = parseFloat(inputPaymentAmount.value) || 0;
        const change = paid - currentTotal;
        if (paid >= currentTotal && cart.length > 0 && change >= 0) {
            lblChange.textContent = fmt(change);
            lblChange.className   = 'text-success fs-6';
        } else {
            lblChange.textContent = '₱0.00';
            lblChange.className   = 'text-muted fs-6';
        }
    }
}

inputPaymentAmount.addEventListener('input', updatePaymentUI);
inputDownPayment.addEventListener('input',   updatePaymentUI);
selectPaymentType.addEventListener('change', updatePaymentUI);

selectPaymentMethod.addEventListener('change', () => {
    const m = selectPaymentMethod.value;
    referenceNumberGroup.classList.toggle('d-none', m === 'cash');
    if (m === 'cash') inputReferenceNumber.value = '';
});

posSearch.addEventListener('input', e => {
    searchQuery = e.target.value;
    currentPage = 1;
    renderProductsGrid();
});

posSearch.addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    const q = posSearch.value.trim().toLowerCase();
    if (!q) return;
    const match = allProducts.find(p =>
        (p.sku && p.sku.toLowerCase() === q) ||
        (p.barcode && p.barcode.toLowerCase() === q)
    ) || allProducts.find(p => p.name.toLowerCase() === q);

    if (match && parseInt(match.stock) > 0) {
        addToCart(match);
        posSearch.value = '';
        searchQuery = '';
        currentPage = 1;
        renderProductsGrid();
        playBeep();
    } else {
        showAlert(`No active product found for: "${posSearch.value}"`, 'Not Found', 'warning');
    }
});

function playBeep() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator(), gain = ctx.createGain();
        osc.connect(gain); gain.connect(ctx.destination);
        osc.type = 'sine'; osc.frequency.setValueAtTime(1200, ctx.currentTime);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        osc.start(); osc.stop(ctx.currentTime + 0.08);
    } catch(e) {}
}

categoriesContainer.addEventListener('click', e => {
    const tab = e.target.closest('.cat-tab');
    if (!tab) return;
    categoriesContainer.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
    tab.classList.add('active');
    activeCategoryId = tab.dataset.categoryId;
    currentPage = 1;
    renderProductsGrid();
});

document.getElementById('btnBarcodeSim').addEventListener('click', () => {
    const list = document.getElementById('barcodeSimList');
    list.innerHTML = '';
    allProducts.forEach(p => {
        const code = p.barcode || p.sku;
        if (!code) return;
        const btn = document.createElement('button');
        btn.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center small';
        btn.type = 'button';
        btn.innerHTML = `<div><strong class="d-block">${p.name}</strong><span class="text-muted">${code}</span></div><span class="badge bg-secondary rounded-pill">${p.stock} in stock</span>`;
        btn.addEventListener('click', () => {
            posSearch.value = code;
            barcodeSimModal.hide();
            posSearch.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }));
        });
        list.appendChild(btn);
    });
    barcodeSimModal.show();
});

function clearSale() {
    cart = [];
    inputPaymentAmount.value = '';
    inputDownPayment.value   = '';
    customerSelect.value     = '';
    selectPaymentType.value  = 'full';
    selectPaymentMethod.value = 'cash';
    inputReferenceNumber.value = '';
    referenceNumberGroup.classList.add('d-none');
    downPaymentGroup.classList.add('d-none');
    balanceRow.classList.add('d-none');
    fullPaymentFields.classList.remove('d-none');
    renderCart();
    posSearch.focus();
}

document.getElementById('btnClearSale').addEventListener('click', () => {
    if (cart.length === 0) return; // nothing to clear
    clearSaleModal.show();
});

document.getElementById('btnConfirmClear').addEventListener('click', () => {
    clearSaleModal.hide();
    clearSale();
});

function triggerCheckout() {
    if (cart.length === 0) { showAlert('Cart is empty. Add items before checking out.', 'Empty Cart', 'warning'); return; }

    const isDown     = selectPaymentType.value === 'down_payment';
    const paymentAmt = isDown ? parseFloat(inputDownPayment.value) : parseFloat(inputPaymentAmount.value);
    const method     = selectPaymentMethod.value;
    const refNo      = inputReferenceNumber.value.trim();

    if (isDown && (isNaN(paymentAmt) || paymentAmt <= 0)) {
        showAlert('Enter a valid down payment amount.', 'Missing Amount', 'error');
        inputDownPayment.focus();
        return;
    }
    if (!isDown && (isNaN(paymentAmt) || paymentAmt < currentTotal)) {
        showAlert(`Insufficient payment. Total is ${fmt(currentTotal)}.`, 'Insufficient Payment', 'error');
        inputPaymentAmount.focus();
        return;
    }
    if (method !== 'cash' && !refNo) {
        showAlert('A reference number is required for digital payments.', 'Reference Required', 'error');
        inputReferenceNumber.focus();
        return;
    }

    const payBtn = document.getElementById('btnPayCheckout');
    const orig   = payBtn.innerHTML;
    payBtn.disabled = true;
    payBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Processing…`;

    fetch('action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            csrf_token:       csrfToken,
            action:           'checkout',
            customer_id:      customerSelect.value,
            payment_type:     selectPaymentType.value,
            payment_method:   method,
            reference_number: refNo,
            payment_amount:   paymentAmt,
            items:            cart
        })
    })
    .then(r => r.json())
    .then(data => {
        payBtn.disabled = false;
        payBtn.innerHTML = orig;
        if (data.status === 'success') {
            displayReceipt(data.sale, data.receipt_items, paymentAmt, data.cashier);
            updateLocalStock(data.updated_stocks);
            clearSale();
            // Show success toast after a brief delay so receipt modal is visible first
            setTimeout(() => showSuccessAlert('Sale recorded successfully — receipt ready.'), 400);
        } else {
            showAlert(data.message || 'An unknown error occurred.', 'Checkout Failed', 'error');
        }
    })
    .catch(() => {
        payBtn.disabled = false;
        payBtn.innerHTML = orig;
        showAlert('Network error — checkout failed. Please try again.', 'Connection Error', 'error');
    });
}

document.getElementById('btnPayCheckout').addEventListener('click', triggerCheckout);
document.addEventListener('keydown', e => {
    if (e.key === 'F5') { e.preventDefault(); triggerCheckout(); }
    if (e.key === 'Escape' && document.getElementById('receiptModal').classList.contains('show')) {
        receiptModal.hide(); posSearch.focus();
    }
});

function displayReceipt(sale, items, paidAmt, cashier) {
    document.getElementById('recNo').textContent      = sale.receipt_number;
    document.getElementById('recDate').textContent    = sale.sale_date;
    document.getElementById('recCashier').textContent = cashier;

    const cust = allCustomers.find(c => c.id == sale.customer_id);
    document.getElementById('recCustomer').textContent = cust
        ? `${cust.first_name} ${cust.last_name}` : 'N/A';

    const container = document.getElementById('receiptItemsContainer');
    container.innerHTML = '';
    items.forEach(it => {
        const d = document.createElement('div');
        d.className = 'receipt-item';
        d.innerHTML = `<div style="font-weight:bold">${it.name}</div>
            <div class="receipt-item-details">
                <span>${it.quantity} × ₱${parseFloat(it.price).toFixed(2)}</span>
                <span>₱${parseFloat(it.subtotal).toFixed(2)}</span>
            </div>`;
        container.appendChild(d);
    });

    document.getElementById('recTotal').textContent       = `₱${parseFloat(sale.total).toFixed(2)}`;
    document.getElementById('recPaymentType').textContent = sale.payment_type === 'down_payment' ? 'DOWN PAYMENT' : 'FULL';
    document.getElementById('recMethod').textContent      = sale.payment_method.toUpperCase();
    document.getElementById('recAmountPaid').textContent  = `₱${paidAmt.toFixed(2)}`;

    const isDown = sale.payment_type === 'down_payment';
    document.getElementById('recChangeRow').classList.toggle('d-none', isDown);
    document.getElementById('recBalanceRow').classList.toggle('d-none', !isDown);

    if (isDown) {
        document.getElementById('recBalance').textContent = `₱${parseFloat(sale.balance).toFixed(2)}`;
    } else {
        document.getElementById('recChange').textContent = `₱${(paidAmt - parseFloat(sale.total)).toFixed(2)}`;
    }

    receiptModal.show();
}

function updateLocalStock(stocks) {
    if (!stocks) return;
    Object.entries(stocks).forEach(([pid, newStock]) => {
        const p = allProducts.find(x => x.id == pid);
        if (p) p.stock = newStock;
    });
    renderProductsGrid();
}

document.getElementById('btnReceiptPrint').addEventListener('click', () => {
    const content = document.getElementById('receiptPrintArea').innerHTML;
    const pw = window.open('', '_blank', 'width=400,height=600');
    pw.document.write(`<html><head><title>Receipt</title><style>
        body{font-family:'Courier New',monospace;font-size:12px;color:#000;padding:10px}
        .receipt-header{text-align:center;margin-bottom:10px}
        .receipt-title{font-weight:bold;font-size:14px}
        .receipt-divider{border-top:1px dashed #000;margin:6px 0}
        .receipt-row{display:flex;justify-content:space-between}
        .receipt-item{margin-bottom:5px}
        .receipt-item-details{display:flex;justify-content:space-between;padding-left:10px;font-size:11px}
        .text-center{text-align:center}
    </style></head><body onload="window.print();window.close();">${content}</body></html>`);
    pw.document.close();
});

const closeReceipt = () => { receiptModal.hide(); posSearch.focus(); };
document.getElementById('btnReceiptClose').addEventListener('click', closeReceipt);
document.getElementById('receiptModalCloseX').addEventListener('click', closeReceipt);

document.getElementById('btnOpenRecordPayment').addEventListener('click', () => {
    document.getElementById('partialSalesSection').classList.remove('d-none');
    document.getElementById('paymentFormSection').classList.add('d-none');
    recordPaymentModal.show();
});

document.querySelectorAll('.btn-select-sale').forEach(btn => {
    btn.addEventListener('click', () => {
        const saleId   = btn.dataset.saleId;
        const receipt  = btn.dataset.receipt;
        const customer = btn.dataset.customer;
        const balance  = parseFloat(btn.dataset.balance);

        document.getElementById('paymentSaleId').value     = saleId;
        document.getElementById('paymentMaxBalance').value = balance;
        document.getElementById('paymentAmountInput').value = '';
        document.getElementById('paymentRefInput').value    = '';
        document.getElementById('paymentMethodInput').value = 'cash';
        document.getElementById('paymentRefGroup').classList.remove('d-none');
        document.getElementById('paymentFormError').classList.add('d-none');
        document.getElementById('paymentSaleInfo').innerHTML =
            `<strong>${receipt}</strong> — ${customer}<br>Outstanding balance: <strong class="text-danger">₱${balance.toFixed(2)}</strong>`;

        document.getElementById('partialSalesSection').classList.add('d-none');
        document.getElementById('paymentFormSection').classList.remove('d-none');
    });
});

document.getElementById('paymentMethodInput').addEventListener('change', function() {
    document.getElementById('paymentRefGroup').classList.toggle('d-none', this.value === 'cash');
});

document.getElementById('btnBackToSaleList').addEventListener('click', () => {
    document.getElementById('partialSalesSection').classList.remove('d-none');
    document.getElementById('paymentFormSection').classList.add('d-none');
});

document.getElementById('btnSubmitPayment').addEventListener('click', () => {
    const saleId  = document.getElementById('paymentSaleId').value;
    const balance = parseFloat(document.getElementById('paymentMaxBalance').value);
    const amount  = parseFloat(document.getElementById('paymentAmountInput').value);
    const method  = document.getElementById('paymentMethodInput').value;
    const refNo   = document.getElementById('paymentRefInput').value.trim();
    const errEl   = document.getElementById('paymentFormError');

    errEl.classList.add('d-none');

    if (isNaN(amount) || amount <= 0) { errEl.textContent = 'Enter a valid amount.'; errEl.classList.remove('d-none'); return; }
    if (amount > balance) { errEl.textContent = `Amount cannot exceed balance of ₱${balance.toFixed(2)}.`; errEl.classList.remove('d-none'); return; }
    if (method !== 'cash' && !refNo) { errEl.textContent = 'Reference number is required.'; errEl.classList.remove('d-none'); return; }

    const btn  = document.getElementById('btnSubmitPayment');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Processing…`;

    fetch('action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            csrf_token:       csrfToken,
            action:           'record_payment',
            sale_id:          saleId,
            amount:           amount,
            payment_method:   method,
            reference_number: refNo
        })
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = orig;
        if (data.status === 'success') {
            recordPaymentModal.hide();
            const msg = data.new_status === 'paid'
                ? `Payment of ₱${amount.toFixed(2)} recorded — sale is now fully paid.`
                : `Payment of ₱${amount.toFixed(2)} recorded. Remaining balance: ₱${parseFloat(data.new_balance).toFixed(2)}`;
            showSuccessAlert(msg);
            setTimeout(() => location.reload(), 2000);
        } else {
            errEl.textContent = data.message || 'Error recording payment.';
            errEl.classList.remove('d-none');
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = orig;
        errEl.textContent = 'Network error. Please try again.';
        errEl.classList.remove('d-none');
    });
});

const sidebar   = document.getElementById('sidebar');
const overlay   = document.getElementById('sidebarOverlay');
const toggleBtn = document.getElementById('sidebarToggle');
function toggleSidebar() { sidebar.classList.toggle('show'); overlay.classList.toggle('show'); }
toggleBtn.addEventListener('click', toggleSidebar);
overlay.addEventListener('click', toggleSidebar);

renderProductsGrid();
</script>
</body>
</html>