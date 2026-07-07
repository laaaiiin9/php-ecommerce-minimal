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
    // CREATE (add stock entry for a product)
    // ================================================================
    case 'create': {
        $validator = new Validator($pdo);

        $name  = $_POST['name'] ?? '';

        $validator->required('name', $name);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'add');
        }

        $stmt = $pdo->prepare("
            INSERT INTO categories (name)
            VALUES (:name)
        ");
        $stmt->execute([
            ':name' => $name,
        ]);

        $_SESSION['success'] = 'create';
        header('Location: index.php');
        exit;
    }

    // ================================================================
    // UPDATE
    // ================================================================
    case 'update': {
        $validator = new Validator($pdo);

        $id        = (int) ($_POST['id'] ?? 0);
        $name  = $_POST['name'] ?? '';

        $validator->required('id', (string) $id);
        $validator->required('name', $name);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'edit', $id);
        }

        $stmt = $pdo->prepare("
            UPDATE categories
            SET name = :name
            WHERE id = :id
        ");
        $stmt->execute([
            ':name' => $name,
            ':id'         => $id,
        ]);

        $_SESSION['success'] = 'update';
        header('Location: index.php');
        exit;
    }

    // ================================================================
    // DELETE
    // ================================================================
    case 'delete': {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->execute([$id]);
        }

        $_SESSION['success'] = 'delete';
        header('Location: index.php');
        exit;
    }

    default:
        header('Location: index.php');
        exit;
}