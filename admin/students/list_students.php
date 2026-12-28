<?php
// admin/students/list_students.php - List students
// Scoped: A faculty admin only sees students in their own faculty.

// Define page title
$pageTitle = 'Students';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Faculty scope
//   null   -> main admin, sees everything
//   int id -> faculty admin, restricted to that faculty
// ============================================
$facultyScope = getFacultyScope();
$isMainAdmin  = ($facultyScope === null);

// Adjust page subtitle to match role
$pageSubtitle = $isMainAdmin
    ? 'Manage all students in the system'
    : 'Students in your faculty';

// ============================================
// Get filter parameters
// ============================================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$course = isset($_GET['course']) ? trim($_GET['course']) : '';
$page   = isset($_GET['page'])   ? max(1, (int)$_GET['page']) : 1;

// Faculty filter from URL is only honoured for main admins.
// A faculty admin cannot override their own scope.
$faculty = null;
if ($isMainAdmin) {
    $faculty = isset($_GET['faculty']) ? (int)$_GET['faculty'] : null;
}

// ============================================
// Sort whitelist (prevents SQL injection via ORDER BY)
// ============================================
$sortWhitelist = [
    'full_name',
    'student_number',
    'registration_number',
    'course',
    'created_at',
];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'full_name';

$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'desc') ? 'DESC' : 'ASC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// Build WHERE clause
// ============================================
$whereConditions = ["1=1"];
$params = [];

// Faculty scope — takes priority, cannot be overridden by URL
if ($facultyScope !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyScope;
} elseif (!empty($faculty)) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $faculty;
}

// Search
if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR s.email LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

// Course
if (!empty($course)) {
    $whereConditions[] = "s.course LIKE ?";
    $params[] = '%' . $course . '%';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count for pagination
// ============================================
$totalStudents = dbFetchValue(
    "SELECT COUNT(*) FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalStudents > 0 ? (int)ceil($totalStudents / $perPage) : 1;

// ============================================
// Fetch students
// ============================================
$sql = "SELECT s.*,
            f.faculty_name,
            u.status as user_status,
            u.is_deleted as user_is_deleted,
            u.force_password_change,
            (SELECT COUNT(*) FROM internships i
             WHERE i.student_id = s.student_id AND i.is_deleted = 0
               AND i.status IN ('pending', 'in_progress')) as active_internship_count,
            (SELECT COUNT(*) FROM internships i
             WHERE i.student_id = s.student_id AND i.is_deleted = 0
               AND i.status = 'completed') as completed_internship_count
        FROM students s
        JOIN faculties f ON s.faculty_id = f.faculty_id
        JOIN users u ON s.user_id = u.user_id
        $whereClause
        ORDER BY s.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$students = dbFetchAll($sql, $params);

// ============================================
// Faculties for filter dropdown
// ============================================
if ($isMainAdmin) {
    $faculties = dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
} else {
    $faculties = dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?",
        [$facultyScope]
    );
}

// ============================================
// Courses for filter dropdown
// Scoped: a faculty admin should only see courses that exist within
// their own faculty, not every distinct course in the system.
// ============================================
if ($isMainAdmin) {
    $courses = dbFetchAll("SELECT DISTINCT course FROM students WHERE course IS NOT NULL AND course <> '' ORDER BY course");
} else {
    $courses = dbFetchAll(
        "SELECT DISTINCT course FROM students
         WHERE faculty_id = ? AND course IS NOT NULL AND course <> ''
         ORDER BY course",
        [$facultyScope]
    );
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="students-list-page">

    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/users/add_user.php?role=student<?php echo $isMainAdmin ? '' : '&faculty_id=' . (int)$facultyScope; ?>"
           class="btn btn-primary">
            <span class="btn-icon"></span> Add Student
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/students/bulk_upload.php" class="btn btn-secondary">
            Bulk Upload Students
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
                           placeholder="Search by name, student number, registration, or email..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <?php if ($isMainAdmin): ?>
                <div class="filter-wrapper">
                    <select name="faculty" class="form-control" onchange="this.form.submit()">
                        <option value="">All Faculties</option>
                        <?php foreach ($faculties as $fac): ?>
                            <option value="<?php echo $fac['faculty_id']; ?>"
                                    <?php echo ($faculty == $fac['faculty_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fac['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="filter-wrapper">
                    <select name="course" class="form-control" onchange="this.form.submit()">
                        <option value="">All Courses</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo htmlspecialchars($c['course']); ?>"
                                    <?php echo ($course === $c['course']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['course']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($faculty) || !empty($course)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalStudents > 0): ?>
            <p>
                Showing <strong><?php echo $totalStudents; ?></strong>
                student<?php echo $totalStudents === 1 ? '' : 's'; ?>
                <?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
            </p>
        <?php else: ?>
            <p>No students found<?php echo $isMainAdmin ? '.' : ' in your faculty.'; ?></p>
        <?php endif; ?>
    </div>

    <!-- Students Table -->
    <?php if (!empty($students)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'full_name', 'order' => ($sort === 'full_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Student
                                <?php if ($sort === 'full_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <?php if ($isMainAdmin): ?>
                            <th>Faculty</th>
                        <?php endif; ?>
                        <th>Course</th>
                        <th>Contact</th>
                        <th>Internships</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($student['full_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($student['student_number']); ?></div>
                                    <div class="student-reg">Reg: <?php echo htmlspecialchars($student['registration_number']); ?></div>
                                </div>
                            </td>
                            <?php if ($isMainAdmin): ?>
                                <td>
                                    <span class="faculty-badge"><?php echo htmlspecialchars($student['faculty_name']); ?></span>
                                </td>
                            <?php endif; ?>
                            <td>
                                <span class="course-badge"><?php echo htmlspecialchars($student['course']); ?></span>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <div class="contact-email">
                                        <a href="mailto:<?php echo htmlspecialchars($student['email']); ?>">
                                            <?php echo htmlspecialchars($student['email']); ?>
                                        </a>
                                    </div>
                                    <div class="contact-phone"><?php echo htmlspecialchars($student['phone']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="internship-stats">
                                    <?php if ($student['active_internship_count'] > 0): ?>
                                        <span class="stat-badge active">
                                             <?php echo (int)$student['active_internship_count']; ?> active
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($student['completed_internship_count'] > 0): ?>
                                        <span class="stat-badge completed">
                                             <?php echo (int)$student['completed_internship_count']; ?> completed
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($student['active_internship_count'] == 0 && $student['completed_internship_count'] == 0): ?>
                                        <span class="stat-badge none">No internships</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ((int)$student['user_is_deleted'] === 1): ?>
                                    <span class="status-badge disabled">Pending permanent removal</span>
                                <?php else: ?>
                                    <span class="status-badge <?php echo htmlspecialchars($student['user_status']); ?>">
                                        <?php echo ucfirst(htmlspecialchars($student['user_status'])); ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (!(int)$student['user_is_deleted'] && $student['force_password_change']): ?>
                                    <span class="status-badge warning">Pending PW</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <?php if (!(int)$student['user_is_deleted']): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/students/view_student.php?id=<?php echo (int)$student['student_id']; ?>"
                                           class="action-icon" title="View student" aria-label="View student">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('eye'); ?></span>
                                        </a>
                                        <a href="<?php echo BASE_URL; ?>/admin/users/edit_user.php?id=<?php echo (int)$student['user_id']; ?>"
                                           class="action-icon" title="Edit student" aria-label="Edit student">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('edit'); ?></span>
                                        </a>
                                        <?php if ($student['user_status'] === 'active'): ?>
                                            <button onclick="toggleStatus(<?php echo (int)$student['user_id']; ?>, 'disabled', '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>')"
                                                    class="action-icon" title="Disable student" aria-label="Disable student">
                                                <span class="btn-icon" aria-hidden="true"><?php echo navIcon('pause'); ?></span>
                                            </button>
                                        <?php else: ?>
                                            <button onclick="toggleStatus(<?php echo (int)$student['user_id']; ?>, 'active', '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>')"
                                                    class="action-icon" title="Enable student" aria-label="Enable student">
                                                <span class="btn-icon" aria-hidden="true"><?php echo navIcon('play'); ?></span>
                                            </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Already deleted</span>
                                    <?php endif; ?>
                                    <button onclick="deleteStudent(<?php echo (int)$student['user_id']; ?>, '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>')"
                                            class="action-icon" title="Delete student" aria-label="Delete student">
                                        <span class="btn-icon" aria-hidden="true"><?php echo navIcon('trash'); ?></span>
                                    </button>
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
        <!-- Empty State -->
        <div class="empty-state">
            <div class="empty-icon">‍</div>
            <h3>No Students Found</h3>
            <p>
                <?php echo $isMainAdmin
                    ? 'There are currently no students registered in the system.'
                    : 'There are currently no students registered in your faculty.'; ?>
            </p>
            <a href="<?php echo BASE_URL; ?>/admin/users/add_user.php?role=student<?php echo $isMainAdmin ? '' : '&faculty_id=' . (int)$facultyScope; ?>"
               class="btn btn-primary">
                Add a Student
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .students-list-page { max-width: 1200px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    .search-filter-section {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 16px 20px; margin-bottom: 16px;
    }
    .filter-form { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
    .filter-row {
        display: flex; flex-wrap: wrap; gap: 12px;
        width: 100%; align-items: center;
    }
    .search-input-wrapper { flex: 2; position: relative; min-width: 200px; }
    .search-input-wrapper .form-control {
        padding-right: 44px; height: 44px; border-radius: 8px; width: 100%;
    }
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

    .student-info { display: flex; flex-direction: column; gap: 1px; }
    .student-name { font-weight: 600; color: var(--primary-text); }
    .student-number { font-size: 12px; color: var(--secondary-text); }
    .student-reg { font-size: 11px; color: var(--secondary-text); }

    .faculty-badge {
        display: inline-block; padding: 2px 10px; border-radius: 50px;
        font-size: 12px; background: #EBF2FA; color: #2A4A6F;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    .course-badge {
        display: inline-block; padding: 2px 10px; border-radius: 50px;
        font-size: 12px; background: var(--page-bg); color: var(--secondary-text);
        border: 1px solid var(--border-color);
    }

    .contact-info { display: flex; flex-direction: column; gap: 1px; }
    .contact-email a { color: var(--accent-color); text-decoration: none; font-size: 13px; }
    .contact-email a:hover { text-decoration: underline; }
    .contact-phone { font-size: 12px; color: var(--secondary-text); }

    .internship-stats { display: flex; flex-direction: column; gap: 2px; }
    .stat-badge {
        display: inline-block; padding: 2px 8px; border-radius: 4px;
        font-size: 11px; font-weight: 500; width: fit-content;
    }
    .stat-badge.active    { background: #EBF2FA; color: #2A4A6F; }
    .stat-badge.completed { background: #EDF7F3; color: #2D6B56; }
    .stat-badge.none      { background: var(--page-bg); color: var(--secondary-text); }

    .status-badge {
        display: inline-block; padding: 3px 10px; border-radius: 50px;
        font-size: 11px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.disabled { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.warning  { background: #FDF7EB; color: #8A6D2A; }

    .action-buttons {
        display: flex;
        align-items: center;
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
    .action-icon .btn-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 16px;
        height: 16px;
    }
    .action-icon .btn-icon svg {
        width: 16px;
        height: 16px;
        display: block;
    }
    table tbody td:last-child { min-width: 240px; width: 240px; }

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
    .btn-icon { font-size: 14px; }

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
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { width: 100%; }
        .filter-wrapper { width: 100%; min-width: auto; }
        .filter-wrapper .form-control { width: 100%; }
        .filter-actions { justify-content: flex-start; }
        table { font-size: 13px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .action-buttons { flex-wrap: nowrap; gap: 6px; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }
    @media (max-width: 480px) {
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
        .student-name { font-size: 13px; }
        .faculty-badge, .course-badge { font-size: 10px; padding: 1px 6px; }
        .status-badge { font-size: 10px; padding: 2px 6px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<script>
function toggleStatus(userId, newStatus, studentName) {
    var action = newStatus === 'active' ? 'enable' : 'disable';
    if (!confirm('Are you sure you want to ' + action + ' "' + studentName + '"?')) return;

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

function deleteStudent(userId, studentName) {
    if (!confirm('Are you sure you want to delete "' + studentName + '"? This action cannot be undone.')) return;
    if (!confirm('This permanently deletes the student and all linked applications, internships, attendance, evaluations, marks, reports, support requests, and uploaded files. Continue?')) return;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/users/ajax_delete_user.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        var response = null;
        try { response = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 200 && response && response.success) {
            if (response.warning) { alert(response.message); }
            location.reload();
        }
        else if (response && response.message) { alert('Error: ' + response.message); }
        else { alert('Server error. Please try again.'); }
    };
    xhr.onerror = function() { alert('Network error. Please try again.'); };
    xhr.send('user_id=' + userId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>