<?php
header('Content-Type: application/json');
require_once '../includes/session.php';
require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$input = file_get_contents('php://input');
$jsonData = json_decode($input, true);

$action = $jsonData['action'] ?? ($_POST['form_action'] ?? null);

// ===================================================================
// ACTION: checkout
// ===================================================================
if ($jsonData && $action === 'checkout') {

    // CSRF
    if (!isset($jsonData['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $jsonData['csrf_token'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid session or CSRF token. Please refresh and try again.']);
        exit;
    }

    $customerId = !empty($jsonData['customer_id']) ? (int) $jsonData['customer_id'] : null;
    $paymentType = in_array($jsonData['payment_type'] ?? '', ['full', 'down_payment']) ? $jsonData['payment_type'] : 'full';
    $paymentMethod = $jsonData['payment_method'] ?? 'cash';
    $referenceNumber = !empty($jsonData['reference_number']) ? trim($jsonData['reference_number']) : null;
    $paymentAmount = isset($jsonData['payment_amount']) ? (float) $jsonData['payment_amount'] : 0.0;
    $cartItems = $jsonData['items'] ?? [];

    if (empty($cartItems)) {
        echo json_encode(['status' => 'error', 'message' => 'Your shopping cart is empty.']);
        exit;
    }

    $validPaymentMethods = ['cash', 'gcash', 'bank_transfer', 'credit_card', 'debit_card'];
    if (!in_array($paymentMethod, $validPaymentMethods)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid payment method selected.']);
        exit;
    }

    if ($paymentMethod !== 'cash' && empty($referenceNumber)) {
        echo json_encode(['status' => 'error', 'message' => 'Reference number is required for digital payments.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $employeeId = $_SESSION['user']['id'];
        $verifiedItems = [];
        $calculatedSubtotal = 0.00;

        foreach ($cartItems as $item) {
            $productId = (int) $item['product_id'];
            $qty = (int) $item['qty'];

            if ($qty <= 0) {
                throw new Exception("Invalid quantity for product ID: {$productId}");
            }

            // Lock product row
            $stmt = $pdo->prepare("
                SELECT p.id, p.name, p.selling_price, p.status, p.warranty_months, COALESCE(i.stock, 0) AS inv_stock
                FROM products p
                LEFT JOIN inventory i ON i.product_id = p.id
                WHERE p.id = ? FOR UPDATE
            ");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new Exception("Product ID {$productId} does not exist.");
            }
            if ($product['status'] !== 'active') {
                throw new Exception("Product '{$product['name']}' is no longer active.");
            }
            if ((int) $product['inv_stock'] < $qty) {
                throw new Exception("Insufficient stock for '{$product['name']}'. Only {$product['inv_stock']} unit(s) available.");
            }

            $itemPrice = (float) $product['selling_price'];
            $itemSubtotal = $itemPrice * $qty;
            $calculatedSubtotal += $itemSubtotal;

            $verifiedItems[] = [
                'product_id' => $productId,
                'name' => $product['name'],
                'price' => $itemPrice,
                'quantity' => $qty,
                'subtotal' => $itemSubtotal,
                'warranty_months' => (int) $product['warranty_months'],
            ];
        }

        // Total = subtotal (no discount, no tax)
        $calculatedTotal = $calculatedSubtotal;

        // Validate payment amount
        if ($paymentType === 'full' && $paymentAmount < $calculatedTotal) {
            throw new Exception("Insufficient payment. Total due: ₱" . number_format($calculatedTotal, 2) . ". Paid: ₱" . number_format($paymentAmount, 2));
        }
        if ($paymentType === 'down_payment' && $paymentAmount <= 0) {
            throw new Exception("Down payment amount must be greater than zero.");
        }
        if ($paymentType === 'down_payment' && $paymentAmount > $calculatedTotal) {
            throw new Exception("Down payment cannot exceed the total amount of ₱" . number_format($calculatedTotal, 2));
        }

        // Determine payment_status & balance
        if ($paymentType === 'full') {
            $paymentStatus = 'paid';
            $balance = 0.00;
        } else {
            $balance = $calculatedTotal - $paymentAmount;
            $paymentStatus = $balance <= 0 ? 'paid' : 'partial';
        }

        // Receipt Number
        $receiptNumber = 'RCPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        // Insert Sale
        $saleStmt = $pdo->prepare("
            INSERT INTO sales
                (customer_id, employee_id, subtotal, total, payment_type, payment_status, balance, receipt_number, sale_date)
            VALUES
                (:customer_id, :employee_id, :subtotal, :total, :payment_type, :payment_status, :balance, :receipt_number, NOW())
        ");
        $saleStmt->execute([
            ':customer_id' => $customerId,
            ':employee_id' => $employeeId,
            ':subtotal' => $calculatedSubtotal,
            ':total' => $calculatedTotal,
            ':payment_type' => $paymentType,
            ':payment_status' => $paymentStatus,
            ':balance' => $balance,
            ':receipt_number' => $receiptNumber
        ]);

        $saleId = $pdo->lastInsertId();
        $updatedStocks = [];

        foreach ($verifiedItems as $item) {
            // Insert sale_items
            $itemStmt = $pdo->prepare("
                INSERT INTO sale_items (sale_id, product_id, quantity, price, subtotal)
                VALUES (:sale_id, :product_id, :quantity, :price, :subtotal)
            ");
            $itemStmt->execute([
                ':sale_id' => $saleId,
                ':product_id' => $item['product_id'],
                ':quantity' => $item['quantity'],
                ':price' => $item['price'],
                ':subtotal' => $item['subtotal']
            ]);

            $saleItemId = $pdo->lastInsertId();

            $warrantyStart = date('Y-m-d');

            if ($item['warranty_months'] > 0) {

                $warrantyEnd = date(
                    'Y-m-d',
                    strtotime("+{$item['warranty_months']} months", strtotime($warrantyStart))
                );

                $warrantyStmt = $pdo->prepare("
                INSERT INTO warranties
                (
                    sale_item_id,
                    customer_id,
                    warranty_start,
                    warranty_end,
                    status,
                    notes
                )
                VALUES
                (
                    :sale_item_id,
                    :customer_id,
                    :warranty_start,
                    :warranty_end,
                    :status,
                    :notes
                )
            ");

                $warrantyStmt->execute([
                    ':sale_item_id' => $saleItemId,
                    ':customer_id' => $customerId,
                    ':warranty_start' => $warrantyStart,
                    ':warranty_end' => $warrantyEnd,
                    ':status' => 'active',
                    ':notes' => ''
                ]);
            }

            // Decrement inventory.stock
            $invCheck = $pdo->prepare("SELECT id FROM inventory WHERE product_id = ?");
            $invCheck->execute([$item['product_id']]);
            if ($invCheck->fetch()) {
                $pdo->prepare("UPDATE inventory SET stock = stock - :qty WHERE product_id = :pid")
                    ->execute([':qty' => $item['quantity'], ':pid' => $item['product_id']]);
            } else {
                $pdo->prepare("INSERT INTO inventory (product_id, stock) VALUES (?, 0)")
                    ->execute([$item['product_id']]);
            }


            // Fetch new inventory stock to return to UI
            $newStockStmt = $pdo->prepare("SELECT COALESCE(i.stock, 0) FROM inventory i WHERE i.product_id = ?");
            $newStockStmt->execute([$item['product_id']]);
            $updatedStocks[$item['product_id']] = (int) $newStockStmt->fetchColumn();

            // Log inventory transaction
            $pdo->prepare("
                INSERT INTO inventory_transactions (product_id, user_id, type, quantity, remarks)
                VALUES (:pid, :uid, 'sale', :qty, :remarks)
            ")->execute([
                        ':pid' => $item['product_id'],
                        ':uid' => $employeeId,
                        ':qty' => $item['quantity'],
                        ':remarks' => "POS Checkout — {$receiptNumber}"
                    ]);
        }

        // Insert Payment record
        $pdo->prepare("
            INSERT INTO payments (sale_id, amount, payment_method, reference_number, received_by, payment_date)
            VALUES (:sale_id, :amount, :payment_method, :reference_number, :received_by, NOW())
        ")->execute([
                    ':sale_id' => $saleId,
                    ':amount' => $paymentAmount,
                    ':payment_method' => $paymentMethod,
                    ':reference_number' => $referenceNumber,
                    ':received_by' => $employeeId
                ]);

        $pdo->commit();

        $saleResponse = [
            'id' => $saleId,
            'receipt_number' => $receiptNumber,
            'subtotal' => $calculatedSubtotal,
            'total' => $calculatedTotal,
            'payment_type' => $paymentType,
            'payment_status' => $paymentStatus,
            'balance' => $balance,
            'payment_method' => $paymentMethod,
            'customer_id' => $customerId,
            'sale_date' => date('M d, Y h:i A')
        ];

        $cashierName = trim(($_SESSION['user']['first_name'] ?? '') . ' ' . ($_SESSION['user']['last_name'] ?? ''));

        echo json_encode([
            'status' => 'success',
            'message' => 'Sale checked out successfully.',
            'sale' => $saleResponse,
            'receipt_items' => $verifiedItems,
            'cashier' => $cashierName,
            'updated_stocks' => $updatedStocks
        ]);
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}

// ===================================================================
// ACTION: record_payment  — add a payment to a partial/unpaid sale
// ===================================================================
if ($jsonData && $action === 'record_payment') {

    // CSRF
    if (!isset($jsonData['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $jsonData['csrf_token'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF token.']);
        exit;
    }

    $saleId = isset($jsonData['sale_id']) ? (int) $jsonData['sale_id'] : 0;
    $amount = isset($jsonData['amount']) ? (float) $jsonData['amount'] : 0.0;
    $paymentMethod = $jsonData['payment_method'] ?? 'cash';
    $referenceNumber = !empty($jsonData['reference_number']) ? trim($jsonData['reference_number']) : null;
    $employeeId = $_SESSION['user']['id'];

    if ($saleId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid sale ID.']);
        exit;
    }
    if ($amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Payment amount must be greater than zero.']);
        exit;
    }
    $validMethods = ['cash', 'gcash', 'bank_transfer', 'credit_card', 'debit_card'];
    if (!in_array($paymentMethod, $validMethods)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid payment method.']);
        exit;
    }
    if ($paymentMethod !== 'cash' && empty($referenceNumber)) {
        echo json_encode(['status' => 'error', 'message' => 'Reference number is required for digital payments.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Lock the sale row
        $saleStmt = $pdo->prepare("SELECT id, total, balance, payment_status FROM sales WHERE id = ? FOR UPDATE");
        $saleStmt->execute([$saleId]);
        $sale = $saleStmt->fetch(PDO::FETCH_ASSOC);

        if (!$sale) {
            throw new Exception("Sale not found.");
        }
        if ($sale['payment_status'] === 'paid') {
            throw new Exception("This sale is already fully paid.");
        }

        $currentBalance = (float) $sale['balance'];

        if ($amount > $currentBalance) {
            throw new Exception("Amount ₱" . number_format($amount, 2) . " exceeds the remaining balance of ₱" . number_format($currentBalance, 2) . ".");
        }

        $newBalance = $currentBalance - $amount;
        $newStatus = ($newBalance <= 0.001) ? 'paid' : 'partial';
        $newBalance = ($newStatus === 'paid') ? 0.00 : $newBalance;

        // Update sale balance & status
        $pdo->prepare("UPDATE sales SET balance = :bal, payment_status = :status WHERE id = :id")
            ->execute([':bal' => $newBalance, ':status' => $newStatus, ':id' => $saleId]);

        // Insert payment record
        $pdo->prepare("
            INSERT INTO payments (sale_id, amount, payment_method, reference_number, received_by, payment_date)
            VALUES (:sale_id, :amount, :payment_method, :reference_number, :received_by, NOW())
        ")->execute([
                    ':sale_id' => $saleId,
                    ':amount' => $amount,
                    ':payment_method' => $paymentMethod,
                    ':reference_number' => $referenceNumber,
                    ':received_by' => $employeeId
                ]);

        $pdo->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Payment recorded successfully.',
            'new_balance' => $newBalance,
            'new_status' => $newStatus
        ]);
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}

// Default
echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;