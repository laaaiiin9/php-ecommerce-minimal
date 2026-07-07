<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';
require_once '../helpers/Validator.php';

/**
 * Stash errors + submitted values in session, flag which modal to
 * reopen on the redirect back, then bounce to the product list.
 */
function back_with_errors(array $errors, array $old = [], ?string $reopen = null, ?int $id = null): void
{
    $_SESSION['errors'] = $errors;
    $_SESSION['old'] = $old;
    $_SESSION['reopen_modal'] = $reopen;
    $_SESSION['reopen_id'] = $id;
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ---- CSRF check ----
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    back_with_errors(['csrf' => 'Your session expired. Please refresh and try again.']);
}

// ---- Upload directory ----
$uploadDir = '../assets/images/products';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

/**
 * Moves an uploaded image into place and returns a web-usable path
 * (root-relative, so it renders correctly no matter how deep the
 * current page is nested), or null on failure.
 */
function handle_image_upload(array $file, Validator $validator, string $field = 'image'): ?string
{
    global $uploadDir;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $safeName = bin2hex(random_bytes(8)) . '.' . $ext;
    $destination = $uploadDir . '/' . $safeName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $validator->addError($field, 'Failed to save the uploaded image. Please try again.');
        return null;
    }

    return 'assets/images/products/' . $safeName;
}

$action = $_POST['form_action'] ?? '';

switch ($action) {

    // ================================================================
    // CREATE
    // ================================================================
    case 'create': {
        $validator = new Validator($pdo);

        $name           = trim($_POST['name'] ?? '');
        $sku            = trim($_POST['sku'] ?? '');
        $barcode        = trim($_POST['barcode'] ?? '');
        $categoryId     = $_POST['category_id'] ?? '';
        $brandId        = $_POST['brand_id'] ?? '';
        $description    = trim($_POST['description'] ?? '');
        $costPrice      = $_POST['cost_price'] ?? '';
        $sellingPrice   = $_POST['selling_price'] ?? '';
        $warrantyMonths = $_POST['warranty_months'] ?? '0';
        $status         = $_POST['status'] ?? 'active';

        $validator->required('name', $name);
        $validator->max('name', $name, 150);

        $validator->required('sku', $sku);
        $validator->unique('sku', $sku, 'products');

        $validator->required('barcode', $barcode);
        $validator->unique('barcode', $barcode, 'products');

        $validator->required('category_id', $categoryId);
        $validator->required('brand_id', $brandId);

        $validator->required('cost_price', $costPrice);
        $validator->min_value('cost_price', $costPrice, 0);

        $validator->required('selling_price', $sellingPrice);
        $validator->min_value('selling_price', $sellingPrice, 0);

        $validator->numeric('warranty_months', $warrantyMonths === '' ? '0' : $warrantyMonths);

        // image is required when creating a new product
        $validator->image('image', $_FILES['image'] ?? null, true);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'add');
        }

        $imagePath = handle_image_upload($_FILES['image'], $validator);
        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'add');
        }

        $stmt = $pdo->prepare("
            INSERT INTO products
                (category_id, brand_id, name, description, sku, barcode, selling_price, cost_price, warranty_months, image, status)
            VALUES
                (:category_id, :brand_id, :name, :description, :sku, :barcode, :selling_price, :cost_price, :warranty_months, :image, :status)
        ");
        $stmt->execute([
            ':category_id'     => $categoryId,
            ':brand_id'        => $brandId,
            ':name'            => $name,
            ':description'     => $description,
            ':sku'             => $sku,
            ':barcode'         => $barcode,
            ':selling_price'   => $sellingPrice,
            ':cost_price'      => $costPrice,
            ':warranty_months' => $warrantyMonths === '' ? 0 : $warrantyMonths,
            ':image'           => $imagePath,
            ':status'          => $status,
        ]);

        $_SESSION['success'] = "created";
        header('Location: index.php');
        exit;
    }

    // ================================================================
    // UPDATE
    // ================================================================
    case 'update': {
        $validator = new Validator($pdo);

        $id             = (int) ($_POST['id'] ?? 0);
        $name           = trim($_POST['name'] ?? '');
        $sku            = trim($_POST['sku'] ?? '');
        $barcode        = trim($_POST['barcode'] ?? '');
        $categoryId     = $_POST['category_id'] ?? '';
        $brandId        = $_POST['brand_id'] ?? '';
        $description    = trim($_POST['description'] ?? '');
        $costPrice      = $_POST['cost_price'] ?? '';
        $sellingPrice   = $_POST['selling_price'] ?? '';
        $warrantyMonths = $_POST['warranty_months'] ?? '0';
        $status         = $_POST['status'] ?? 'active';

        $validator->required('id', (string) $id);
        $validator->required('name', $name);
        $validator->max('name', $name, 150);

        $validator->required('sku', $sku);
        $validator->unique('sku', $sku, 'products', null, $id);

        $validator->required('barcode', $barcode);
        $validator->unique('barcode', $barcode, 'products', null, $id);

        $validator->required('category_id', $categoryId);
        $validator->required('brand_id', $brandId);

        $validator->required('cost_price', $costPrice);
        $validator->min_value('cost_price', $costPrice, 0);

        $validator->required('selling_price', $sellingPrice);
        $validator->min_value('selling_price', $sellingPrice, 0);

        $validator->numeric('warranty_months', $warrantyMonths === '' ? '0' : $warrantyMonths);

        // image is OPTIONAL on edit — only validate if a new file was actually chosen
        $hasNewFile = isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasNewFile) {
            $validator->image('image', $_FILES['image'], false);
        }

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'edit', $id);
        }

        $imagePath = null;
        if ($hasNewFile) {
            $imagePath = handle_image_upload($_FILES['image'], $validator);
            if (!$validator->passes()) {
                back_with_errors($validator->errors(), $_POST, 'edit', $id);
            }
        }

        if ($imagePath !== null) {
            $stmt = $pdo->prepare("
                UPDATE products
                SET category_id = :category_id, brand_id = :brand_id, name = :name,
                    description = :description, sku = :sku, barcode = :barcode, selling_price = :selling_price,
                    cost_price = :cost_price, warranty_months = :warranty_months,
                    image = :image, status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':category_id'     => $categoryId,
                ':brand_id'        => $brandId,
                ':name'            => $name,
                ':description'     => $description,
                ':sku'             => $sku,
                ':barcode'         => $barcode,
                ':selling_price'   => $sellingPrice,
                ':cost_price'      => $costPrice,
                ':warranty_months' => $warrantyMonths === '' ? 0 : $warrantyMonths,
                ':image'           => $imagePath,
                ':status'          => $status,
                ':id'              => $id,
            ]);
        } else {
            // no new image chosen — leave the existing one untouched
            $stmt = $pdo->prepare("
                UPDATE products
                SET category_id = :category_id, brand_id = :brand_id, name = :name,
                    description = :description, sku = :sku, barcode = :barcode, selling_price = :selling_price,
                    cost_price = :cost_price, warranty_months = :warranty_months,
                    status = :status
                WHERE id = :id
            ");
            $stmt->execute([
                ':category_id'     => $categoryId,
                ':brand_id'        => $brandId,
                ':name'            => $name,
                ':description'     => $description,
                ':sku'             => $sku,
                ':barcode'         => $barcode,
                ':selling_price'   => $sellingPrice,
                ':cost_price'      => $costPrice,
                ':warranty_months' => $warrantyMonths === '' ? 0 : $warrantyMonths,
                ':status'          => $status,
                ':id'              => $id,
            ]);
        }

        $_SESSION['success'] = "updated";
        header('Location: index.php');
        exit;
    }

    // ================================================================
    // DELETE
    // ================================================================
    case 'delete': {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);
        }

        $_SESSION['success'] = "deleted";
        header('Location: index.php');
        exit;
    }

    default:
        header('Location: index.php');
        exit;
}