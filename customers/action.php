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

        $first_name = $_POST['first_name'] ?? '';
        $last_name = $_POST['last_name'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $email = $_POST['email'] ?? '';
        $address = $_POST['address'] ?? '';

        $validator->required('first_name', $first_name);
        $validator->required('last_name', $last_name);
        $validator->required('phone', $phone);
        $validator->required('email', $email);
        $validator->required('address', $address);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'add');
        }

        $stmt = $pdo->prepare("
            INSERT INTO customers (first_name, last_name, phone, email, address)
            VALUES (:first_name, :last_name, :phone, :email, :address)
        ");
        $stmt->execute([
            ':first_name' => $first_name,
            ':last_name' => $last_name,
            ':phone' => $phone,
            ':email' => $email,
            ':address' => $address,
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

        $id = (int) ($_POST['id'] ?? 0);
        $first_name = $_POST['first_name'] ?? '';
        $last_name = $_POST['last_name'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $email = $_POST['email'] ?? '';
        $address = $_POST['address'] ?? '';

        $validator->required('id', (string) $id);
        $validator->required('first_name', $first_name);
        $validator->required('last_name', $last_name);
        $validator->required('phone', $phone);
        $validator->required('email', $email);
        $validator->required('address', $address);

        if (!$validator->passes()) {
            back_with_errors($validator->errors(), $_POST, 'edit', $id);
        }

        $stmt = $pdo->prepare("
            UPDATE customers
            SET first_name = :first_name, last_name = :last_name, phone = :phone, email = :email, address = :address
            WHERE id = :id
        ");
        $stmt->execute([
            ':first_name' => $first_name,
            ':last_name' => $last_name,
            ':phone' => $phone,
            ':email' => $email,
            ':address' => $address,
            ':id' => $id,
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
            $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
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