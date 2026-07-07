<?php
require_once '../includes/session.php';

require '../includes/auth_check.php';
require '../includes/role_check.php';
requireRole(['admin']);

require_once '../config/database.php';

// ============================================================
// FETCH ALL ATTENDANCE RECORDS (joined with employee name)
// ============================================================
$sql = "
    SELECT
        a.id,
        a.attendance_date,
        a.time_in,
        a.time_out,
        a.status,
        a.remarks,
        u.first_name,
        u.last_name
    FROM attendance a
    JOIN users u ON u.id = a.employee_id
    ORDER BY a.attendance_date DESC, a.time_in DESC
";
$stmt = $pdo->query($sql);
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
        'employee' => trim($r['first_name'] . ' ' . $r['last_name']),
        'date' => date('M j, Y', strtotime($r['attendance_date'])),
        'time_in' => $r['time_in'] ? date('g:i A', strtotime($r['time_in'])) : '—',
        'time_out' => $r['time_out'] ? date('g:i A', strtotime($r['time_out'])) : '—',
        'status' => $r['status'],
        'remarks' => $r['remarks'] ?? '',
        'hours' => $hours !== null ? $hours . ' hrs' : '—',
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?? "Attendance" ?> - Retail Management System</title>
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
                            <h1>Attendance</h1>
                            <p>All employee attendance records</p>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="topbar-date d-none d-sm-inline" id="topbarDateTime"></span>
                    </div>
                </div>

                <!-- ============ FILTER BAR + TABLE (READ ONLY) ============ -->
                <div class="card panel">

                    <div class="info-table">
                        <h4>Attendance Records</h4>
                        <div class="filter-bar mb-3">
                            <div class="gap-2 filter-table d-flex flex-wrap">
                                <input type="text" id="searchInput" class="form-control"
                                    placeholder="Search by employee name">
                                <select id="statusFilter" class="form-select" style="max-width: 180px;">
                                    <option value="">All statuses</option>
                                    <option value="present">Present</option>
                                    <option value="late">Late</option>
                                    <option value="absent">Absent</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="product-table w-100">
                            <thead>
                                <tr>
                                    <th>Employee</th>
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
        // Dataset from the database (via PHP) — display only, no actions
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
        const statusFilter = document.getElementById('statusFilter');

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
            const status = statusFilter.value;

            filteredAttendance = allAttendance.filter(item => {
                const matchesSearch = !q || item.employee.toLowerCase().includes(q);
                const matchesStatus = !status || item.status === status;
                return matchesSearch && matchesStatus;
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
                    <td class="fw-semibold">${escapeHtml(item.employee)}</td>
                    <td>${escapeHtml(item.date)}</td>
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

        // ---- live search + status filter ----
        searchInput.addEventListener('input', applyFilters);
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