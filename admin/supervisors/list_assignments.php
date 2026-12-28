<?php
// admin/supervisors/list_assignments.php
// Lists every supervisor-to-internship assignment.
// Faculty admins see only assignments for students in their faculty.

$pageTitle    = 'Supervision Assignments';
$pageSubtitle = 'University supervisor assignments and their progress';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Filters
// ============================================
$status     = isset($_GET['status'])     ? trim($_GET['status'])     : '';   // active|completed|cancelled
$progress   = isset($_GET['progress'])   ? trim($_GET['progress'])   : '';   // pending|done|all
$search     = isset($_GET['search'])     ? trim($_GET['search'])     : '';
$academicYear = isset($_GET['academic_year']) && is_string($_GET['academic_year'])
    && preg_match('/^\d{4}\/\d{4}$/D', trim($_GET['academic_year']))
    ? trim($_GET['academic_year'])
    : '';
$facultyId  = isset($_GET['faculty_id']) ? (int)$_GET['faculty_id']  : 0;
$supervisorId = isset($_GET['supervisor_id']) ? (int)$_GET['supervisor_id'] : 0;
$page       = isset($_GET['page'])       ? max(1, (int)$_GET['page']) : 1;
$perPage    = 20;
$offset     = ($page - 1) * $perPage;

// Sort whitelist
$sortWhitelist = ['assigned_at', 'student_name', 'supervisor_name', 'status'];
$sort  = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'assigned_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

// ============================================
// Faculty scope (main admin: null; faculty admin: id)
// ============================================
$facultyScope = getFacultyScope();
$pageSubtitle .= $facultyScope === null ? ' across all faculties' : ' in your faculty';

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["1=1"];
$params = [];

if (!empty($status) && in_array($status, ['active','completed','cancelled'], true)) {
    $whereConditions[] = "sa.status = ?";
    $params[] = $status;
}

if ($supervisorId > 0) {
    $whereConditions[] = "sa.supervisor_id = ?";
    $params[] = $supervisorId;
}

if ($academicYear !== '') {
    $whereConditions[] = 'i.academic_year = ?';
    $params[] = $academicYear;
}

if ($facultyId > 0) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyId;
}

// Faculty admin: force scope
if ($facultyScope !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = (int)$facultyScope;
}

if (!empty($search)) {
    $whereConditions[] = "(
        s.full_name LIKE ? OR
        s.student_number LIKE ? OR
        us.full_name LIKE ? OR
        us.email LIKE ? OR
        e.company_name LIKE ? OR
        i.title LIKE ?
    )";
    $s = '%' . $search . '%';
    for ($k = 0; $k < 6; $k++) $params[] = $s;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Sort field mapping (aliases for computed columns)
// ============================================
$sortColumn = 'sa.assigned_at';
switch ($sort) {
    case 'student_name':    $sortColumn = 's.full_name';         break;
    case 'supervisor_name': $sortColumn = 'us.full_name';        break;
    case 'status':          $sortColumn = 'sa.status';           break;
    case 'assigned_at':
    default:                $sortColumn = 'sa.assigned_at';      break;
}

// ============================================
// Progress filter needs HAVING — build separately
// ============================================
$having = '';
if ($progress === 'pending') {
    $having = 'HAVING pending_periods > 0';
} elseif ($progress === 'done') {
    $having = 'HAVING pending_periods = 0';
}

// ============================================
// Counts for tabs
// ============================================
$baseScopedWhere = "WHERE 1=1";
$baseScopedParams = [];
if ($facultyScope !== null) {
    $baseScopedWhere .= " AND s.faculty_id = ?";
    $baseScopedParams[] = (int)$facultyScope;
}

$statusCounts = [
    'all'       => dbFetchValue(
        "SELECT COUNT(*) FROM supervisor_assignments sa
         JOIN internships i ON sa.internship_id = i.internship_id
         JOIN students s    ON i.student_id    = s.student_id
         $baseScopedWhere", $baseScopedParams) ?: 0,
    'active'    => dbFetchValue(
        "SELECT COUNT(*) FROM supervisor_assignments sa
         JOIN internships i ON sa.internship_id = i.internship_id
         JOIN students s    ON i.student_id    = s.student_id
         $baseScopedWhere AND sa.status = 'active'", $baseScopedParams) ?: 0,
    'completed' => dbFetchValue(
        "SELECT COUNT(*) FROM supervisor_assignments sa
         JOIN internships i ON sa.internship_id = i.internship_id
         JOIN students s    ON i.student_id    = s.student_id
         $baseScopedWhere AND sa.status = 'completed'", $baseScopedParams) ?: 0,
    'cancelled' => dbFetchValue(
        "SELECT COUNT(*) FROM supervisor_assignments sa
         JOIN internships i ON sa.internship_id = i.internship_id
         JOIN students s    ON i.student_id    = s.student_id
         $baseScopedWhere AND sa.status = 'cancelled'", $baseScopedParams) ?: 0,
];

// ============================================
// Faculties for the dropdown (faculty admins see only their own, greyed)
// ============================================
if ($facultyScope !== null) {
    $faculties = dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?",
        [(int)$facultyScope]
    );
} else {
    $faculties = dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
    );
}

// Supervisors for the dropdown (only if not scoped)
$supervisorsDropdown = [];
if ($facultyScope === null) {
    $supervisorsDropdown = dbFetchAll(
        "SELECT supervisor_id, full_name, title FROM university_supervisors
         WHERE status = 'active' ORDER BY full_name"
    );
}

// ============================================
// Fetch assignments
// ============================================
$sql = "
    SELECT sa.*,
           us.supervisor_id, us.full_name AS supervisor_name, us.title AS supervisor_title,
           us.email AS supervisor_email, us.department AS supervisor_department,
           i.internship_id, i.title AS internship_title,
           i.start_date AS internship_start, i.end_date AS internship_end,
           s.student_id, s.full_name AS student_name, s.student_number,
           f.faculty_id, f.faculty_name,
           e.company_name,
           (SELECT COUNT(*) FROM supervision_periods sp
            WHERE sp.assignment_id = sa.assignment_id) AS total_periods,
           (SELECT COUNT(*) FROM supervision_periods sp
            WHERE sp.assignment_id = sa.assignment_id AND sp.status IN ('pending', 'inactive')) AS pending_periods,
           (SELECT COUNT(*) FROM supervision_periods sp
            WHERE sp.assignment_id = sa.assignment_id AND sp.status = 'done') AS done_periods
    FROM supervisor_assignments sa
    JOIN university_supervisors us ON sa.supervisor_id = us.supervisor_id
    JOIN internships i              ON sa.internship_id = i.internship_id
    JOIN students s                 ON i.student_id    = s.student_id
    JOIN employers e                ON i.employer_id   = e.employer_id
    LEFT JOIN faculties f           ON s.faculty_id    = f.faculty_id
    $whereClause
    $having
    ORDER BY $sortColumn $order
    LIMIT ? OFFSET ?
";

$queryParams = array_merge($params, [$perPage, $offset]);
$assignments = dbFetchAll($sql, $queryParams);

// Total count for pagination (respecting the filters above but without LIMIT)
// We count using a subquery so the HAVING clause works.
$countSql = "
    SELECT COUNT(*) FROM (
        SELECT sa.assignment_id
        FROM supervisor_assignments sa
        JOIN university_supervisors us ON sa.supervisor_id = us.supervisor_id
        JOIN internships i              ON sa.internship_id = i.internship_id
        JOIN students s                 ON i.student_id    = s.student_id
        JOIN employers e                ON i.employer_id   = e.employer_id
        LEFT JOIN faculties f           ON s.faculty_id    = f.faculty_id
        $whereClause
        GROUP BY sa.assignment_id
        $having
    ) AS filtered
";
$totalRows = (int)(dbFetchValue($countSql, $params) ?: 0);
$totalPages = $totalRows > 0 ? (int)ceil($totalRows / $perPage) : 1;

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="assignments-list-page">

    <!-- Page header actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/assign_supervisor.php" class="btn btn-primary">
             New Assignment
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/auto_assign_supervisors.php" class="btn btn-primary">
             Assign Supervisors Automatically
        </a>
        <?php if ($facultyScope === null): ?>
            <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php" class="btn btn-secondary">
                 All Supervisors
            </a>
        <?php endif; ?>
    </div>

    <!-- Status tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All <span class="tab-count"><?php echo $statusCounts['all']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'active', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'active' ? 'active' : ''; ?>">
             Active <span class="tab-count active"><?php echo $statusCounts['active']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'completed', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'completed' ? 'active' : ''; ?>">
             Completed <span class="tab-count done"><?php echo $statusCounts['completed']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'cancelled', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'cancelled' ? 'active' : ''; ?>">
             Cancelled <span class="tab-count"><?php echo $statusCounts['cancelled']; ?></span>
        </a>
    </div>

    <!-- Progress quick filter -->
    <div class="progress-filter">
        <span class="pf-label">Progress:</span>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['progress' => '', 'page' => 1])); ?>"
           class="pf-chip <?php echo $progress === '' ? 'active' : ''; ?>">All</a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['progress' => 'pending', 'page' => 1])); ?>"
           class="pf-chip <?php echo $progress === 'pending' ? 'active' : ''; ?>">Has pending periods</a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['progress' => 'done', 'page' => 1])); ?>"
           class="pf-chip <?php echo $progress === 'done' ? 'active' : ''; ?>"> All periods done</a>
    </div>

    <!-- Search & filter -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <div class="search-input-wrapper">
                    <input type="text" name="search" class="form-control"
                           placeholder="Search by student, supervisor, company, or internship..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <?php if ($facultyScope === null): ?>
                    <div class="filter-wrapper">
                        <select name="faculty_id" class="form-control" onchange="this.form.submit()">
                            <option value="">All Faculties</option>
                            <?php foreach ($faculties as $f): ?>
                                <option value="<?php echo (int)$f['faculty_id']; ?>"
                                        <?php echo ($facultyId === (int)$f['faculty_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($f['faculty_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-wrapper">
                        <select name="supervisor_id" class="form-control" onchange="this.form.submit()">
                            <option value="">All Supervisors</option>
                            <?php foreach ($supervisorsDropdown as $sv): ?>
                                <option value="<?php echo (int)$sv['supervisor_id']; ?>"
                                        <?php echo ($supervisorId === (int)$sv['supervisor_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(trim(($sv['title'] ?? '') . ' ' . $sv['full_name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                <input type="hidden" name="progress" value="<?php echo htmlspecialchars($progress); ?>">
                <?php if ($academicYear !== ''): ?>
                    <input type="hidden" name="academic_year" value="<?php echo htmlspecialchars($academicYear, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($status) || $facultyId > 0 || $supervisorId > 0 || $progress !== '' || $academicYear !== ''): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php"
                           class="btn btn-secondary">Clear</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results count -->
    <div class="results-count">
        <?php if ($totalRows > 0): ?>
            <p>Showing <strong><?php echo $totalRows; ?></strong>
               assignment<?php echo $totalRows === 1 ? '' : 's'; ?>
               <?php if ($totalPages > 1): ?>
                   — page <?php echo $page; ?> of <?php echo $totalPages; ?>
               <?php endif; ?>
            </p>
        <?php else: ?>
            <p>No assignments found.</p>
        <?php endif; ?>
    </div>

    <!-- Table -->
    <?php if (!empty($assignments)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'student_name', 'order' => ($sort === 'student_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Student
                                <?php if ($sort === 'student_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'supervisor_name', 'order' => ($sort === 'supervisor_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Supervisor
                                <?php if ($sort === 'supervisor_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Internship</th>
                        <th>Progress</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'status', 'order' => ($sort === 'status' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Status
                                <?php if ($sort === 'status'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $a):
                        $aid            = (int)$a['assignment_id'];
                        $total          = (int)$a['total_periods'];
                        $pending        = (int)$a['pending_periods'];
                        $done           = (int)$a['done_periods'];
                        $isFullyDone    = ($total > 0 && $pending === 0);
                        $statusClass    = htmlspecialchars($a['status']);
                        $supDisplay     = trim(($a['supervisor_title'] ?? '') . ' ' . ($a['supervisor_name'] ?? ''));
                    ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name">
                                        <?php echo htmlspecialchars($a['student_name']); ?>
                                    </div>
                                    <div class="student-meta">
                                        <?php echo htmlspecialchars($a['student_number']); ?>
                                        <?php if (!empty($a['faculty_name'])): ?>
                                            · <?php echo htmlspecialchars($a['faculty_name']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="supervisor-info">
                                    <div class="supervisor-name">
                                        <?php echo htmlspecialchars($supDisplay); ?>
                                    </div>
                                    <div class="supervisor-meta">
                                        <?php echo htmlspecialchars($a['supervisor_email']); ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="internship-info">
                                    <div class="internship-title">
                                        <?php echo htmlspecialchars($a['internship_title']); ?>
                                    </div>
                                    <div class="internship-meta">
                                         <?php echo htmlspecialchars($a['company_name']); ?>
                                    </div>
                                    <div class="internship-dates">
                                        <?php echo formatDate($a['internship_start'], 'd M Y'); ?>
                                        – <?php echo formatDate($a['internship_end'], 'd M Y'); ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="progress-cell">
                                    <?php if ($total === 0): ?>
                                        <span class="text-muted">—</span>
                                    <?php else: ?>
                                        <div class="progress-bar-wrapper">
                                            <div class="progress-bar" style="width: <?php echo $total > 0 ? round(($done / $total) * 100) : 0; ?>%"></div>
                                        </div>
                                        <div class="progress-text">
                                            <strong><?php echo $done; ?></strong> / <?php echo $total; ?> done
                                            <?php if ($pending > 0): ?>
                                                · <span class="pending-label"><?php echo $pending; ?> pending</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $statusClass; ?>">
                                    <?php
                                    $statusLabels = [
                                        'active'    => ' Active',
                                        'completed' => ' Completed',
                                        'cancelled' => ' Cancelled',
                                    ];
                                    echo $statusLabels[$a['status']] ?? ucfirst($a['status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/view_assignment.php?id=<?php echo $aid; ?>"
                                       class="btn btn-sm btn-primary" title="View">
                                         View
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/assign_supervisor.php?assignment_id=<?php echo $aid; ?>"
                                       class="btn btn-sm btn-secondary" title="Change Supervisor">
                                        Change Supervisor
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>"
                   class="page-link">← Prev</a>
            <?php endif; ?>

            <?php
            $startPage = max(1, $page - 2);
            $endPage   = min($totalPages, $page + 2);
            for ($p = $startPage; $p <= $endPage; $p++):
            ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $p])); ?>"
                   class="page-link <?php echo $p === $page ? 'active' : ''; ?>">
                    <?php echo $p; ?>
                </a>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>"
                   class="page-link">Next →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="card empty-state">
            <div class="empty-icon"></div>
            <h3>No assignments yet</h3>
            <p>
                <?php if ($facultyScope !== null): ?>
                    No supervisors have been assigned to internships in your faculty.
                <?php else: ?>
                    No university supervisors have been assigned to any internships.
                <?php endif; ?>
            </p>
            <a href="<?php echo BASE_URL; ?>/admin/supervisors/assign_supervisor.php" class="btn btn-primary">
                 Create the first assignment
            </a>
        </div>
    <?php endif; ?>

</div>

<style>
    .assignments-list-page { max-width: 1400px; margin: 0 auto; }

    .page-header-actions {
        display: flex; gap: 10px; justify-content: flex-end;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    /* Status tabs */
    .status-tabs {
        display: flex; gap: 4px; margin-bottom: 12px;
        border-bottom: 1px solid var(--border-color);
        overflow-x: auto;
    }
    .tab {
        padding: 10px 16px; text-decoration: none;
        color: var(--secondary-text); font-size: 14px; font-weight: 500;
        border-bottom: 2px solid transparent; margin-bottom: -1px;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .tab:hover { color: var(--accent-color); }
    .tab.active {
        color: var(--accent-color);
        border-bottom-color: var(--accent-color);
    }
    .tab-count {
        display: inline-block; margin-left: 6px;
        background: var(--page-bg); color: var(--secondary-text);
        font-size: 11px; font-weight: 700;
        padding: 1px 8px; border-radius: 50px;
    }
    .tab-count.active { background: #EDF7F3; color: #2D6B56; }
    .tab-count.done   { background: #E8F1FA; color: #2A4A6F; }

    /* Progress filter */
    .progress-filter {
        display: flex; align-items: center; gap: 8px;
        margin-bottom: 14px; flex-wrap: wrap;
        font-size: 13px;
    }
    .pf-label { color: var(--secondary-text); font-weight: 500; }
    .pf-chip {
        padding: 4px 12px; border-radius: 50px;
        text-decoration: none; font-size: 12.5px;
        color: var(--secondary-text);
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        transition: all 0.15s ease;
    }
    .pf-chip:hover { border-color: var(--accent-color); color: var(--accent-color); }
    .pf-chip.active {
        background: var(--accent-light, #E4ECF7);
        color: var(--accent-color);
        border-color: var(--accent-color);
        font-weight: 600;
    }

    /* Search & filter */
    .search-filter-section { margin-bottom: 16px; }
    .filter-form { width: 100%; }
    .filter-row {
        display: flex; gap: 10px; flex-wrap: wrap; align-items: center;
    }
    .search-input-wrapper {
        position: relative; flex: 1; min-width: 240px;
    }
    .search-input-wrapper .form-control { padding-right: 42px; }
    .search-btn {
        position: absolute; right: 4px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none; cursor: pointer;
        padding: 8px 10px; font-size: 14px;
    }
    .filter-wrapper { min-width: 180px; }
    .filter-actions { display: flex; gap: 8px; }

    .form-control {
        padding: 9px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    select.form-control { cursor: pointer; }

    .results-count {
        margin-bottom: 12px; font-size: 13.5px;
        color: var(--secondary-text);
    }
    .results-count strong { color: var(--primary-text); }
    .results-count p { margin: 0; }

    /* Card + table */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        overflow: hidden;
        margin-bottom: 20px;
    }
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    thead { background: var(--page-bg); }
    th {
        text-align: left; padding: 12px 16px;
        font-size: 12px; font-weight: 700;
        color: var(--secondary-text);
        text-transform: uppercase; letter-spacing: 0.4px;
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    td {
        padding: 14px 16px; border-bottom: 1px solid var(--border-color);
        vertical-align: middle;
    }
    tbody tr:hover { background: var(--page-bg); }
    tbody tr:last-child td { border-bottom: none; }

    .sort-link {
        color: inherit; text-decoration: none;
        display: inline-flex; align-items: center; gap: 4px;
    }
    .sort-link:hover { color: var(--accent-color); }
    .sort-icon { font-size: 10px; }

    /* Cell content */
    .student-name, .supervisor-name {
        font-weight: 600; color: var(--primary-text);
    }
    .student-meta, .supervisor-meta, .internship-meta, .internship-dates {
        font-size: 12px; color: var(--secondary-text);
        margin-top: 2px;
    }
    .internship-title { font-weight: 500; color: var(--primary-text); }

    /* Progress bar */
    .progress-cell { min-width: 150px; }
    .progress-bar-wrapper {
        height: 6px; background: var(--border-color);
        border-radius: 50px; overflow: hidden;
        margin-bottom: 6px;
    }
    .progress-bar {
        height: 100%; background: #7FB69E;
        transition: width 0.3s ease;
    }
    .progress-text {
        font-size: 12px; color: var(--secondary-text);
    }
    .progress-text strong { color: var(--primary-text); }
    .pending-label { color: #8A6D2A; }

    /* Status badges */
    .status-badge {
        display: inline-block;
        padding: 4px 12px; border-radius: 50px;
        font-size: 11.5px; font-weight: 700;
        letter-spacing: 0.3px;
        white-space: nowrap;
    }
    .status-badge.active    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.completed { background: #E8F1FA; color: #2A4A6F; }
    .status-badge.cancelled { background: #F0F1F3; color: #5A6472; }

    /* Action buttons */
    .action-buttons { display: flex; gap: 6px; }
    .btn {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 7px 14px; border-radius: 6px;
        font-size: 12.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
        white-space: nowrap;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 6px 12px; font-size: 12px; }

    .text-muted { color: var(--secondary-text); }

    /* Pagination */
    .pagination {
        display: flex; gap: 4px; justify-content: center;
        margin-top: 8px; flex-wrap: wrap;
    }
    .page-link {
        padding: 8px 14px; border-radius: 6px;
        text-decoration: none; font-size: 13px; font-weight: 500;
        color: var(--primary-text); background: var(--card-bg);
        border: 1px solid var(--border-color);
        transition: all 0.15s ease;
    }
    .page-link:hover {
        border-color: var(--accent-color); color: var(--accent-color);
    }
    .page-link.active {
        background: var(--accent-color); color: white;
        border-color: var(--accent-color);
    }

    /* Empty state */
    .empty-state {
        text-align: center; padding: 48px 24px;
    }
    .empty-icon { font-size: 42px; margin-bottom: 12px; }
    .empty-state h3 {
        font-size: 18px; color: var(--primary-text);
        margin: 0 0 8px 0;
    }
    .empty-state p {
        color: var(--secondary-text); margin: 0 0 20px 0;
        font-size: 14px;
    }

    @media (max-width: 900px) {
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { min-width: 0; }
        .filter-wrapper { min-width: 0; }
        .status-badge { font-size: 11px; padding: 3px 8px; }
        .action-buttons { flex-direction: column; }
    }

    @media (max-width: 640px) {
        .assignments-list-page { padding: 0 12px; }
        th, td { padding: 10px 12px; }
        .progress-cell { min-width: auto; }
        .status-tabs { padding-bottom: 4px; }
        .tab { padding: 8px 12px; font-size: 13px; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>