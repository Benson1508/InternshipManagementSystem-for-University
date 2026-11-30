<?php
// admin/users/list_users.php - List users
// Scoped: faculty admins see only admins + students from their faculty.
// Main admins see all users.

$pageTitle = 'Users';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Faculty scope
// ============================================
$facultyScope = getFacultyScope();
$isMainAdmin  = ($facultyScope === null);

$pageSubtitle = $isMainAdmin
    ? 'Manage all users in the system'
    : 'Students and faculty administrators in your faculty';

// ============================================
// Filters
// ============================================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$role   = isset($_GET['role'])   ? trim($_GET['role'])   : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$page   = isset($_GET['page'])   ? max(1, (int)$_GET['page']) : 1;

if (!in_array($role, $isMainAdmin ? ['', 'admin', 'employer', 'student'] : ['', 'admin', 'student'], true)) {
    $role = '';
}

// Sort whitelist
$sortWhitelist = ['email', 'created_at', 'status', 'role'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'created_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause
//
// Faculty admin sees:
//   - faculty admins assigned to their faculty
//   - students belonging to their faculty
//
// Main admin sees: everyone.
// ============================================
$whereConditions = ["u.is_deleted = 0"];
$params = [];

if ($facultyScope !== null) {
    $whereConditions[] = "(
        ((u.role = 'admin' OR u.role = 'supervisor') AND u.admin_scope = 'faculty' AND u.faculty_id = ?)
        OR (u.role = 'student' AND EXISTS (
                SELECT 1 FROM students st WHERE st.user_id = u.user_id AND st.faculty_id = ?
            ))
    )";
    $params[] = $facultyScope;
    $params[] = $facultyScope;
}

if (!empty($search)) {
    $searchCondition = "(u.email LIKE ? OR
        EXISTS (SELECT 1 FROM students s WHERE s.user_id = u.user_id AND (s.full_name LIKE ? OR s.student_number LIKE ?))";
    if ($isMainAdmin) {
        $searchCondition .= " OR EXISTS (SELECT 1 FROM employers e WHERE e.user_id = u.user_id AND (e.company_name LIKE ? OR e.contact_name LIKE ?))
                              OR EXISTS (SELECT 1 FROM university_supervisors us WHERE us.user_id = u.user_id AND (us.full_name LIKE ? OR us.staff_id LIKE ? OR us.department LIKE ?))";
    } else {
        $searchCondition .= " OR EXISTS (SELECT 1 FROM university_supervisors us WHERE us.user_id = u.user_id AND (us.full_name LIKE ? OR us.staff_id LIKE ? OR us.department LIKE ?))";
    }
    $whereConditions[] = $searchCondition . ')';
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    if ($isMainAdmin) {
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
    } else {
        $params[] = $searchParam;
        $params[] = $searchParam;
        $params[] = $searchParam;
    }
}

if (!empty($role) && in_array($role, $isMainAdmin ? ['admin', 'employer', 'student'] : ['admin', 'student'], true)) {
    if ($role === 'admin') {
        $whereConditions[] = "(u.role = 'admin' OR (u.role = 'supervisor' AND u.admin_scope = 'faculty'))";
    } else {
        $whereConditions[] = "u.role = ?";
        $params[] = $role;
    }
}

if (!empty($status) && in_array($status, ['active', 'disabled'], true)) {
    $whereConditions[] = "u.status = ?";
    $params[] = $status;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Assign staff IDs to legacy supervisor records that do not have one.
$missingStaffProfiles = dbFetchAll(
    "SELECT supervisor_id FROM university_supervisors
     WHERE staff_id IS NULL OR TRIM(staff_id) = ''
     ORDER BY supervisor_id ASC"
);
foreach ($missingStaffProfiles as $missingStaffProfile) {
    dbUpdate(
        'university_supervisors',
        ['staff_id' => generateStaffId()],
        'supervisor_id = ?',
        [(int)$missingStaffProfile['supervisor_id']]
    );
}

// ============================================
// Total count
// ============================================
$totalUsers = dbFetchValue("SELECT COUNT(*) FROM users u $whereClause", $params) ?: 0;
$totalPages = $totalUsers > 0 ? (int)ceil($totalUsers / $perPage) : 1;

// ============================================
// Fetch users
// ============================================
$sql = "SELECT u.*,
            s.full_name as student_name,
            s.student_number,
            s.registration_number,
            s.course,
            e.company_name,
            e.contact_name as employer_contact,
            e.contact_phone as employer_phone,
            e.contact_email as employer_email,
            e.industry,
            us.full_name as supervisor_name,
            us.title as supervisor_title,
            us.staff_id,
            us.department,
            us.status as supervisor_status,
            EXISTS (SELECT 1 FROM university_supervisors us
                    WHERE us.user_id = u.user_id AND us.status = 'active') as has_supervisor,
            (SELECT COUNT(*) FROM students s2 WHERE s2.user_id = u.user_id) as has_student,
            (SELECT COUNT(*) FROM employers e2 WHERE e2.user_id = u.user_id) as has_employer,
            (SELECT COUNT(*) FROM university_supervisors us2 WHERE us2.user_id = u.user_id) as has_supervisor_profile
        FROM users u
        LEFT JOIN students s ON u.user_id = s.user_id
        LEFT JOIN employers e ON u.user_id = e.user_id
        LEFT JOIN university_supervisors us ON u.user_id = us.user_id
        $whereClause
        ORDER BY u.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$users = dbFetchAll($sql, $params);

// ============================================
// Role counts — scoped
// ============================================
if ($facultyScope !== null) {
    $roleCounts = [
        'admin' => dbFetchValue(
            "SELECT COUNT(*) FROM users
             WHERE role IN ('admin', 'supervisor') AND admin_scope = 'faculty'
               AND faculty_id = ? AND is_deleted = 0",
            [$facultyScope]
        ) ?: 0,
        'employer' => 0,
        'student'  => dbFetchValue(
            "SELECT COUNT(*) FROM users u
             JOIN students s ON u.user_id = s.user_id
             WHERE u.role = 'student' AND u.is_deleted = 0 AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
    ];
} else {
    $roleCounts = [
        'admin'    => dbFetchValue("SELECT COUNT(*) FROM users WHERE is_deleted = 0 AND (role = 'admin' OR (role = 'supervisor' AND admin_scope = 'faculty'))"),
        'employer' => dbCount('users', 'role = "employer" AND is_deleted = 0'),
        'student'  => dbCount('users', 'role = "student"  AND is_deleted = 0'),
    ];
}

// ============================================
// Status counts — scoped
// ============================================
if ($facultyScope !== null) {
    $activeFilter = "(
        (role IN ('admin', 'supervisor') AND admin_scope = 'faculty' AND faculty_id = " . (int)$facultyScope . ")
        OR (role = 'student' AND EXISTS (
                SELECT 1 FROM students st WHERE st.user_id = users.user_id AND st.faculty_id = " . (int)$facultyScope . "
            ))
    ) AND is_deleted = 0";
    $statusCounts = [
        'active'   => dbCount('users', "status = 'active' AND "   . $activeFilter),
        'disabled' => dbCount('users', "status = 'disabled' AND " . $activeFilter),
    ];
} else {
    $statusCounts = [
        'active'   => dbCount('users', 'status = "active"   AND is_deleted = 0'),
        'disabled' => dbCount('users', 'status = "disabled" AND is_deleted = 0'),
    ];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="users-list-page">

    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/users/add_user.php" class="btn btn-primary">
            <span class="btn-icon"></span> Add User
        </a>
        <?php if ($isMainAdmin): ?>
            <a href="<?php echo BASE_URL; ?>/admin/users/export_users.php" class="btn btn-secondary">
                <span class="btn-icon"></span> Export
            </a>
        <?php endif; ?>
    </div>

    <!-- Role Filter Tabs -->
    <div class="role-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['role' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($role) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo array_sum($roleCounts); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['role' => 'admin', 'page' => 1])); ?>"
           class="tab <?php echo $role === 'admin' ? 'active' : ''; ?>">
            <?php echo $isMainAdmin ? 'Administrators' : 'Faculty Admins'; ?>
            <span class="tab-count admin"><?php echo $roleCounts['admin']; ?></span>
        </a>
        <?php if ($isMainAdmin): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['role' => 'employer', 'page' => 1])); ?>"
           class="tab <?php echo $role === 'employer' ? 'active' : ''; ?>">
             Employer
            <span class="tab-count employer"><?php echo $roleCounts['employer']; ?></span>
        </a>
        <?php endif; ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['role' => 'student', 'page' => 1])); ?>"
           class="tab <?php echo $role === 'student' ? 'active' : ''; ?>">
            ‍ Student
            <span class="tab-count student"><?php echo $roleCounts['student']; ?></span>
        </a>
    </div>

    <!-- Search and Filter -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <div class="search-input-wrapper">
                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Search by email, name, company, or student number..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <div class="filter-wrapper">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <?php foreach ($statusCounts as $value => $count): ?>
                            <option value="<?php echo $value; ?>"
                                    <?php echo ($status === $value) ? 'selected' : ''; ?>>
                                <?php echo ucfirst($value); ?> (<?php echo $count; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($role) || !empty($status)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalUsers > 0): ?>
            <p>
                Showing <strong><?php echo $totalUsers; ?></strong>
                user<?php echo $totalUsers === 1 ? '' : 's'; ?>
                <?php echo $isMainAdmin ? '' : ' visible to you'; ?>
            </p>
        <?php else: ?>
            <p>No users found.</p>
        <?php endif; ?>
    </div>

    <!-- Users Table -->
    <?php if (!empty($users)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'email', 'order' => ($sort === 'email' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Email
                                <?php if ($sort === 'email'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Details</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'created_at', 'order' => ($sort === 'created_at' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Created
                                <?php if ($sort === 'created_at'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <?php if ($user['has_student']): ?>
                                    <div class="detail-info">
                                        <strong><?php echo htmlspecialchars($user['student_name']); ?></strong>
                                    </div>
                                <?php elseif ($user['has_employer']): ?>
                                    <div class="detail-info">
                                        <strong><?php echo htmlspecialchars($user['employer_contact']); ?></strong>
                                    </div>
                                <?php elseif ($user['has_supervisor_profile']): ?>
                                    <div class="detail-info">
                                        <strong><?php echo htmlspecialchars(trim(($user['supervisor_title'] ?? '') . ' ' . ($user['supervisor_name'] ?? ''))); ?></strong>
                                    </div>
                                <?php elseif (!empty($user['full_name'])): ?>
                                    <div class="detail-info">
                                        <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="user-info">
                                    <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
                                </div>
                            </td>
                            <td>
                                <?php if ($user['has_student']): ?>
                                    <div class="detail-info">
                                        <div><strong>Student No:</strong> <?php echo htmlspecialchars($user['student_number']); ?></div>
                                        <div><strong>Reg. No:</strong> <?php echo htmlspecialchars($user['registration_number']); ?></div>
                                        <div><?php echo htmlspecialchars($user['course']); ?></div>
                                    </div>
                                <?php elseif ($user['has_employer']): ?>
                                    <div class="detail-info">
                                        <div> <?php echo htmlspecialchars($user['industry']); ?></div>
                                        <div><strong>Contact:</strong> <?php echo htmlspecialchars($user['employer_contact']); ?></div>
                                        <div><strong>Phone:</strong> <?php echo htmlspecialchars($user['employer_phone']); ?></div>
                                    </div>
                                <?php elseif ($user['has_supervisor_profile']): ?>
                                    <div class="detail-info">
                                        <div><strong>Staff ID:</strong> <?php echo htmlspecialchars($user['staff_id'] ?: '-'); ?></div>
                                        <div><?php echo htmlspecialchars($user['department'] ?: 'University Supervisor'); ?></div>
                                    </div>
                                <?php elseif ($user['role'] === 'admin'): ?>
                                    <div class="detail-info">
                                        <div class="admin-scope">
                                            <?php if ($user['role'] === 'supervisor' && $user['admin_scope'] === 'faculty'): ?>
                                                 Faculty Admin & Supervisor
                                            <?php elseif ($user['admin_scope'] === 'main'): ?>
                                                 Main Admin
                                            <?php else: ?>
                                                 Faculty Admin
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="role-badge <?php echo htmlspecialchars($user['role']); ?>">
                                    <?php echo $user['role'] === 'supervisor' && $user['admin_scope'] === 'faculty'
                                        ? 'Faculty Admin & Supervisor'
                                        : ucfirst(htmlspecialchars($user['role'])); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($user['status']); ?>">
                                    <?php echo ucfirst(htmlspecialchars($user['status'])); ?>
                                </span>
                                <?php if ($user['force_password_change']): ?>
                                    <span class="status-badge warning">PW Change</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="created-info">
                                    <div><?php echo formatDate($user['created_at'], 'd M Y'); ?></div>
                                    <div class="created-time"><?php echo formatDate($user['created_at'], 'H:i'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$user['user_id']; ?>"
                                                                    class="action-icon" title="View user" aria-label="View user">
                                                     <span class="btn-icon" aria-hidden="true"><?php echo navIcon('eye'); ?></span>
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/users/edit_user.php?id=<?php echo (int)$user['user_id']; ?>"
                                                                    class="action-icon" title="Edit user" aria-label="Edit user">
                                                     <span class="btn-icon" aria-hidden="true"><?php echo navIcon('edit'); ?></span>
                                    </a>

                                    <?php
                                    // Only active university supervisors can be granted admin access.
                                    if ($isMainAdmin && $user['has_supervisor'] && in_array($user['role'], ['supervisor', 'admin'], true)):
                                    ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/users/assign_admin_rights.php?id=<?php echo (int)$user['user_id']; ?>"
                                           class="action-icon"
                                           title="<?php echo $user['role'] === 'admin' ? 'Manage Admin Access' : 'Grant Faculty Admin Access'; ?>"
                                           aria-label="<?php echo $user['role'] === 'admin' ? 'Manage Admin Access' : 'Grant Faculty Admin Access'; ?>">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('users'); ?></span>
                                        </a>
                                    <?php endif; ?>

                                    <?php if ($user['status'] === 'active'): ?>
                                        <button onclick="toggleStatus(<?php echo (int)$user['user_id']; ?>, 'disabled', '<?php echo htmlspecialchars($user['email'], ENT_QUOTES); ?>')"
                                                class="action-icon" title="Disable user" aria-label="Disable user">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('pause'); ?></span>
                                        </button>
                                    <?php else: ?>
                                        <button onclick="toggleStatus(<?php echo (int)$user['user_id']; ?>, 'active', '<?php echo htmlspecialchars($user['email'], ENT_QUOTES); ?>')"
                                                class="action-icon" title="Enable user" aria-label="Enable user">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('play'); ?></span>
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/users/delete_user.php?id=<?php echo (int)$user['user_id']; ?>"
                                           class="action-icon" title="Delete user" aria-label="Delete user">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('trash'); ?></span>
                                        </a>
                                    <?php endif; ?>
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
    <div class="pagination-section">
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>"
                   class="page-link">&laquo; Previous</a>
            <?php endif; ?>

            <?php
            $startPage = max(1, $page - 2);
            $endPage   = min($totalPages, $page + 2);

            if ($startPage > 1): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>"
                   class="page-link">1</a>
                <?php if ($startPage > 2): ?>
                    <span class="page-ellipsis">...</span>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"
                   class="page-link <?php echo ($i === $page) ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>

            <?php if ($endPage < $totalPages): ?>
                <?php if ($endPage < $totalPages - 1): ?>
                    <span class="page-ellipsis">...</span>
                <?php endif; ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $totalPages])); ?>"
                   class="page-link"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>"
                   class="page-link">Next &raquo;</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Users Found</h3>
            <p>
                <?php echo $isMainAdmin
                    ? 'There are currently no users in the system.'
                    : 'There are no users in your faculty. Employers appear here as well.'; ?>
            </p>
            <a href="<?php echo BASE_URL; ?>/admin/users/add_user.php" class="btn btn-primary">
                Add a User
            </a>
        </div>
    <?php endif; ?>
</div>

<style>
    .users-list-page { max-width: 1200px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    .role-tabs {
        display: flex; gap: 4px;
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 4px;
        margin-bottom: 20px; overflow-x: auto;
    }

    .tab {
        display: flex; align-items: center; gap: 8px;
        padding: 10px 20px; border-radius: 8px;
        color: var(--secondary-text); text-decoration: none;
        font-size: 14px; font-weight: 500;
        transition: all 0.2s ease; white-space: nowrap;
    }

    .tab:hover { background: var(--page-bg); color: var(--primary-text); }
    .tab.active { background: var(--accent-color); color: white; }

    .tab-count {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 0 8px; border-radius: 50px;
        font-size: 11px; font-weight: 600;
        background: var(--page-bg); color: var(--secondary-text);
        min-width: 20px; height: 20px;
    }

    .tab.active .tab-count { background: rgba(255,255,255,0.2); color: white; }
    .tab-count.admin    { background: #EBF2FA; color: #2A4A6F; }
    .tab-count.employer { background: #EDF7F3; color: #2D6B56; }
    .tab-count.student  { background: #FDF7EB; color: #8A6D2A; }

    .search-filter-section {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 16px 20px; margin-bottom: 16px;
    }

    .filter-form { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
    .filter-row { display: flex; flex-wrap: wrap; gap: 12px; width: 100%; align-items: center; }

    .search-input-wrapper { flex: 2; position: relative; min-width: 200px; }
    .search-input-wrapper .form-control { padding-right: 44px; height: 44px; border-radius: 8px; width: 100%; }

    .search-btn {
        position: absolute; right: 4px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none; padding: 8px 12px;
        cursor: pointer; font-size: 18px; color: var(--secondary-text);
        border-radius: 6px;
    }
    .search-btn:hover { background: var(--page-bg); color: var(--primary-text); }

    .filter-wrapper { min-width: 150px; flex: 1; }
    .filter-wrapper .form-control { height: 44px; border-radius: 8px; cursor: pointer; width: 100%; }
    .filter-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

    .results-count {
        margin-bottom: 16px; padding: 8px 0;
        color: var(--secondary-text); font-size: 14px;
    }
    .results-count strong { color: var(--primary-text); }

    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    table thead th {
        text-align: left; padding: 12px 14px;
        background: var(--page-bg); color: var(--secondary-text);
        font-weight: 600; font-size: 12px; text-transform: uppercase;
        letter-spacing: 0.3px; border-bottom: 2px solid var(--border-color);
        white-space: nowrap;
    }
    table tbody td {
        padding: 12px 14px; border-bottom: 1px solid var(--border-color);
        color: var(--primary-text); vertical-align: middle;
    }
    table tbody tr:hover td { background: var(--page-bg); }

    .sort-link { color: var(--secondary-text); text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
    .sort-link:hover { color: var(--primary-text); }
    .sort-icon { font-size: 10px; }

    .user-info { display: flex; flex-direction: column; gap: 1px; }
    .user-email { font-weight: 600; color: var(--primary-text); }
    .user-name { font-size: 13px; color: var(--secondary-text); }
    .user-number { font-size: 12px; color: var(--secondary-text); }

    .detail-info { display: flex; flex-direction: column; gap: 2px; font-size: 13px; color: var(--secondary-text); }
    .admin-scope { font-weight: 500; color: var(--primary-text); }

    .role-badge {
        display: inline-block; padding: 3px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .role-badge.admin    { background: #EBF2FA; color: #2A4A6F; }
    .role-badge.employer { background: #EDF7F3; color: #2D6B56; }
    .role-badge.student  { background: #FDF7EB; color: #8A6D2A; }

    .status-badge {
        display: inline-block; padding: 3px 10px; border-radius: 50px;
        font-size: 11px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.disabled { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.warning  { background: #FDF7EB; color: #8A6D2A; }

    .created-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .created-time { font-size: 11px; color: var(--secondary-text); }

    .action-buttons {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        gap: 6px;
        flex-wrap: nowrap;
        white-space: nowrap;
    }
    .action-icon {
        width: 32px;
        min-width: 32px;
        height: 32px;
        min-height: 32px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #D9DEE7;
        border-radius: 6px;
        background: #FFFFFF;
        color: #4B5563;
        text-decoration: none;
        cursor: pointer;
        box-sizing: border-box;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }
    .action-icon:hover,
    .action-icon:focus-visible {
        background: #F3F4F6;
        border-color: #B8C0CC;
        color: #1F2937;
        outline: none;
    }
    .action-icon:focus-visible {
        box-shadow: 0 0 0 2px #FFFFFF, 0 0 0 4px #9CA3AF;
    }
    table tbody td:last-child {
        min-width: 228px;
        width: 228px;
    }

    .btn {
        display: inline-flex; align-items: center; justify-content: center;
        gap: 4px; padding: 6px 10px; border-radius: 6px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4; min-width: 32px;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-success   { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; }
    .btn-warning   { background: var(--warning); color: var(--primary-text); border-color: var(--warning); }
    .btn-warning:hover { background: #D4A94A; }
    .btn-danger    { background: var(--danger); color: white; border-color: var(--danger); }
    .btn-danger:hover { background: #C0705A; }
    .btn-sm { padding: 4px 8px; font-size: 12px; min-width: 28px; min-height: 28px; }
    .btn-icon { display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px; }
    .btn-icon svg { display: block; width: 16px; height: 16px; }

    .pagination-section { display: flex; justify-content: center; padding: 20px 0; }
    .pagination { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .page-link {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 8px 16px; min-width: 40px;
        border: 1px solid var(--border-color); border-radius: 6px;
        background: var(--card-bg); color: var(--secondary-text);
        text-decoration: none; font-size: 14px; font-weight: 500;
        transition: all 0.2s ease;
    }
    .page-link:hover { background: var(--page-bg); border-color: var(--accent-color); color: var(--accent-color); }
    .page-link.active { background: var(--accent-color); border-color: var(--accent-color); color: white; cursor: default; }
    .page-ellipsis { display: inline-flex; align-items: center; justify-content: center; padding: 8px 4px; color: var(--secondary-text); }

    .empty-state {
        text-align: center; padding: 60px 20px;
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
    }
    .empty-icon { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { font-size: 22px; color: var(--primary-text); margin-bottom: 8px; }
    .empty-state p { color: var(--secondary-text); margin-bottom: 20px; }

    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0; overflow: hidden; margin-bottom: 20px;
    }

    @media (max-width: 1024px) { .table-wrapper { overflow-x: auto; } }

    @media (max-width: 768px) {
        .page-header-actions { justify-content: flex-start; }
        .role-tabs { flex-wrap: nowrap; overflow-x: auto; }
        .tab { padding: 8px 14px; font-size: 12px; }
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { width: 100%; }
        .filter-wrapper { width: 100%; min-width: auto; }
        .filter-wrapper .form-control { width: 100%; }
        .filter-actions { justify-content: flex-start; }
        table { font-size: 13px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .action-buttons { flex-wrap: nowrap; gap: 6px; }
        .action-icon { width: 32px; justify-content: center; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }

    @media (max-width: 480px) {
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
        .user-email { font-size: 13px; }
        .role-badge, .status-badge { font-size: 10px; padding: 2px 6px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<script>
function toggleStatus(userId, newStatus, userEmail) {
    var action = newStatus === 'active' ? 'enable' : 'disable';
    if (!confirm('Are you sure you want to ' + action + ' "' + userEmail + '"?')) return;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/users/ajax_toggle_status.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        var response = null;
        try { response = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 200 && response && response.success) { location.reload(); }
        else if (response && response.message) { alert('Error: ' + response.message); }
        else { alert('Server error. Please try again.'); }
    };
    xhr.onerror = function() { alert('Network error. Please try again.'); };
    xhr.send('user_id=' + userId + '&status=' + newStatus + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>