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
    'created' => 'Product added successfully.',
    'updated' => 'Product updated successfully.',
    'deleted' => 'Product deleted successfully.',
];

unset($_SESSION['success']);

require_once '../config/database.php';
require_once '../helpers/Validator.php';

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$validator = new Validator($pdo);

// ============================================================
// FETCH FILTER OPTIONS
// ============================================================
$catStmt = $pdo->query("SELECT id, name FROM categories ORDER BY name");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$brandStmt = $pdo->query("SELECT id, name FROM brands ORDER BY name");
$brands = $brandStmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================================
// FETCH PRODUCTS (joined with category & brand names)
// ============================================================
$productSql = "
    SELECT
        p.id,
        p.category_id,
        p.brand_id,
        p.name,
        p.sku,
        p.barcode,
        p.description,
        p.selling_price,
        p.cost_price,
        p.warranty_months,
        p.status,
        p.image,
        c.name AS category,
        b.name AS brand
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    ORDER BY p.id DESC
";
$productStmt = $pdo->query($productSql);
$rows = $productStmt->fetchAll(PDO::FETCH_ASSOC);

// Status shown on the badge/pill is a blend of the manual `status` column
// (active/inactive — things like "discontinued") and the real stock count:
//   - status = inactive, OR stock = 0   -> Out of Stock
//   - stock <= 5                        -> Low Stock
//   - otherwise                         -> In Stock
// The Status <select> in the Add/Edit form still edits the raw column.
$statusLabels = [
    'active' => 'In Stock',
    'lowstock' => 'Low Stock',
    'inactive' => 'Out of Stock',
];

function compute_display_status(PDO $pdo, string $rawStatus, int $productId): string
{
    $stmt = $pdo->prepare("
        SELECT stock
        FROM inventory
        WHERE product_id = :product_id
    ");

    $stmt->execute([
        ':product_id' => $productId,
    ]);

    $stock = (int) $stmt->fetchColumn();

    if ($rawStatus === 'inactive' || $stock <= 0) {
        return 'inactive';
    }

    if ($stock <= 5) {
        return 'lowstock';
    }

    return 'active';
}

function getProductStocks(PDO $pdo, int $productId): int
{
    $stmt = $pdo->prepare("
        SELECT stock
        FROM inventory
        WHERE product_id = :product_id
    ");

    $stmt->execute([
        ':product_id' => $productId,
    ]);

    $stock = (int) $stmt->fetchColumn();
    return $stock;
}

$products = [];
foreach ($rows as $r) {
    $products[] = [
        'id' => (int) $r['id'],
        'category_id' => (int) $r['category_id'],
        'brand_id' => (int) $r['brand_id'],
        'name' => $r['name'],
        'sku' => $r['sku'],
        'barcode' => $r['barcode'],
        'category' => $r['category'] ?? 'Uncategorized',
        'brand' => $r['brand'] ?? 'Unbranded',
        'selling_price' => (float) $r['selling_price'],
        'cost_price' => (float) $r['cost_price'],
        'warranty_months' => (int) $r['warranty_months'],
        'stock' => getProductStocks($pdo, $r['id']),
        'status' => $r['status'],
        'display_status' => compute_display_status($pdo, $r['status'], $r['id']),
        'image' => $r['image'],
        'description' => $r['description'] ?? '',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "Products" ?> - Retail Management System</title>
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
                            <h1>Products</h1>
                            <p>Manage your furniture &amp; appliance catalog</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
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
                        <button class="btn-custom" id="openAddBtn"><i class="bi bi-plus-lg me-1"></i> Add New
                            Product</button>
                    </div>

                    <div class="info-table">
                        <h4>Products List</h4>
                        <div class="filter-bar mb-3">
                            <div class="gap-2 filter-table">
                                <input type="text" id="searchInput" class="form-control" placeholder="Search">

                                <select id="categoryFilter" class="form-select">
                                    <option value="">All Categories</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= htmlspecialchars($c['name']) ?>">
                                            <?= htmlspecialchars($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select id="brandFilter" class="form-select">
                                    <option value="">All Brands</option>
                                    <?php foreach ($brands as $b): ?>
                                        <option value="<?= htmlspecialchars($b['name']) ?>">
                                            <?= htmlspecialchars($b['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select id="statusFilter" class="form-select" style="min-width:140px;">
                                    <option value="">All Status</option>
                                    <option value="active">In Stock</option>
                                    <option value="lowstock">Low Stock</option>
                                    <option value="inactive">Out of Stock</option>
                                </select>

                            </div>

                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="product-table w-100">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>SKU</th>
                                    <th>Category</th>
                                    <th>Brand</th>
                                    <th>Selling Price</th>
                                    <th>Cost Price</th>
                                    <th>Status</th>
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
                        No products match your filters.
                    </div>

                    <div class="table-footer">
                        <div class="result-count" id="resultCount"></div>
                        <ul class="pagination-custom" id="paginationControls"></ul>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- ============ VIEW PRODUCT MODAL (read-only) ============ -->
    <div class="modal fade" id="viewProductModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content product-modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Product Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="product-modal-image">
                        <img id="viewImage" src="" alt="">
                    </div>
                    <div class="product-modal-heading">
                        <div>
                            <h4 id="viewName" class="mb-0"></h4>
                            <div class="text-muted small" id="viewSku"></div>
                            <div class="text-muted small" id="viewBarCode"></div>
                        </div>
                        <span id="viewStatus" class="status-pill"></span>
                    </div>

                    <div class="product-modal-grid">
                        <div>
                            <div class="pm-label">Category</div>
                            <div class="pm-value" id="viewCategory"></div>
                        </div>
                        <div>
                            <div class="pm-label">Brand</div>
                            <div class="pm-value" id="viewBrand"></div>
                        </div>
                        <div>
                            <div class="pm-label">Selling Price</div>
                            <div class="pm-value pm-price" id="viewPrice"></div>
                        </div>
                        <div>
                            <div class="pm-label">Cost Price</div>
                            <div class="pm-value" id="viewCostPrice"></div>
                        </div>
                        <div>
                            <div class="pm-label">Warranty</div>
                            <div class="pm-value" id="viewWarranty"></div>
                        </div>
                        <div>
                            <div class="pm-label">Stock</div>
                            <div class="pm-value" id="viewStock"></div>
                        </div>
                    </div>

                    <div class="pm-label mt-3">Description</div>
                    <p class="pm-description" id="viewDescription"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-view-all" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn-custom" id="viewToEditBtn"><i class="bi bi-pencil me-1"></i> Edit
                        Product</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ ADD / EDIT PRODUCT FORM MODAL ============ -->
    <div class="modal fade" id="productFormModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content form-modal-content">
                <form action="action.php" method="post" enctype="multipart/form-data" id="productForm" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="form_action" id="formAction" value="create">
                    <input type="hidden" name="id" id="formId" value="">

                    <div class="modal-header">
                        <h5 class="modal-title" id="formModalTitle">Add New Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div id="formGeneralError" class="alert alert-danger d-none py-2 small"></div>

                        <!-- image upload -->
                        <label class="form-label-custom">Product Image <span class="req"
                                id="imageRequiredMark">*</span></label>
                        <label class="image-upload-box" id="imageUploadBox" for="imageInput">
                            <div class="image-upload-preview" id="imagePreview">
                                <i class="bi bi-image"></i>
                            </div>
                            <div>
                                <div class="image-upload-text"><strong>Click to upload</strong> a photo</div>
                                <div class="image-upload-hint">JPG, PNG, or WEBP — up to 2MB</div>
                            </div>
                            <input type="file" name="image" id="imageInput" accept="image/jpeg,image/png,image/webp"
                                class="d-none">
                        </label>
                        <div class="invalid-feedback d-block" data-error-for="image"></div>

                        <div class="row g-3 mt-3">
                            <div class="col-md-6">
                                <label class="form-label-custom">Product Name <span class="req">*</span></label>
                                <input type="text" name="name" id="fieldName" class="form-control" maxlength="150">
                                <div class="invalid-feedback d-block" data-error-for="name"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">SKU <span class="req">*</span></label>
                                <input type="text" name="sku" id="fieldSku" class="form-control">
                                <div class="invalid-feedback d-block" data-error-for="sku"></div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label-custom">Category <span class="req">*</span></label>
                                <select name="category_id" id="fieldCategory" class="form-select">
                                    <option value="">Select category</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback d-block" data-error-for="category_id"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Brand <span class="req">*</span></label>
                                <select name="brand_id" id="fieldBrand" class="form-select">
                                    <option value="">Select brand</option>
                                    <?php foreach ($brands as $b): ?>
                                        <option value="<?= (int) $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback d-block" data-error-for="brand_id"></div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-custom">Selling Price (₱) <span class="req">*</span></label>
                                <input type="number" step="0.01" min="0" name="selling_price" id="fieldSellingPrice"
                                    class="form-control">
                                <div class="invalid-feedback d-block" data-error-for="selling_price"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label-custom">Cost Price (₱) <span class="req">*</span></label>
                                <input type="number" step="0.01" min="0" name="cost_price" id="fieldCostPrice"
                                    class="form-control">
                                <div class="invalid-feedback d-block" data-error-for="cost_price"></div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label-custom">Warranty (months)</label>
                                <input type="number" step="1" min="0" name="warranty_months" id="fieldWarranty"
                                    class="form-control" value="0">
                                <div class="invalid-feedback d-block" data-error-for="warranty_months"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Status</label>
                                <select name="status" id="fieldStatus" class="form-select">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                                <div class="invalid-feedback d-block" data-error-for="status"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label-custom">Barcode <span class="req">*</span></label>
                                <input type="text" name="barcode" id="fieldBarCode" class="form-control">
                                <div class="invalid-feedback d-block" data-error-for="barcode"></div>
                            </div>

                            <div class="col-12">
                                <label class="form-label-custom">Description</label>
                                <textarea name="description" id="fieldDescription" class="form-control"
                                    rows="3"></textarea>
                                <div class="invalid-feedback d-block" data-error-for="description"></div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-view-all" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-custom" id="formSubmitBtn"><i class="bi bi-check-lg me-1"></i>
                            Save Product</button>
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
                    <h5>Delete this product?</h5>
                    <p class="text-muted mb-0">
                        You're about to delete <strong id="deleteProductName"></strong>. This can't be undone.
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
        const allProducts = <?= json_encode($products) ?>;
        const statusLabels = <?= json_encode($statusLabels) ?>;
        const serverErrors = <?= json_encode($errors) ?>;
        const serverOld = <?= json_encode($old) ?>;
        const reopenModal = <?= json_encode($reopenModal) ?>;
        const reopenId = <?= json_encode($reopenId) ?>;
        const PAGE_SIZE = 8;

        let currentPage = 1;
        let filteredProducts = [...allProducts];

        const tbody = document.getElementById('productTableBody');
        const emptyState = document.getElementById('emptyState');
        const resultCount = document.getElementById('resultCount');
        const paginationEl = document.getElementById('paginationControls');

        const searchInput = document.getElementById('searchInput');
        const categoryFilter = document.getElementById('categoryFilter');
        const brandFilter = document.getElementById('brandFilter');
        const statusFilter = document.getElementById('statusFilter');

        function formatPrice(n) {
            return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2 });
        }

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
            const cat = categoryFilter.value;
            const brand = brandFilter.value;
            const status = statusFilter.value;

            filteredProducts = allProducts.filter(p => {
                const matchesSearch = !q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q);
                const matchesCategory = !cat || p.category === cat;
                const matchesBrand = !brand || p.brand === brand;
                const matchesStatus = !status || p.display_status === status;
                return matchesSearch && matchesCategory && matchesBrand && matchesStatus;
            });

            currentPage = 1;
            render();
        }

        function render() {
            const total = filteredProducts.length;
            const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
            currentPage = Math.min(currentPage, totalPages);

            const start = (currentPage - 1) * PAGE_SIZE;
            const pageItems = filteredProducts.slice(start, start + PAGE_SIZE);

            tbody.innerHTML = '';
            emptyState.classList.toggle('d-none', pageItems.length !== 0);

            pageItems.forEach(p => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        <div class="product-cell">
                            <div class="product-thumb"><img src="../${p.image}" alt="${p.name}" loading="lazy"></div>
                            <div>
                                <div class="product-name">${p.name}</div>
                            </div>
                        </div>
                    </td>
                    <td class="text-muted">${p.sku}</td>
                    <td>${p.category}</td>
                    <td>${p.brand}</td>
                    <td class="fw-semibold">${formatPrice(p.selling_price)}</td>
                    <td class="fw-semibold">${formatPrice(p.cost_price)}</td>
                    <td><span class="status-pill ${p.display_status}">${statusLabels[p.display_status] ?? p.display_status}</span></td>
                    <td>
                        <button class="action-icon-btn" title="View" onclick="openViewModal(${p.id})"><i class="bi bi-eye"></i></button>
                        <button class="action-icon-btn" title="Edit" onclick="openEditModal(${p.id})"><i class="bi bi-pencil"></i></button>
                        <button class="action-icon-btn danger" title="Delete" onclick="openDeleteModal(${p.id})"><i class="bi bi-trash"></i></button>
                    </td>
                `;
                tbody.appendChild(tr);
            });

            resultCount.textContent = total === 0
                ? 'No results'
                : `Showing ${start + 1}-${Math.min(start + PAGE_SIZE, total)} of ${total} products`;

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
        // VIEW MODAL (read-only)
        // ================================================================
        let currentViewId = null;

        function openViewModal(id) {
            const p = allProducts.find(item => item.id === id);
            if (!p) return;
            currentViewId = id;

            document.getElementById('viewImage').src = "../" + p.image;
            document.getElementById('viewImage').alt = p.name;
            document.getElementById('viewName').textContent = p.name;
            document.getElementById('viewSku').textContent = 'SKU: ' + p.sku;
            document.getElementById('viewBarCode').textContent = 'Barcode: ' + p.barcode;
            document.getElementById('viewCategory').textContent = p.category;
            document.getElementById('viewBrand').textContent = p.brand;
            document.getElementById('viewPrice').textContent = formatPrice(p.price);
            document.getElementById('viewCostPrice').textContent = formatPrice(p.cost_price);
            document.getElementById('viewWarranty').textContent = p.warranty_months + ' months';
            document.getElementById('viewStock').textContent = p.stock + ' units';
            document.getElementById('viewDescription').textContent = p.description || 'No description available.';

            const statusEl = document.getElementById('viewStatus');
            statusEl.textContent = statusLabels[p.display_status] ?? p.display_status;
            statusEl.className = 'status-pill ' + p.display_status;

            new bootstrap.Modal(document.getElementById('viewProductModal')).show();
        }

        document.getElementById('viewToEditBtn').addEventListener('click', () => {
            bootstrap.Modal.getInstance(document.getElementById('viewProductModal'))?.hide();
            if (currentViewId !== null) openEditModal(currentViewId);
        });

        // ================================================================
        // ADD / EDIT FORM MODAL
        // ================================================================
        const productForm = document.getElementById('productForm');
        const imageInput = document.getElementById('imageInput');
        const imagePreview = document.getElementById('imagePreview');
        const imageRequiredMark = document.getElementById('imageRequiredMark');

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
                    if (field === 'image') document.getElementById('imageUploadBox').classList.add('is-invalid');
                } else {
                    const generalEl = document.getElementById('formGeneralError');
                    generalEl.textContent = message;
                    generalEl.classList.remove('d-none');
                }
            });
        }

        function setImagePreview(src) {
            imagePreview.innerHTML = src
                ? `<img src="../${src}" alt="Preview">`
                : `<i class="bi bi-image"></i>`;
        }

        imageInput.addEventListener('change', () => {
            const file = imageInput.files[0];
            if (!file) { setImagePreview(null); return; }
            const reader = new FileReader();
            reader.onload = e => setImagePreview(e.target.result);
            reader.readAsDataURL(file);
        });

        function openAddModal(prefillOld = null, prefillErrors = null) {
            productForm.reset();
            resetFormErrors();
            document.getElementById('formModalTitle').textContent = 'Add New Product';
            document.getElementById('formAction').value = 'create';
            document.getElementById('formId').value = '';
            imageRequiredMark.classList.remove('d-none');
            setImagePreview(null);

            if (prefillOld) {
                document.getElementById('fieldName').value = prefillOld.name ?? '';
                document.getElementById('fieldSku').value = prefillOld.sku ?? '';
                document.getElementById('fieldBarCode').value = prefillOld.barcode ?? '';
                document.getElementById('fieldCategory').value = prefillOld.category_id ?? '';
                document.getElementById('fieldBrand').value = prefillOld.brand_id ?? '';
                document.getElementById('fieldSellingPrice').value = prefillOld.selling_price ?? '';
                document.getElementById('fieldCostPrice').value = prefillOld.cost_price ?? '';
                document.getElementById('fieldWarranty').value = prefillOld.warranty_months ?? '0';
                document.getElementById('fieldStatus').value = prefillOld.status ?? 'active';
                document.getElementById('fieldDescription').value = prefillOld.description ?? '';
            }
            if (prefillErrors) showFormErrors(prefillErrors);

            new bootstrap.Modal(document.getElementById('productFormModal')).show();
        }

        function openEditModal(id, prefillOld = null, prefillErrors = null) {
            const p = allProducts.find(item => item.id === id);
            if (!p) return;

            productForm.reset();
            resetFormErrors();
            document.getElementById('formModalTitle').textContent = 'Edit Product';
            document.getElementById('formAction').value = 'update';
            document.getElementById('formId').value = p.id;
            imageRequiredMark.classList.add('d-none'); // optional on edit
            setImagePreview(p.image);

            document.getElementById('fieldName').value = prefillOld?.name ?? p.name;
            document.getElementById('fieldSku').value = prefillOld?.sku ?? p.sku;
            document.getElementById('fieldBarCode').value = prefillOld?.barcode ?? p.barcode;
            document.getElementById('fieldCategory').value = prefillOld?.category_id ?? p.category_id;
            document.getElementById('fieldBrand').value = prefillOld?.brand_id ?? p.brand_id;
            document.getElementById('fieldSellingPrice').value = prefillOld?.selling_price ?? p.selling_price;
            document.getElementById('fieldCostPrice').value = prefillOld?.cost_price ?? p.cost_price;
            document.getElementById('fieldWarranty').value = prefillOld?.warranty_months ?? p.warranty_months;
            document.getElementById('fieldStatus').value = prefillOld?.status ?? p.status;
            document.getElementById('fieldDescription').value = prefillOld?.description ?? p.description;

            if (prefillErrors) showFormErrors(prefillErrors);

            new bootstrap.Modal(document.getElementById('productFormModal')).show();
        }

        document.getElementById('openAddBtn').addEventListener('click', () => openAddModal());

        // ================================================================
        // DELETE MODAL
        // ================================================================
        function openDeleteModal(id) {
            const p = allProducts.find(item => item.id === id);
            if (!p) return;
            document.getElementById('deleteProductName').textContent = p.name;
            document.getElementById('deleteId').value = p.id;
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

        // ---- live search & filters ----
        searchInput.addEventListener('input', applyFilters);
        categoryFilter.addEventListener('change', applyFilters);
        brandFilter.addEventListener('change', applyFilters);
        statusFilter.addEventListener('change', applyFilters);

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