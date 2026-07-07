<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

require_once '../config/database.php';

// The work-day start time used to decide "present" vs "late" on time in.
// Adjust to match your company's actual shift start.
const WORK_START_TIME = '09:00:00';

function back_with_error(string $message): void
{
    $_SESSION['errors'] = ['general' => $message];
    header('Location: employee.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: employee.php');
    exit;
}

// ---- CSRF check ----
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    back_with_error('Your session expired. Please refresh and try again.');
}

// Always use the logged-in employee's own id — never trust a posted id here.
$employeeId = $_SESSION['user']['id'];
$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');

$action = $_POST['form_action'] ?? '';

switch ($action) {

    // ================================================================
    // TIME IN — creates today's attendance row. Only one per day.
    // ================================================================
    case 'time_in': {
        $stmt = $pdo->prepare("
            SELECT id FROM attendance
            WHERE employee_id = ? AND attendance_date = ?
        ");
        $stmt->execute([$employeeId, $today]);

        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            back_with_error('You have already timed in today.');
        }

        $status = (strtotime($now) > strtotime($today . ' ' . WORK_START_TIME)) ? 'late' : 'present';

        $stmt = $pdo->prepare("
            INSERT INTO attendance (employee_id, attendance_date, time_in, status)
            VALUES (:employee_id, :attendance_date, :time_in, :status)
        ");
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':attendance_date' => $today,
            ':time_in' => $now,
            ':status' => $status,
        ]);

        $_SESSION['success'] = 'timein';
        header('Location: attendance.php');
        exit;
    }

    // ================================================================
    // TIME OUT — updates today's row. Must have timed in first, and
    // can only be done once per day.
    // ================================================================
    case 'time_out': {
        $stmt = $pdo->prepare("
            SELECT id, time_in, time_out FROM attendance
            WHERE employee_id = ? AND attendance_date = ?
        ");
        $stmt->execute([$employeeId, $today]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record || !$record['time_in']) {
            back_with_error('You need to time in first before timing out.');
        }

        if ($record['time_out']) {
            back_with_error('You have already timed out today.');
        }

        $stmt = $pdo->prepare("
            UPDATE attendance
            SET time_out = :time_out
            WHERE id = :id
        ");
        $stmt->execute([
            ':time_out' => $now,
            ':id' => $record['id'],
        ]);

        $_SESSION['success'] = 'timeout';
        header('Location: employee.php');
        exit;
    }

    default:
        header('Location: employee.php');
        exit;
}