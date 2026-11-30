<?php
// admin/internships/list_internships.php - List internships
// Scoped: a faculty admin only sees internships for students in their own faculty.

$pageTitle = 'Internships';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/internship_automation.php';
require_once dirname(__DIR__, 2) . '/includes/internship_cycles.php';

completeDueInternships();
$cycleSchemaReady = isInternshipCycleSchemaReady();

// ============================================
// Faculty scope
// ============================================
$facultyScope = getFacultyScope();
$isMainAdmin  = ($facultyScope === null);

$pageSubtitle = $isMainAdmin
    ? 'Manage all internship placements in the system'
    : 'Internships for students in your faculty';

// ============================================
// Filters
// ============================================
$status       = isset($_GET['status'])        ? trim($_GET['status'])        : '';
$search       = isset($_GET['search'])        ? trim($_GET['search'])        : '';
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$cycleId      = isset($_GET['cycle_id'])      ? max(0, (int)$_GET['cycle_id']) : 0;
$page         = isset($_GET['page'])          ? max(1, (int)$_GET['page'])   : 1;

// Faculty filter from URL — honoured only for main admins
$faculty = null;
if ($isMainAdmin) {
    $faculty = isset($_GET['faculty']) ? (int)$_GET['faculty'] : null;
}

// Sort whitelist
$sortWhitelist = ['created_at', 'start_date', 'end_date', 'status', 'academic_year'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'created_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["i.is_deleted = 0"];
$params = [];

if ($facultyScope !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyScope;
} elseif (!empty($faculty)) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $faculty;
}

if (!empty($status) && in_array($status, ['pending', 'in_progress', 'completed'], true)) {
    $whereConditions[] = "i.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR e.company_name LIKE ? OR i.title LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($academicYear)) {
    $whereConditions[] = "i.academic_year = ?";
    $params[] = $academicYear;
}

if ($cycleSchemaReady && $cycleId > 0) {
    $whereConditions[] = "i.upcoming_cycle_id = ?";
    $params[] = $cycleId;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalInternships = dbFetchValue(
    "SELECT COUNT(*) FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN employers e ON i.employer_id = e.employer_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalInternships > 0 ? (int)ceil($totalInternships / $perPage) : 1;

// ============================================
// Fetch internships
// ============================================
$sql = "SELECT i.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            f.faculty_name,
            e.company_name,
            e.contact_name as employer_contact,
            o.title as opportunity_title,
            (SELECT COUNT(*) FROM evaluations ev WHERE ev.internship_id = i.internship_id) as evaluation_count,
            (SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) as report_count
        FROM internships i
        JOIN students s ON i.student_id = s.student_id
        JOIN faculties f ON s.faculty_id = f.faculty_id
        JOIN employers e ON i.employer_id = e.employer_id
        LEFT JOIN internship_opportunities o ON i.opportunity_id = o.opportunity_id
        $whereClause
        ORDER BY i.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$internships = dbFetchAll($sql, $params);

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
// Academic years for filter — scoped
// ============================================
if ($facultyScope !== null) {
    $academicYears = dbFetchAll(
        "SELECT DISTINCT i.academic_year
         FROM internships i
         JOIN students s ON i.student_id = s.student_id
         WHERE i.is_deleted = 0 AND s.faculty_id = ?
         ORDER BY i.academic_year DESC",
        [$facultyScope]
    );
} else {
    $academicYears = dbFetchAll(
        "SELECT DISTINCT academic_year FROM internships
         WHERE is_deleted = 0 ORDER BY academic_year DESC"
    );
}

// ============================================
// Status counts — scoped
// ============================================
if ($facultyScope !== null) {
    $statusCounts = [
        'pending' => dbFetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON i.student_id = s.student_id
             WHERE i.status = 'pending' AND i.is_deleted = 0 AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
        'in_progress' => dbFetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON i.student_id = s.student_id
             WHERE i.status = 'in_progress' AND i.is_deleted = 0 AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
        'completed' => dbFetchValue(
            "SELECT COUNT(*) FROM internships i
             JOIN students s ON i.student_id = s.student_id
             WHERE i.status = 'completed' AND i.is_deleted = 0 AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
    ];
} else {
    $statusCounts = [
        'pending'     => dbCount('internships', 'status = "pending" AND is_deleted = 0'),
        'in_progress' => dbCount('internships', 'status = "in_progress" AND is_deleted = 0'),
        'completed'   => dbCount('internships', 'status = "completed" AND is_deleted = 0'),
    ];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="internships-list-page">

    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/internships/bulk_assign.php" class="btn btn-primary">
            Bulk Enroll Students
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/internships/start_pending.php" class="btn btn-success">
            Start Internship
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/internships/assign_internship.php" class="btn btn-primary">
            <span class="btn-icon"></span> Assign Internship
        </a>
    </div>

    <!-- Status Filter Tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo array_sum($statusCounts); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'pending', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'pending' ? 'active' : ''; ?>">
            ⏳ Pending
            <span class="tab-count pending"><?php echo $statusCounts['pending']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'in_progress', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'in_progress' ? 'active' : ''; ?>">
             In Progress
            <span class="tab-count in_progress"><?php echo $statusCounts['in_progress']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'completed', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'completed' ? 'active' : ''; ?>">
             Completed
            <span class="tab-count completed"><?php echo $statusCounts['completed']; ?></span>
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
                           placeholder="Search by student, company, or title..."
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
                    <select name="academic_year" class="form-control" onchange="this.form.submit()">
                        <option value="">All Years</option>
                        <?php foreach ($academicYears as $year): ?>
                            <option value="<?php echo htmlspecialchars($year['academic_year']); ?>"
                                    <?php echo ($academicYear === $year['academic_year']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($year['academic_year']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                <?php if ($cycleId > 0): ?>
                    <input type="hidden" name="cycle_id" value="<?php echo $cycleId; ?>">
                <?php endif; ?>

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($faculty) || !empty($status) || !empty($academicYear) || $cycleId > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalInternships > 0): ?>
            <p>
                Showing <strong><?php echo $totalInternships; ?></strong>
                internship<?php echo $totalInternships === 1 ? '' : 's'; ?>
                <?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
            </p>
        <?php else: ?>
            <p>No internships found<?php echo $isMainAdmin ? '.' : ' in your faculty.'; ?></p>
        <?php endif; ?>
    </div>

    <?php if (!empty($internships)): ?>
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
                        <?php if ($isMainAdmin): ?>
                            <th>Faculty</th>
                        <?php endif; ?>
                        <th>Company</th>
                        <th>Internship</th>
                        <th>Year of study</th>
                        <th>Period</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'status', 'order' => ($sort === 'status' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Status
                                <?php if ($sort === 'status'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Reports</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($internships as $internship): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($internship['student_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($internship['student_number']); ?></div>
                                    <div class="student-course"><?php echo htmlspecialchars($internship['course']); ?></div>
                                </div>
                            </td>
                            <?php if ($isMainAdmin): ?>
                                <td>
                                    <span class="faculty-badge"><?php echo htmlspecialchars($internship['faculty_name']); ?></span>
                                </td>
                            <?php endif; ?>
                            <td>
                                <div class="company-info">
                                    <div class="company-name"><?php echo htmlspecialchars($internship['company_name']); ?></div>
                                    <div class="company-contact"><?php echo htmlspecialchars($internship['employer_contact']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="internship-info">
                                    <div class="internship-title"><?php echo htmlspecialchars($internship['title']); ?></div>
                                    <?php if (!empty($internship['opportunity_title'])): ?>
                                        <div class="internship-opportunity">
                                             <?php echo htmlspecialchars($internship['opportunity_title']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="internship-year"><?php echo htmlspecialchars($internship['academic_year']); ?></div>
                                </div>
                            </td>
                            <td>
                                <?php echo $cycleSchemaReady && !empty($internship['year_of_study']) ? 'Year ' . (int)$internship['year_of_study'] : '—'; ?>
                            </td>
                            <td>
                                <div class="period-info">
                                    <div><?php echo formatDate($internship['start_date'], 'd M Y'); ?></div>
                                    <div class="period-end">→ <?php echo formatDate($internship['end_date'], 'd M Y'); ?></div>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($internship['status']); ?>">
                                    <?php
                                    $statusLabels = [
                                        'pending'     => 'Pending',
                                        'in_progress' => 'In Progress',
                                        'completed'   => 'Completed',
                                    ];
                                    echo $statusLabels[$internship['status']] ?? ucfirst($internship['status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <div class="report-info">
                                    <div class="report-count">
                                         <?php echo (int)$internship['report_count']; ?> reports
                                    </div>
                                    <?php if ($internship['evaluation_count'] > 0): ?>
                                        <div class="evaluation-count">
                                            ⭐ <?php echo (int)$internship['evaluation_count']; ?> evaluations
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/internships/view_internship.php?id=<?php echo (int)$internship['internship_id']; ?>"
                                       class="btn btn-sm btn-secondary" title="View">
                                        
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/internships/edit_internship.php?id=<?php echo (int)$internship['internship_id']; ?>"
                                       class="btn btn-sm btn-primary" title="Edit">
                                        
                                    </a>
                                    <?php if ($internship['status'] === 'pending'): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/internships/update_status.php?id=<?php echo (int)$internship['internship_id']; ?>&status=in_progress"
                                           class="btn btn-sm btn-success" title="Start">
                                            ▶
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($internship['status'] === 'in_progress'): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/internships/update_status.php?id=<?php echo (int)$internship['internship_id']; ?>&status=completed"
                                           class="btn btn-sm btn-warning" title="Complete">
                                            
                                        </a>
                                    <?php endif; ?>
                                    <button onclick="deleteInternship(<?php echo (int)$internship['internship_id']; ?>, '<?php echo htmlspecialchars($internship['student_name'], ENT_QUOTES); ?>')"
                                            class="btn btn-sm btn-danger" title="Delete">
                                        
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
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Internships Found</h3>
            <p>
                <?php echo $isMainAdmin
                    ? 'There are currently no internships in the system.'
                    : 'There are currently no internships in your faculty.'; ?>
            </p>
            <a href="<?php echo BASE_URL; ?>/admin/internships/assign_internship.php" class="btn btn-primary">
                Assign an Internship
            </a>
        </div>
    <?php endif; ?>
</div>

<style>
    .internships-list-page { max-width: 1200px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; align-items: center; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }
    .page-header-actions form { margin: 0; }

    .status-tabs {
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
    .tab-count.pending     { background: #FDF7EB; color: #8A6D2A; }
    .tab-count.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .tab-count.completed   { background: #EDF7F3; color: #2D6B56; }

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
    .student-course { font-size: 12px; color: var(--secondary-text); }

    .faculty-badge {
        display: inline-block; padding: 2px 10px; border-radius: 50px;
        font-size: 12px; background: #EBF2FA; color: #2A4A6F;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }

    .company-info { display: flex; flex-direction: column; gap: 1px; }
    .company-name { font-weight: 500; color: var(--primary-text); }
    .company-contact { font-size: 12px; color: var(--secondary-text); }

    .internship-info { display: flex; flex-direction: column; gap: 2px; }
    .internship-title { font-weight: 500; color: var(--primary-text); }
    .internship-opportunity { font-size: 12px; color: var(--secondary-text); }
    .internship-year {
        font-size: 12px; color: var(--secondary-text);
        background: var(--page-bg); padding: 1px 8px;
        border-radius: 4px; display: inline-block; width: fit-content;
    }

    .period-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .period-end { font-size: 12px; color: var(--secondary-text); }

    .status-badge {
        display: inline-block; padding: 4px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.pending     { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .status-badge.completed   { background: #EDF7F3; color: #2D6B56; }

    .report-info { display: flex; flex-direction: column; gap: 2px; font-size: 13px; }
    .report-count { color: var(--primary-text); }
    .evaluation-count { color: var(--secondary-text); font-size: 12px; }

    .action-buttons { display: flex; gap: 4px; flex-wrap: wrap; }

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
        .status-tabs { flex-wrap: nowrap; overflow-x: auto; }
        .tab { padding: 8px 14px; font-size: 12px; }
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { width: 100%; }
        .filter-wrapper { width: 100%; min-width: auto; }
        .filter-wrapper .form-control { width: 100%; }
        .filter-actions { justify-content: flex-start; }
        table { font-size: 13px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .action-buttons { flex-direction: column; gap: 2px; }
        .action-buttons .btn { width: 100%; justify-content: center; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }
    @media (max-width: 480px) {
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
        .student-name { font-size: 13px; }
        .status-badge { font-size: 10px; padding: 2px 8px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<script>
function deleteInternship(internshipId, studentName) {
    if (!confirm('Are you sure you want to delete the internship for "' + studentName + '"? This action cannot be undone.')) return;
    if (!confirm('Are you absolutely sure? All associated reports and evaluations will be affected.')) return;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/internships/ajax_delete_internship.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var response = JSON.parse(xhr.responseText);
                if (response.success) { location.reload(); }
                else { alert('Error: ' + response.message); }
            } catch (e) { alert('An error occurred. Please try again.'); }
        } else { alert('Server error. Please try again.'); }
    };
    xhr.onerror = function() { alert('Network error. Please try again.'); };
    xhr.send('internship_id=' + internshipId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>