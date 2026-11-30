<?php
// admin/supervisors/list_supervisors.php
// Lists all university supervisors.

$pageTitle = 'University Supervisors';
$pageSubtitle = 'Manage lecturers and staff who supervise student internships';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Filters
// ============================================
$status      = isset($_GET['status'])      ? trim($_GET['status'])      : '';
$search      = isset($_GET['search'])      ? trim($_GET['search'])      : '';
$facultyId   = isset($_GET['faculty_id'])  ? (int)$_GET['faculty_id']   : 0;
$page        = isset($_GET['page'])        ? max(1, (int)$_GET['page']) : 1;
$perPage     = 20;
$offset      = ($page - 1) * $perPage;

// Sort whitelist
$sortWhitelist = ['full_name', 'created_at', 'status', 'department'];
$sort  = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'full_name';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'desc') ? 'DESC' : 'ASC';

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["EXISTS (SELECT 1 FROM users active_user WHERE active_user.user_id = us.user_id AND active_user.is_deleted = 0)"];
$params = [];

if (!empty($status) && in_array($status, ['active','inactive'], true)) {
    $whereConditions[] = "us.status = ?";
    $params[] = $status;
}

if ($facultyId > 0) {
    $whereConditions[] = "us.faculty_id = ?";
    $params[] = $facultyId;
}

if (!empty($search)) {
    $whereConditions[] = "(
        us.full_name LIKE ? OR
        us.email LIKE ? OR
        us.staff_id LIKE ? OR
        us.department LIKE ?
    )";
    $s = '%' . $search . '%';
    $params[] = $s;
    $params[] = $s;
    $params[] = $s;
    $params[] = $s;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Counts
// ============================================
$totalSupervisors = dbFetchValue(
    "SELECT COUNT(*) FROM university_supervisors us $whereClause",
    $params
) ?: 0;
$totalPages = $totalSupervisors > 0 ? (int)ceil($totalSupervisors / $perPage) : 1;

$statusCounts = [
    'all'      => dbFetchValue("SELECT COUNT(*) FROM university_supervisors us WHERE EXISTS (SELECT 1 FROM users u WHERE u.user_id = us.user_id AND u.is_deleted = 0)") ?: 0,
    'active'   => dbFetchValue("SELECT COUNT(*) FROM university_supervisors us WHERE us.status = 'active' AND EXISTS (SELECT 1 FROM users u WHERE u.user_id = us.user_id AND u.is_deleted = 0)") ?: 0,
    'inactive' => dbFetchValue("SELECT COUNT(*) FROM university_supervisors us WHERE us.status = 'inactive' AND EXISTS (SELECT 1 FROM users u WHERE u.user_id = us.user_id AND u.is_deleted = 0)") ?: 0,
];

// ============================================
// Faculties for the dropdown
// ============================================
$faculties = dbFetchAll(
    "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
);

// ============================================
// Fetch supervisors
// ============================================
$supervisors = dbFetchAll(
    "SELECT us.*,
            f.faculty_name,
            u.email AS user_email,
            u.status AS user_status,
            u.role AS user_role,
            u.admin_scope,
            u.force_password_change,
            (SELECT COUNT(*) FROM supervisor_assignments sa
             WHERE sa.supervisor_id = us.supervisor_id AND sa.status = 'active') AS active_assignments,
            (SELECT COUNT(*) FROM supervision_periods sp
             JOIN supervisor_assignments sa2 ON sp.assignment_id = sa2.assignment_id
             WHERE sa2.supervisor_id = us.supervisor_id AND sp.status = 'pending') AS pending_supervisions
     FROM university_supervisors us
     LEFT JOIN faculties f ON us.faculty_id = f.faculty_id
     LEFT JOIN users u     ON us.user_id    = u.user_id
     $whereClause
     ORDER BY us.$sort $order
     LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $offset])
);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="supervisors-list-page">

    <!-- Page header actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php" class="btn btn-secondary">
             Bulk Upload
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php" class="btn btn-primary">
             Add Supervisor
        </a>
    </div>

    <div class="alert alert-info">
        <div class="alert-content">
            <span class="alert-icon">ℹ</span>
            <div>
                <strong>Grant Faculty Admin access to a university supervisor</strong>
                <p>Use the “Make Faculty Admin” button in that supervisor’s row. Students and employers cannot be assigned administrator access.</p>
            </div>
        </div>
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
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'inactive', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'inactive' ? 'active' : ''; ?>">
             Inactive <span class="tab-count inactive"><?php echo $statusCounts['inactive']; ?></span>
        </a>
    </div>

    <!-- Search & filter -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <div class="search-input-wrapper">
                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Search by name, email, staff ID, or department..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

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

                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($status) || $facultyId > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                           class="btn btn-secondary">Clear Filters</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results count -->
    <div class="results-count">
        <?php if ($totalSupervisors > 0): ?>
            <p>Showing <strong><?php echo $totalSupervisors; ?></strong>
               supervisor<?php echo $totalSupervisors === 1 ? '' : 's'; ?></p>
        <?php else: ?>
            <p>No supervisors found.</p>
        <?php endif; ?>
    </div>

    <!-- Table -->
    <?php if (!empty($supervisors)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'full_name', 'order' => ($sort === 'full_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Supervisor
                                <?php if ($sort === 'full_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Contact</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'department', 'order' => ($sort === 'department' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Department & Faculty
                                <?php if ($sort === 'department'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Assignments</th>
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
                    <?php foreach ($supervisors as $s):
                        $sid = (int)$s['supervisor_id'];
                        $isActive = ($s['status'] === 'active');
                    ?>
                        <tr>
                            <td>
                                <div class="supervisor-info">
                                    <div class="supervisor-name">
                                        <?php
                                        $display = trim(($s['title'] ?? '') . ' ' . ($s['full_name'] ?? ''));
                                        echo htmlspecialchars($display);
                                        ?>
                                    </div>
                                    <?php if (!empty($s['staff_id'])): ?>
                                        <div class="supervisor-staff">🆔 <?php echo htmlspecialchars($s['staff_id']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <div class="contact-email">
                                        <a href="mailto:<?php echo htmlspecialchars($s['email']); ?>">
                                            <?php echo htmlspecialchars($s['email']); ?>
                                        </a>
                                    </div>
                                    <?php if (!empty($s['phone'])): ?>
                                        <div class="contact-phone"><?php echo htmlspecialchars($s['phone']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="dept-info">
                                    <?php if (!empty($s['department'])): ?>
                                        <div class="dept-name"><?php echo htmlspecialchars($s['department']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($s['faculty_name'])): ?>
                                        <div class="dept-faculty"> <?php echo htmlspecialchars($s['faculty_name']); ?></div>
                                    <?php else: ?>
                                        <div class="dept-faculty text-muted">No faculty assigned</div>
                                    <?php endif; ?>
                                    <?php if ($s['user_role'] === 'admin'): ?>
                                        <span class="status-badge active">
                                            <?php echo $s['admin_scope'] === 'faculty' ? 'Faculty Admin' : 'Main Admin'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="assignment-info">
                                    <?php if ((int)$s['active_assignments'] > 0): ?>
                                        <div class="assign-active">
                                             <?php echo (int)$s['active_assignments']; ?> active
                                        </div>
                                    <?php endif; ?>
                                    <?php if ((int)$s['pending_supervisions'] > 0): ?>
                                        <div class="assign-pending">
                                            ⏳ <?php echo (int)$s['pending_supervisions']; ?> pending
                                        </div>
                                    <?php endif; ?>
                                    <?php if ((int)$s['active_assignments'] === 0 && (int)$s['pending_supervisions'] === 0): ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($s['status']); ?>">
                                    <?php echo $isActive ? ' Active' : ' Inactive'; ?>
                                </span>
                                <?php if (!empty($s['force_password_change'])): ?>
                                    <div style="margin-top:6px;">
                                        <span class="status-badge warning">PW Change</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <?php if ($isActive && $s['user_status'] === 'active' && in_array($s['user_role'], ['supervisor', 'admin'], true)): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/users/assign_admin_rights.php?id=<?php echo (int)$s['user_id']; ?>"
                                           class="action-icon"
                                           title="<?php echo $s['user_role'] === 'admin' ? 'Manage Faculty Admin access' : 'Grant Faculty Admin access'; ?>"
                                           aria-label="<?php echo $s['user_role'] === 'admin' ? 'Manage Faculty Admin access' : 'Grant Faculty Admin access'; ?>">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('users'); ?></span>
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/edit_supervisor.php?id=<?php echo $sid; ?>"
                                       class="action-icon" title="Edit supervisor" aria-label="Edit supervisor">
                                        <span class="btn-icon" aria-hidden="true"><?php echo navIcon('edit'); ?></span>
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/assign_supervisor.php?supervisor_id=<?php echo $sid; ?>"
                                       class="action-icon" title="Assign supervisor" aria-label="Assign supervisor">
                                        <span class="btn-icon" aria-hidden="true"><?php echo navIcon('clipboard'); ?></span>
                                    </a>

                                    <form method="POST"
                                          action="<?php echo BASE_URL; ?>/admin/supervisors/toggle_supervisor_status.php"
                                          style="display:inline;"
                                          onsubmit="return confirm('<?php echo $isActive ? 'Deactivate' : 'Activate'; ?> this supervisor?');">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="supervisor_id" value="<?php echo $sid; ?>">
                                        <button type="submit"
                                                class="action-icon"
                                                title="<?php echo $isActive ? 'Deactivate' : 'Activate'; ?>">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon($isActive ? 'pause' : 'play'); ?></span>
                                        </button>
                                    </form>
                                    <form method="POST"
                                          action="<?php echo BASE_URL; ?>/admin/supervisors/delete_supervisor.php"
                                          style="display:inline;"
                                          onsubmit="return confirm('Permanently delete this supervisor and all related assignments and supervision history? This cannot be undone.');">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="supervisor_id" value="<?php echo $sid; ?>">
                                        <button type="submit" class="action-icon" title="Delete supervisor" aria-label="Delete supervisor">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('trash'); ?></span>
                                        </button>
                                    </form>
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
            <h3>No supervisors found</h3>
            <p>
                <?php if (!empty($search) || !empty($status) || $facultyId > 0): ?>
                    No supervisors match the current filters. Try clearing them.
                <?php else: ?>
                    No university supervisors have been added yet.
                <?php endif; ?>
            </p>
            <?php if (!empty($search) || !empty($status) || $facultyId > 0): ?>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                   class="btn btn-secondary">Clear Filters</a>
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php"
                   class="btn btn-primary"> Add the first supervisor</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<style>
    .supervisors-list-page { max-width: 1400px; margin: 0 auto; }

    .page-header-actions {
        display: flex; gap: 10px; justify-content: flex-end;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    /* Status tabs */
    .status-tabs {
        display: flex; gap: 4px; margin-bottom: 14px;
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
    .tab-count.active   { background: #EDF7F3; color: #2D6B56; }
    .tab-count.inactive { background: #F0F1F3; color: #5A6472; }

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
    .supervisor-name { font-weight: 600; color: var(--primary-text); }
    .supervisor-staff {
        font-size: 12px; color: var(--secondary-text); margin-top: 2px;
    }
    .contact-email a {
        color: var(--accent-color); text-decoration: none;
    }
    .contact-email a:hover { text-decoration: underline; }
    .contact-phone {
        font-size: 12px; color: var(--secondary-text); margin-top: 2px;
    }
    .dept-name { font-weight: 500; color: var(--primary-text); }
    .dept-faculty {
        font-size: 12px; color: var(--secondary-text); margin-top: 2px;
    }
    .text-muted { color: var(--secondary-text); }

    /* Assignments */
    .assign-active  { font-size: 13px; color: #2D6B56; font-weight: 500; }
    .assign-pending { font-size: 13px; color: #8A6D2A; font-weight: 500; margin-top: 2px; }

    /* Status badges */
    .status-badge {
        display: inline-block;
        padding: 4px 12px; border-radius: 50px;
        font-size: 11.5px; font-weight: 700;
        letter-spacing: 0.3px;
        white-space: nowrap;
    }
    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.inactive { background: #F0F1F3; color: #5A6472; }
    .status-badge.warning  { background: #FDF7EB; color: #8A6D2A; font-size: 10px; }

    /* Action buttons */
    .action-buttons {
        display: flex; gap: 6px; align-items: center; flex-wrap: nowrap; white-space: nowrap;
    }
    .action-buttons form { display: inline-flex; margin: 0; }
    .action-icon {
        width: 32px; min-width: 32px; height: 32px; min-height: 32px;
        padding: 0; display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid #D9DEE7; border-radius: 6px; background: #FFFFFF;
        color: #4B5563; text-decoration: none; cursor: pointer; box-sizing: border-box;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .action-icon:hover, .action-icon:focus-visible {
        background: #F3F4F6; border-color: #B8C0CC; color: #1F2937; outline: none;
    }
    .action-icon:focus-visible { box-shadow: 0 0 0 2px #FFFFFF, 0 0 0 4px #9CA3AF; }
    .action-icon .btn-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 16px; height: 16px;
    }
    .action-icon .btn-icon svg { width: 16px; height: 16px; display: block; }
    table tbody td:last-child { min-width: 210px; width: 210px; }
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
    .btn-warning   { background: #E4B75B; color: #4A3C15; border-color: #E4B75B; }
    .btn-warning:hover { background: #D4A94A; border-color: #D4A94A; }
    .btn-success   { background: #7FB69E; color: white; border-color: #7FB69E; }
    .btn-success:hover { background: #6BA68E; border-color: #6BA68E; }
    .btn-sm { padding: 6px 12px; font-size: 12px; }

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
        .action-buttons { flex-direction: row; }
    }

    @media (max-width: 640px) {
        .supervisors-list-page { padding: 0 12px; }
        th, td { padding: 10px 12px; }
        .status-tabs { padding-bottom: 4px; }
        .tab { padding: 8px 12px; font-size: 13px; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>