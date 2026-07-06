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
    'stockin'  => 'Stock added successfully.',
    'stockout' => 'Stock updated successfully.',
    'deleted'  => 'Inventory record deleted successfully.',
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
        i.quantity,
        p.name AS product
    FROM inventory i
    LEFT JOIN products p ON p.id = i.product_id
    ORDER BY i.id DESC
";
$inventoryStmt = $pdo->query($inventorySql);
$rows = $inventoryStmt->fetchAll(PDO::FETCH_ASSOC);

$inventory = [];
foreach ($rows as $r) {
    $inventory[] = [
        'id'         => (int) $r['id'],
        'product_id' => (int) $r['product_id'],
        'product'    => $r['product'] ?? 'Unknown product',
        'quantity'   => (int) $r['quantity'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "Inventory" ?> - Retail Management System</title>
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
                            <h1>Inventory</h1>
                            <p>Manage your furniture &amp; appliance stocks</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button class="topbar-icon-btn">
                            <i class="bi bi-bell"></i>
                            <span class="badge-dot">3</span>
                        </button>
                        <span class="topbar-date d-none d-sm-inline">May 21, 2025 &nbsp;|&nbsp; Wednesday</span>
                    </div>
                </div>

                <!-- ============ FILTER BAR + TABLE ============ -->
                <div class="card panel">

                    <?php if ($success && isset($successMessages[$success])): ?>
                        <div class="alert-success-custom" id="successAlert">
                            <i class="bi bi-check-circle"></i>
                            <?= htmlspecialchars($successMessages[$success]) ?>
                        </div>
                    <?php endif; ?>

                    <div class="panel-header justify-content-end">
                        <button class="btn-custom" id="openAddBtn"><i class="bi bi-plus-lg me-1"></i> Add Stock Entry</button>
                    </div>

                    <div class="info-table">
                        <h4>Inventory List</h4>
                        <div class="filter-bar mb-3">
                            <div class="gap-2 filter-table">
                                <input type="text" id="searchInput" class="form-control" placeholder="Search by product name">
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="product-table w-100">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Quantity</th>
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
                        No inventory records match your search.
                    </div>

                    <div class="table-footer">
                        <div class="result-count" id="resultCount"></div>
                        <ul class="pagination-custom" id="paginationControls"></ul>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- ============ ADD / EDIT INVENTORY FORM MODAL ============ -->
    <div class="modal fade" id="productFormModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content form-modal-content">
                <form action="action.php" method="post" id="productForm" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="form_action" id="formAction" value="create">
                    <input type="hidden" name="id" id="formId" value="">

                    <div class="modal-header">
                        <h5 class="modal-title" id="formModalTitle">Add Stock Entry</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div id="formGeneralError" class="alert alert-danger d-none py-2 small"></div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label-custom">Product <span class="req">*</span></label>
                                <select name="product_id" id="fieldProductId" class="form-select">
                                    <option value="">Select product</option>
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback d-block" data-error-for="product_id"></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label-custom">Quantity <span class="req">*</span></label>
                                <input type="number" step="1" min="0" name="quantity" id="fieldQuantity" class="form-control">
                                <div class="invalid-feedback d-block" data-error-for="quantity"></div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-view-all" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-custom" id="formSubmitBtn"><i class="bi bi-check-lg me-1"></i> Save to Inventory</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ============ DELETE CONFIRM MODAL ============ -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content delete-modal-content">
                <div class="modal-body">
                    <div class="delete-modal-icon"><i class="bi bi-trash"></i></div>
                    <h5>Delete this inventory record?</h5>
                    <p class="text-muted mb-0">
                        You're about to delete the stock record for <strong id="deleteProductName"></strong>. This can't be undone.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-view-all" data-bs-dismiss="modal">Cancel</button>
                    <form action="action.php" method="post" id="deleteForm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="form_action" value="delete">
                        <input type="hidden" name="id" id="deleteId" value="">
                        <button type="submit" class="btn-danger-custom"><i class="bi bi-trash me-1"></i> Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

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
                    <td class="fw-semibold">${item.product}</td>
                    <td>${item.quantity}</td>
                    <td>
                        <button class="action-icon-btn" title="Edit" onclick="openEditModal(${item.id})"><i class="bi bi-pencil"></i></button>
                        <button class="action-icon-btn danger" title="Delete" onclick="openDeleteModal(${item.id})"><i class="bi bi-trash"></i></button>
                    </td>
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

        // ================================================================
        // ADD / EDIT FORM MODAL
        // ================================================================
        const productForm = document.getElementById('productForm');

        function resetFormErrors() {
            productForm.querySelectorAll('[data-error-for]').forEach(el => el.textContent = '');
            productForm.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
            document.getElementById('formGeneralError').classList.add('d-none');
            document.getElementById('formGeneralError').textContent = '';
        }

        function showFormErrors(errors) {
            resetFormErrors();
            Object.entries(errors || {}).forEach(([field, message]) => {
                const errEl = productForm.querySelector(`[data-error-for="${field}"]`);
                if (errEl) {
                    errEl.textContent = message;
                    const input = productForm.querySelector(`[name="${field}"]`);
                    if (input) input.classList.add('is-invalid');
                } else {
                    const generalEl = document.getElementById('formGeneralError');
                    generalEl.textContent = message;
                    generalEl.classList.remove('d-none');
                }
            });
        }

        function openAddModal(prefillOld = null, prefillErrors = null) {
            productForm.reset();
            resetFormErrors();
            document.getElementById('formModalTitle').textContent = 'Add Stock Entry';
            document.getElementById('formAction').value = 'create';
            document.getElementById('formId').value = '';

            if (prefillOld) {
                document.getElementById('fieldProductId').value = prefillOld.product_id ?? '';
                document.getElementById('fieldQuantity').value = prefillOld.quantity ?? '';
            }
            if (prefillErrors) showFormErrors(prefillErrors);

            new bootstrap.Modal(document.getElementById('productFormModal')).show();
        }

        function openEditModal(id, prefillOld = null, prefillErrors = null) {
            const item = allInventory.find(i => i.id === id);
            if (!item) return;

            productForm.reset();
            resetFormErrors();
            document.getElementById('formModalTitle').textContent = 'Edit Stock Entry';
            document.getElementById('formAction').value = 'update';
            document.getElementById('formId').value = item.id;

            document.getElementById('fieldProductId').value = prefillOld?.product_id ?? item.product_id;
            document.getElementById('fieldQuantity').value = prefillOld?.quantity ?? item.quantity;

            if (prefillErrors) showFormErrors(prefillErrors);

            new bootstrap.Modal(document.getElementById('productFormModal')).show();
        }

        document.getElementById('openAddBtn').addEventListener('click', () => openAddModal());

        // ================================================================
        // DELETE MODAL
        // ================================================================
        function openDeleteModal(id) {
            const item = allInventory.find(i => i.id === id);
            if (!item) return;
            document.getElementById('deleteProductName').textContent = item.product;
            document.getElementById('deleteId').value = item.id;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }

        // ================================================================
        // Reopen a modal automatically if the server redirected back
        // with validation errors (create/update failed).
        // ================================================================
        if (reopenModal === 'add') {
            openAddModal(serverOld, serverErrors);
        } else if (reopenModal === 'edit' && reopenId !== null) {
            openEditModal(reopenId, serverOld, serverErrors);
        }

        // auto-dismiss the success banner
        const successAlert = document.getElementById('successAlert');
        if (successAlert) {
            setTimeout(() => successAlert.remove(), 4000);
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