<?php
require_once '../includes/session.php';
require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';
require_once '../helpers/Validator.php';

/**
 * Stash errors + old input in session, flag which modal to reopen,
 * then redirect back — mirrors the customer action.php pattern.
 */
function back_with_errors(array $errors, array $old = [], ?string $reopen = null, ?int $id = null): void
{
    $_SESSION['errors']       = $errors;
    $_SESSION['old']          = $old;
    $_SESSION['reopen_modal'] = $reopen;
    $_SESSION['reopen_id']    = $id;
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ── CSRF ──────────────────────────────────────────────────
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    back_with_errors(['csrf' => 'Your session expired. Please refresh and try again.']);
}

$action = $_POST['form_action'] ?? '';

switch ($action) {

    // ================================================================
    // CLAIM — mark warranty as claimed, return stock to inventory
    // ================================================================
    case 'claim': {
        $validator = new Validator($pdo);

        $id    = (int)($_POST['id']    ?? 0);
        $notes = trim($_POST['notes']  ?? '');

        $validator->required('id',    (string)$id);
        $validator->required('notes', $notes);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'claim', $id);
        }

        try {
            $pdo->beginTransaction();

            // ── 1. Fetch & lock the warranty row ─────────────
            $wStmt = $pdo->prepare("
                SELECT w.id, w.status, w.sale_item_id,
                       si.product_id, si.quantity
                FROM warranties w
                JOIN sale_items si ON si.id = w.sale_item_id
                WHERE w.id = ?
                FOR UPDATE
            ");
            $wStmt->execute([$id]);
            $warranty = $wStmt->fetch(PDO::FETCH_ASSOC);

            if (!$warranty) {
                back_with_errors(['id' => 'Warranty record not found.'], $_POST, 'claim', $id);
            }

            if ($warranty['status'] !== 'active') {
                back_with_errors(
                    ['id' => 'This warranty cannot be claimed — its current status is "' . $warranty['status'] . '".'],
                    $_POST, 'claim', $id
                );
            }

            $productId  = (int)$warranty['product_id'];
            $qty        = (int)$warranty['quantity'];
            $employeeId = $_SESSION['user']['id'];

            // ── 2. Mark warranty as claimed ───────────────────
            $pdo->prepare("
                UPDATE warranties
                SET status = 'claimed', notes = ?
                WHERE id = ?
            ")->execute([$notes, $id]);

            // ── 3. Return stock to inventory ──────────────────
            $invCheck = $pdo->prepare("SELECT id FROM inventory WHERE product_id = ?");
            $invCheck->execute([$productId]);

            if ($invCheck->fetch()) {
                $pdo->prepare("
                    UPDATE inventory
                    SET stock = stock + :qty
                    WHERE product_id = :pid
                ")->execute([':qty' => $qty, ':pid' => $productId]);
            } else {
                $pdo->prepare("
                    INSERT INTO inventory (product_id, stock)
                    VALUES (:pid, :qty)
                ")->execute([':pid' => $productId, ':qty' => $qty]);
            }

            // ── 4. Keep products.stock in sync ────────────────
            $pdo->prepare("
                UPDATE products
                SET stock = stock + :qty
                WHERE id = :pid
            ")->execute([':qty' => $qty, ':pid' => $productId]);

            // ── 5. Log inventory_transaction (type = return) ──
            $pdo->prepare("
                INSERT INTO inventory_transactions
                    (product_id, user_id, type, quantity, remarks)
                VALUES
                    (:pid, :uid, 'return', :qty, :remarks)
            ")->execute([
                ':pid'     => $productId,
                ':uid'     => $employeeId,
                ':qty'     => $qty,
                ':remarks' => 'Warranty claim — Warranty ID #' . $id . '. ' . $notes,
            ]);

            $pdo->commit();

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            back_with_errors(['id' => 'An error occurred: ' . $e->getMessage()], $_POST, 'claim', $id);
        }

        $_SESSION['success'] = 'claimed';
        header('Location: index.php');
        exit;
    }

    default:
        header('Location: index.php');
        exit;
}