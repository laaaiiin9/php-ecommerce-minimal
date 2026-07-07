<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';
require_once '../helpers/Validator.php';

/**
 * Stash errors + submitted values in session, flag which modal to
 * reopen on the redirect back, then bounce to the inventory list.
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

function supplier_remarks(PDO $pdo, $supplierId, string $prefix): string
{
    if ($supplierId === '' || $supplierId === null) {
        return $prefix;
    }

    $stmt = $pdo->prepare("SELECT company_name FROM suppliers WHERE id = ?");
    $stmt->execute([$supplierId]);
    $name = $stmt->fetchColumn();

    return $name ? "{$prefix} from {$name}" : $prefix;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ---- CSRF check ----
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    back_with_errors(['csrf' => 'Your session expired. Please refresh and try again.']);
}

$action = $_POST['form_action'] ?? '';

switch ($action) {

    // ================================================================
    // ADD STOCK ENTRY — creates the first (and only) inventory row for
    // a product. Cannot create duplicates: a product that already has
    // an inventory record must use "Stock In" instead.
    // ================================================================
    case 'create': {
        $validator = new Validator($pdo);

        $productId = $_POST['product_id'] ?? '';
        $supplierId = $_POST['supplier_id'] ?? '';
        $stock = $_POST['stock'] ?? '';

        $validator->required('product_id', $productId);
        $validator->required('supplier_id', $supplierId);
        $validator->required('stock', $stock);
        $validator->min_value('stock', $stock, 0);

        // One inventory row per product — reject if one already exists.
        if ($productId !== '') {
            $validator->unique('product_id', $productId, 'inventory');
        }

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'add');
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO inventory (product_id, stock, type)
                VALUES (:product_id, :stock, :type)
            ");
            $stmt->execute([
                ':product_id' => $productId,
                ':stock' => $stock,
                ':type' => 'stock_in',
            ]);

            $remarks = supplier_remarks($pdo, $supplierId, 'Initial stock');

            $pdo->prepare("
                INSERT INTO inventory_transactions (user_id, product_id, type, quantity, remarks)
                VALUES (:user_id, :product_id, :type, :quantity, :remarks)
            ")->execute([
                ':user_id' => $_SESSION['user']['id'],
                ':product_id' => $productId,
                ':type' => 'stock_in',
                ':quantity' => $stock,
                ':remarks' => $remarks,
            ]);

            $pdo->commit();

            $_SESSION['success'] = 'stockentry';
        } catch (Exception $e) {
            $pdo->rollBack();
            back_with_errors(['database' => $e->getMessage()], $_POST, 'add');
        }

        header('Location: index.php');
        exit;
    }

    // ================================================================
    // STOCK IN — increases the stock of a product that ALREADY has an
    // inventory record. Never creates a new inventory row; if no record
    // exists yet for the product, this fails and points to "Add Stock
    // Entry" instead.
    // ================================================================
    case 'stock_in': {
        $validator = new Validator($pdo);

        $productId = $_POST['product_id'] ?? '';
        $supplierId = $_POST['supplier_id'] ?? '';
        $quantity = $_POST['stock'] ?? '';

        $validator->required('product_id', $productId);
        $validator->required('stock', $quantity);
        $validator->min_value('stock', $quantity, 1);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'stock_in');
        }

        // Must already exist — Stock In never inserts a new inventory row.
        $existsStmt = $pdo->prepare("SELECT id FROM inventory WHERE product_id = ?");
        $existsStmt->execute([$productId]);

        if (!$existsStmt->fetch(PDO::FETCH_ASSOC)) {
            back_with_errors(
                ['product_id' => 'This product has no inventory record yet. Use "Add Stock Entry" first.'],
                $_POST,
                'stock_in'
            );
        }

        try {
            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE inventory
                SET stock = stock + :qty
                WHERE product_id = :product_id
            ")->execute([
                ':qty' => $quantity,
                ':product_id' => $productId,
            ]);

            $remarks = supplier_remarks($pdo, $supplierId, 'Stock in');

            $pdo->prepare("
                INSERT INTO inventory_transactions (user_id, product_id, type, quantity, remarks)
                VALUES (:user_id, :product_id, :type, :quantity, :remarks)
            ")->execute([
                ':user_id' => $_SESSION['user']['id'],
                ':product_id' => $productId,
                ':type' => 'stock_in',
                ':quantity' => $quantity,
                ':remarks' => $remarks,
            ]);

            $pdo->commit();

            $_SESSION['success'] = 'stockin';
        } catch (Exception $e) {
            $pdo->rollBack();
            back_with_errors(['database' => $e->getMessage()], $_POST, 'stock_in');
        }

        header('Location: index.php');
        exit;
    }

    // ================================================================
    // UPDATE — direct correction of an existing inventory row.
    // ================================================================
    case 'update': {
        $validator = new Validator($pdo);

        $id = (int) ($_POST['id'] ?? 0);
        $productId = $_POST['product_id'] ?? '';
        $stock = $_POST['stock'] ?? '';

        $validator->required('id', (string) $id);
        $validator->required('product_id', $productId);
        $validator->required('stock', $stock);
        $validator->min_value('stock', $stock, 0);

        if ($productId !== '') {
            $validator->unique('product_id', $productId, 'inventory', null, $id);
        }

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'edit', $id);
        }

        $stmt = $pdo->prepare("
            UPDATE inventory
            SET product_id = :product_id, stock = :stock
            WHERE id = :id
        ");
        $stmt->execute([
            ':product_id' => $productId,
            ':stock' => $stock,
            ':id' => $id,
        ]);

        $pdo->prepare("
            INSERT INTO inventory_transactions (user_id, product_id, type, quantity, remarks)
            VALUES (:user_id, :product_id, :type, :quantity, :remarks)
        ")->execute([
            ':user_id' => $_SESSION['user']['id'],
            ':product_id' => $productId,
            ':type' => 'adjustment',
            ':quantity' => $stock,
            ':remarks' => 'Adjusted stocks',
        ]);

        $_SESSION['success'] = 'stockout';
        header('Location: index.php');
        exit;
    }

    // ================================================================
    // DELETE
    // ================================================================
    case 'delete': {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM inventory WHERE id = ?");
            $stmt->execute([$id]);
        }

        $_SESSION['success'] = 'deleted';
        header('Location: index.php');
        exit;
    }

    default:
        header('Location: index.php');
        exit;
}