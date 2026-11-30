<?php
// admin/reports/list_reports.php - List internship reports
// Scoped: a faculty admin only sees reports from students in their own faculty.

$pageTitle = 'Reports';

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
    ? 'Manage all internship reports submitted by students'
    : 'Reports from students in your faculty';

// ============================================
// Filters
// ============================================
$status       = isset($_GET['status'])        ? trim($_GET['status'])        : '';
$search       = isset($_GET['search'])        ? trim($_GET['search'])        : '';
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$page         = isset($_GET['page'])          ? max(1, (int)$_GET['page'])   : 1;

// Faculty filter from URL — honoured only for main admins
$faculty = null;
if ($isMainAdmin) {
    $faculty = isset($_GET['faculty']) ? (int)$_GET['faculty'] : null;
}

// Sort whitelist
$sortWhitelist = ['submission_date', 'status', 'title'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'submission_date';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["1=1"];
$params = [];

if ($facultyScope !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyScope;
} elseif (!empty($faculty)) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $faculty;
}

if (!empty($status) && in_array($status, ['submitted', 'reviewed'], true)) {
    $whereConditions[] = "r.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR r.title LIKE ? OR e.company_name LIKE ?)";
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

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalReports = dbFetchValue(
    "SELECT COUNT(*) FROM internship_reports r
     JOIN students s ON r.student_id = s.student_id
     JOIN internships i ON r.internship_id = i.internship_id
     JOIN employers e ON i.employer_id = e.employer_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalReports > 0 ? (int)ceil($totalReports / $perPage) : 1;

// ============================================
// Fetch reports
// ============================================
$sql = "SELECT r.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            f.faculty_name,
            e.company_name,
            e.contact_name as employer_contact,
            i.title as internship_title,
            i.academic_year,
            i.start_date,
            i.end_date,
            i.supervisor_name
        FROM internship_reports r
        JOIN students s ON r.student_id = s.student_id
        JOIN faculties f ON s.faculty_id = f.faculty_id
        JOIN internships i ON r.internship_id = i.internship_id
        JOIN employers e ON i.employer_id = e.employer_id
        $whereClause
        ORDER BY r.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$reports = dbFetchAll($sql, $params);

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
         FROM internship_reports r
         JOIN internships i ON r.internship_id = i.internship_id
         JOIN students s ON r.student_id = s.student_id
         WHERE s.faculty_id = ?
         ORDER BY i.academic_year DESC",
        [$facultyScope]
    );
} else {
    $academicYears = dbFetchAll(
        "SELECT DISTINCT i.academic_year
         FROM internship_reports r
         JOIN internships i ON r.internship_id = i.internship_id
         ORDER BY i.academic_year DESC"
    );
}

// ============================================
// Status counts — scoped
// ============================================
if ($facultyScope !== null) {
    $statusCounts = [
        'submitted' => dbFetchValue(
            "SELECT COUNT(*) FROM internship_reports r
             JOIN students s ON r.student_id = s.student_id
             WHERE r.status = 'submitted' AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
        'reviewed'  => dbFetchValue(
            "SELECT COUNT(*) FROM internship_reports r
             JOIN students s ON r.student_id = s.student_id
             WHERE r.status = 'reviewed' AND s.faculty_id = ?",
            [$facultyScope]
        ) ?: 0,
    ];
} else {
    $statusCounts = [
        'submitted' => dbCount('internship_reports', 'status = "submitted"'),
        'reviewed'  => dbCount('internship_reports', 'status = "reviewed"'),
    ];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="reports-list-page">

    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/reports/export_bulk.php" class="btn btn-primary">
            <span class="btn-icon"></span> Bulk Export
        </a>
    </div>

    <!-- Status Filter Tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo array_sum($statusCounts); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'submitted', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'submitted' ? 'active' : ''; ?>">
             Submitted
            <span class="tab-count submitted"><?php echo $statusCounts['submitted']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'reviewed', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'reviewed' ? 'active' : ''; ?>">
             Reviewed
            <span class="tab-count reviewed"><?php echo $statusCounts['reviewed']; ?></span>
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
                           placeholder="Search by student, title, or company..."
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

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($faculty) || !empty($status) || !empty($academicYear)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalReports > 0): ?>
            <p>
                Showing <strong><?php echo $totalReports; ?></strong>
                report<?php echo $totalReports === 1 ? '' : 's'; ?>
                <?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
            </p>
        <?php else: ?>
            <p>No reports found<?php echo $isMainAdmin ? '.' : ' in your faculty.'; ?></p>
        <?php endif; ?>
    </div>

    <?php if (!empty($reports)): ?>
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
                        <th>Report</th>
                        <th>Company</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'status', 'order' => ($sort === 'status' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Status
                                <?php if ($sort === 'status'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'submission_date', 'order' => ($sort === 'submission_date' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Submitted
                                <?php if ($sort === 'submission_date'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($report['student_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($report['student_number']); ?></div>
                                    <div class="student-course"><?php echo htmlspecialchars($report['course']); ?></div>
                                </div>
                            </td>
                            <?php if ($isMainAdmin): ?>
                                <td>
                                    <span class="faculty-badge"><?php echo htmlspecialchars($report['faculty_name']); ?></span>
                                </td>
                            <?php endif; ?>
                            <td>
                                <div class="report-info">
                                    <div class="report-title"><?php echo htmlspecialchars($report['title']); ?></div>
                                    <div class="report-internship"><?php echo htmlspecialchars($report['internship_title']); ?></div>
                                    <div class="report-year"> <?php echo htmlspecialchars($report['academic_year']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="company-info">
                                    <div class="company-name"><?php echo htmlspecialchars($report['company_name']); ?></div>
                                    <div class="company-contact"><?php echo htmlspecialchars($report['employer_contact']); ?></div>
                                    <div class="company-supervisor"> <?php echo htmlspecialchars($report['supervisor_name']); ?></div>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($report['status']); ?>">
                                    <?php echo ucfirst(htmlspecialchars($report['status'])); ?>
                                </span>
                            </td>
                            <td>
                                <div class="submitted-info">
                                    <div><?php echo formatDate($report['submission_date'], 'd M Y'); ?></div>
                                    <div class="submitted-time"><?php echo formatDate($report['submission_date'], 'H:i'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/reports/view_report.php?id=<?php echo (int)$report['report_id']; ?>"
                                       class="btn btn-sm btn-secondary" title="View">
                                        
                                    </a>
                                    <?php if ($report['status'] === 'submitted'): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/reports/review_report.php?id=<?php echo (int)$report['report_id']; ?>"
                                           class="btn btn-sm btn-primary" title="Review">
                                            
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($report['file_path'])): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/reports/download_report.php?id=<?php echo (int)$report['report_id']; ?>"
                                           class="btn btn-sm btn-success" title="Download">
                                            
                                        </a>
                                    <?php endif; ?>
                                    <button onclick="deleteReport(<?php echo (int)$report['report_id']; ?>, '<?php echo htmlspecialchars($report['student_name'], ENT_QUOTES); ?>')"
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
            <h3>No Reports Found</h3>
            <p>
                <?php echo $isMainAdmin
                    ? 'There are currently no internship reports submitted.'
                    : 'There are currently no internship reports submitted in your faculty.'; ?>
            </p>
            <?php if (!empty($search) || !empty($faculty) || !empty($status) || !empty($academicYear)): ?>
                <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php" class="btn btn-primary">
                    Clear Filters
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<style>
    .reports-list-page { max-width: 1200px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }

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
    .tab-count.submitted { background: #FDF7EB; color: #8A6D2A; }
    .tab-count.reviewed  { background: #EDF7F3; color: #2D6B56; }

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

    .report-info { display: flex; flex-direction: column; gap: 2px; }
    .report-title { font-weight: 500; color: var(--primary-text); }
    .report-internship { font-size: 12px; color: var(--secondary-text); }
    .report-year {
        font-size: 11px; color: var(--secondary-text);
        background: var(--page-bg); padding: 1px 8px;
        border-radius: 4px; display: inline-block; width: fit-content;
    }

    .company-info { display: flex; flex-direction: column; gap: 1px; }
    .company-name { font-weight: 500; color: var(--primary-text); }
    .company-contact { font-size: 12px; color: var(--secondary-text); }
    .company-supervisor { font-size: 12px; color: var(--secondary-text); }

    .status-badge {
        display: inline-block; padding: 4px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.submitted { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.reviewed  { background: #EDF7F3; color: #2D6B56; }

    .submitted-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .submitted-time { font-size: 11px; color: var(--secondary-text); }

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
function deleteReport(reportId, studentName) {
    if (!confirm('Are you sure you want to delete the report for "' + studentName + '"? This action cannot be undone.')) return;
    if (!confirm('Are you absolutely sure? The file will be permanently deleted.')) return;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/reports/ajax_delete_report.php', true);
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
    xhr.send('report_id=' + reportId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>