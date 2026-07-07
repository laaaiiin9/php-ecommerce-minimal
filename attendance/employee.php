<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['employee', 'admin']);

$errors = $_SESSION['errors'] ?? [];
$reopenModal = null; // no modals on this page, kept for parity with other list pages
unset($_SESSION['errors']);

$success = $_SESSION['success'] ?? null;
$successMessages = [
    'timein'  => 'Timed in successfully.',
    'timeout' => 'Timed out successfully.',
];
unset($_SESSION['success']);

require_once '../config/database.php';

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$employeeId = $_SESSION['user']['id'];
$today = date('Y-m-d');

// ============================================================
// FETCH THIS EMPLOYEE'S ATTENDANCE HISTORY
// ============================================================
$stmt = $pdo->prepare("
    SELECT id, attendance_date, time_in, time_out, status, remarks
    FROM attendance
    WHERE employee_id = ?
    ORDER BY attendance_date DESC
");
$stmt->execute([$employeeId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$attendance = [];
foreach ($rows as $r) {
    $hours = null;
    if ($r['time_in'] && $r['time_out']) {
        $diffSeconds = strtotime($r['time_out']) - strtotime($r['time_in']);
        $hours = round($diffSeconds / 3600, 2);
    }

    $attendance[] = [
        'id' => (int) $r['id'],
        'date' => date('M j, Y', strtotime($r['attendance_date'])),
        'time_in' => $r['time_in'] ? date('g:i A', strtotime($r['time_in'])) : '—',
        'time_out' => $r['time_out'] ? date('g:i A', strtotime($r['time_out'])) : '—',
        'status' => $r['status'],
        'remarks' => $r['remarks'] ?? '',
        'hours' => $hours !== null ? $hours . ' hrs' : '—',
    ];
}

// ============================================================
// TODAY'S RECORD — determines which button is enabled
// ============================================================
$stmt = $pdo->prepare("
    SELECT id, time_in, time_out
    FROM attendance
    WHERE employee_id = ? AND attendance_date = ?
");
$stmt->execute([$employeeId, $today]);
$todayRecord = $stmt->fetch(PDO::FETCH_ASSOC);

$canTimeIn = !$todayRecord;
$canTimeOut = $todayRecord && $todayRecord['time_in'] && !$todayRecord['time_out'];
$doneForToday = $todayRecord && $todayRecord['time_in'] && $todayRecord['time_out'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "My Attendance" ?> - Retail Management System</title>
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
                            <h1>My Attendance</h1>
                            <p>Time in and out, and review your attendance history</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                    </div>
                </div>

                <!-- ============ TIME IN / TIME OUT CARD ============ -->
                <div class="card panel mb-3">

                    <?php if ($success && isset($successMessages[$success])): ?>
                        <div class="alert-success-custom" id="successAlert">
                            <i class="bi bi-check-circle"></i>
                            <?= htmlspecialchars($successMessages[$success]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger py-2 small" id="errorAlert">
                            <?= htmlspecialchars($errors['general'] ?? reset($errors)) ?>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 p-2">
                        <div>
                            <h4 class="mb-1">Today — <?= date('F j, Y') ?></h4>
                            <?php if ($doneForToday): ?>
                                <p class="text-muted mb-0">
                                    You've completed your attendance for today
                                    (<?= date('g:i A', strtotime($todayRecord['time_in'])) ?> –
                                    <?= date('g:i A', strtotime($todayRecord['time_out'])) ?>).
                                </p>
                            <?php elseif ($canTimeOut): ?>
                                <p class="text-muted mb-0">
                                    You timed in at <?= date('g:i A', strtotime($todayRecord['time_in'])) ?>. Don't
                                    forget to time out before you leave.
                                </p>
                            <?php else: ?>
                                <p class="text-muted mb-0">You haven't timed in yet today.</p>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex gap-2">
                            <form action="action.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="form_action" value="time_in">
                                <button type="submit" class="btn-custom" <?= $canTimeIn ? '' : 'disabled' ?>>
                                    <i class="bi bi-box-arrow-in-right me-1"></i> Time In
                                </button>
                            </form>
                            <form action="action.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="form_action" value="time_out">
                                <button type="submit" class="btn-custom" <?= $canTimeOut ? '' : 'disabled' ?>>
                                    <i class="bi bi-box-arrow-right me-1"></i> Time Out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- ============ ATTENDANCE HISTORY ============ -->
                <div class="card panel">

                    <div class="info-table">
                        <h4>Attendance History</h4>
                        <div class="filter-bar mb-3">
                            <div class="gap-2 filter-table">
                                <input type="text" id="searchInput" class="form-control"
                                    placeholder="Search by date (e.g. Jul 2026)">
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="product-table w-100">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Hours</th>
                                    <th>Status</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody id="attendanceTableBody">
                                <!-- rows injected by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div id="emptyState" class="table-empty-state d-none">
                        <i class="bi bi-inbox"></i>
                        No attendance records match your search.
                    </div>

                    <div class="table-footer">
                        <div class="result-count" id="resultCount"></div>
                        <ul class="pagination-custom" id="paginationControls"></ul>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <footer></footer>

    <script src="../assets/js/bootstrap.min.js"></script>
    <script>
        // ============================================================
        // Dataset from the database (via PHP)
        // ============================================================
        const allAttendance = <?= json_encode($attendance) ?>;
        const PAGE_SIZE = 10;

        let currentPage = 1;
        let filteredAttendance = [...allAttendance];

        const tbody = document.getElementById('attendanceTableBody');
        const emptyState = document.getElementById('emptyState');
        const resultCount = document.getElementById('resultCount');
        const paginationEl = document.getElementById('paginationControls');
        const searchInput = document.getElementById('searchInput');

        function updateDateTime() {
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const now = new Date();
            document.getElementById('topbarDateTime').innerHTML =
                `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()} &nbsp;|&nbsp; ${now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}`;
        }
        setInterval(updateDateTime, 1000);
        updateDateTime();

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str ?? '';
            return div.innerHTML;
        }

        function statusBadgeClass(status) {
            switch (status) {
                case 'present': return 'completed';
                case 'late': return 'pending';
                case 'absent': return 'cancelled';
                default: return 'pending';
            }
        }

        function applyFilters() {
            const q = searchInput.value.trim().toLowerCase();

            filteredAttendance = allAttendance.filter(item => {
                return !q || item.date.toLowerCase().includes(q);
            });

            currentPage = 1;
            render();
        }

        function render() {
            const total = filteredAttendance.length;
            const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
            currentPage = Math.min(currentPage, totalPages);

            const start = (currentPage - 1) * PAGE_SIZE;
            const pageItems = filteredAttendance.slice(start, start + PAGE_SIZE);

            tbody.innerHTML = '';
            emptyState.classList.toggle('d-none', pageItems.length !== 0);

            pageItems.forEach(item => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="fw-semibold">${escapeHtml(item.date)}</td>
                    <td>${escapeHtml(item.time_in)}</td>
                    <td>${escapeHtml(item.time_out)}</td>
                    <td>${escapeHtml(item.hours)}</td>
                    <td><span class="status-pill ${statusBadgeClass(item.status)}">${escapeHtml(item.status.charAt(0).toUpperCase() + item.status.slice(1))}</span></td>
                    <td>${escapeHtml(item.remarks)}</td>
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

        // auto-dismiss banners
        const successAlert = document.getElementById('successAlert');
        if (successAlert) setTimeout(() => successAlert.remove(), 4000);
        const errorAlert = document.getElementById('errorAlert');
        if (errorAlert) setTimeout(() => errorAlert.remove(), 5000);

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