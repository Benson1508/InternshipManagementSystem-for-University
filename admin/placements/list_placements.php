<?php
// admin/placements/list_placements.php - Review internship placements
// Scoped: a faculty admin only sees placements for their own faculty.

$pageTitle = 'Placement Submissions';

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
    ? 'Review internship placement details submitted by students'
    : 'Placements submitted by students in your faculty';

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
$sortWhitelist = ['submitted_at', 'status', 'start_date', 'academic_year'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'submitted_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["1=1"];
$params = [];

if ($facultyScope !== null) {
    $whereConditions[] = "p.faculty_id = ?";
    $params[] = $facultyScope;
} elseif (!empty($faculty)) {
    $whereConditions[] = "p.faculty_id = ?";
    $params[] = $faculty;
}

if (!empty($status) && in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $whereConditions[] = "p.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR p.company_name LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($academicYear)) {
    $whereConditions[] = "p.academic_year = ?";
    $params[] = $academicYear;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalPlacements = dbFetchValue(
    "SELECT COUNT(*) FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalPlacements > 0 ? (int)ceil($totalPlacements / $perPage) : 1;

// ============================================
// Fetch placements
// ============================================
$sql = "SELECT p.*,
            CASE
                WHEN p.status = 'approved' AND p.placement_id = (
                    SELECT MAX(latest.placement_id)
                    FROM internship_placements latest
                    WHERE latest.student_id = p.student_id AND latest.status = 'approved'
                ) THEN 1
                ELSE 0
            END AS is_latest_approved,
            s.full_name as student_name,
            s.student_number,
            s.course,
            f.faculty_name,
            u.email as reviewer_email
        FROM internship_placements p
        JOIN students s ON p.student_id = s.student_id
        JOIN faculties f ON p.faculty_id = f.faculty_id
        LEFT JOIN users u ON p.reviewed_by = u.user_id
        $whereClause
        ORDER BY p.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$placements = dbFetchAll($sql, $params);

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
        "SELECT DISTINCT academic_year FROM internship_placements
         WHERE faculty_id = ?
         ORDER BY academic_year DESC",
        [$facultyScope]
    );
} else {
    $academicYears = dbFetchAll(
        "SELECT DISTINCT academic_year FROM internship_placements
         ORDER BY academic_year DESC"
    );
}

// ============================================
// Status counts — scoped
// ============================================
if ($facultyScope !== null) {
    $statusCounts = [
        'pending'  => dbCount('internship_placements', 'status = "pending"  AND faculty_id = ' . (int)$facultyScope),
        'approved' => dbCount('internship_placements', 'status = "approved" AND faculty_id = ' . (int)$facultyScope),
        'rejected' => dbCount('internship_placements', 'status = "rejected" AND faculty_id = ' . (int)$facultyScope),
    ];
} else {
    $statusCounts = [
        'pending'  => dbCount('internship_placements', 'status = "pending"'),
        'approved' => dbCount('internship_placements', 'status = "approved"'),
        'rejected' => dbCount('internship_placements', 'status = "rejected"'),
    ];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="placements-list-page">

    <!-- Status Tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo array_sum($statusCounts); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'pending', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'pending' ? 'active' : ''; ?>">
            Pending
            <span class="tab-count pending"><?php echo $statusCounts['pending']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'approved', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'approved' ? 'active' : ''; ?>">
             Approved
            <span class="tab-count approved"><?php echo $statusCounts['approved']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'rejected', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'rejected' ? 'active' : ''; ?>">
             Rejected
            <span class="tab-count rejected"><?php echo $statusCounts['rejected']; ?></span>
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
                           placeholder="Search by student, student number, or company..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <?php if ($isMainAdmin): ?>
                <div class="filter-wrapper">
                    <select name="faculty" class="form-control" onchange="this.form.submit()">
                        <option value="">All Faculties</option>
                        <?php foreach ($faculties as $fac): ?>
                            <option value="<?php echo (int)$fac['faculty_id']; ?>"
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
                        <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalPlacements > 0): ?>
            <p>
                Showing <strong><?php echo $totalPlacements; ?></strong>
                placement submission<?php echo $totalPlacements === 1 ? '' : 's'; ?>
                <?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
            </p>
        <?php else: ?>
            <p>No placement submissions found<?php echo $isMainAdmin ? '.' : ' in your faculty.'; ?></p>
        <?php endif; ?>
    </div>

    <!-- Table -->
    <?php if (!empty($placements)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <?php if ($isMainAdmin): ?>
                            <th>Faculty</th>
                        <?php endif; ?>
                        <th>Company</th>
                        <th>Placement Period</th>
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
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'submitted_at', 'order' => ($sort === 'submitted_at' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Submitted
                                <?php if ($sort === 'submitted_at'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($placements as $placement): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($placement['student_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($placement['student_number']); ?></div>
                                    <div class="student-course"><?php echo htmlspecialchars($placement['course']); ?></div>
                                </div>
                            </td>
                            <?php if ($isMainAdmin): ?>
                                <td>
                                    <span class="faculty-badge"><?php echo htmlspecialchars($placement['faculty_name']); ?></span>
                                </td>
                            <?php endif; ?>
                            <td>
                                <div class="company-info">
                                    <div class="company-name"><?php echo htmlspecialchars($placement['company_name']); ?></div>
                                    <?php if (!empty($placement['supervisor_name'])): ?>
                                        <div class="company-supervisor"><?php echo htmlspecialchars($placement['supervisor_name']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="period-info">
                                    <?php if (!empty($placement['start_date']) && !empty($placement['end_date'])): ?>
                                        <div><?php echo formatDate($placement['start_date'], 'd M Y'); ?></div>
                                        <div class="period-end">→ <?php echo formatDate($placement['end_date'], 'd M Y'); ?></div>
                                    <?php else: ?>
                                        <div>Awaiting admin schedule</div>
                                    <?php endif; ?>
                                    <?php if (!empty($placement['academic_year'])): ?>
                                        <div class="period-year"><?php echo htmlspecialchars($placement['academic_year']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($placement['status']); ?>">
                                    <?php echo ucfirst(htmlspecialchars($placement['status'])); ?>
                                </span>
                                <?php if ($placement['status'] !== 'pending' && !empty($placement['reviewer_email'])): ?>
                                    <div class="reviewed-by">
                                        by <?php echo htmlspecialchars($placement['reviewer_email']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="submitted-info">
                                    <div><?php echo formatDate($placement['submitted_at'], 'd M Y'); ?></div>
                                    <div class="submitted-time"><?php echo formatDate($placement['submitted_at'], 'H:i'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/placements/view_placement.php?id=<?php echo (int)$placement['placement_id']; ?>"
                                       class="btn btn-sm btn-secondary" title="View Details">
                                        
                                    </a>
                                    <?php if ($placement['status'] === 'pending'): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/placements/review_placement.php?id=<?php echo (int)$placement['placement_id']; ?>"
                                           class="btn btn-sm btn-primary" title="Review">
                                            
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($placement['status'] === 'approved'): ?>
                                        <?php if ((int)$placement['is_latest_approved'] !== 1): ?>
                                            <span class="btn btn-sm btn-secondary" aria-label="Historical approved placement">
                                                Historical
                                            </span>
                                        <?php elseif ((int)$placement['resubmission_allowed'] === 1): ?>
                                            <span class="btn btn-sm btn-success" aria-label="One-time resubmission is enabled">
                                                Resubmission enabled
                                            </span>
                                        <?php else: ?>
                                            <form method="POST" action="<?php echo BASE_URL; ?>/admin/placements/allow_resubmission.php">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="placement_id" value="<?php echo (int)$placement['placement_id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-warning">
                                                    Allow resubmission
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($placement['acceptance_letter'])): ?>
                                        <a href="<?php echo PUBLIC_URL; ?>/uploads/placements/<?php echo rawurlencode($placement['acceptance_letter']); ?>"
                                           target="_blank"
                                           class="btn btn-sm btn-success" title="View Acceptance Letter">
                                            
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

    <!-- Empty State -->
    <div class="empty-state">
        <div class="empty-icon"></div>
        <h3>No Placement Submissions Found</h3>
        <?php if (!empty($search) || !empty($faculty) || !empty($status) || !empty($academicYear)): ?>
            <p>No placements match your current filters.</p>
            <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php" class="btn btn-primary">
                Clear Filters
            </a>
        <?php else: ?>
            <p>
                <?php echo $isMainAdmin
                    ? 'No students have submitted placement details yet.'
                    : 'No students in your faculty have submitted placement details yet.'; ?>
            </p>
        <?php endif; ?>
    </div>

    <?php endif; ?>
</div>

<style>
    .placements-list-page { max-width: 1200px; margin: 0 auto; }

    .status-tabs {
        display: flex;
        gap: 4px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 4px;
        margin-bottom: 20px;
        overflow-x: auto;
    }

    .tab {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        border-radius: 8px;
        color: var(--secondary-text);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .tab:hover { background: var(--page-bg); color: var(--primary-text); }
    .tab.active { background: var(--accent-color); color: white; }

    .tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 8px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 600;
        background: var(--page-bg);
        color: var(--secondary-text);
        min-width: 20px;
        height: 20px;
    }

    .tab.active .tab-count { background: rgba(255,255,255,0.2); color: white; }
    .tab-count.pending  { background: #FDF7EB; color: #8A6D2A; }
    .tab-count.approved { background: #EDF7F3; color: #2D6B56; }
    .tab-count.rejected { background: #FDF0ED; color: #8A4A3A; }

    .search-filter-section {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 16px;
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
        margin-bottom: 16px;
        padding: 8px 0;
        color: var(--secondary-text);
        font-size: 14px;
    }

    .results-count strong { color: var(--primary-text); }

    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }

    table thead th {
        text-align: left;
        padding: 12px 14px;
        background: var(--page-bg);
        color: var(--secondary-text);
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        border-bottom: 2px solid var(--border-color);
        white-space: nowrap;
    }

    table tbody td {
        padding: 12px 14px;
        border-bottom: 1px solid var(--border-color);
        color: var(--primary-text);
        vertical-align: middle;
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
    .company-supervisor { font-size: 12px; color: var(--secondary-text); }

    .period-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .period-end { font-size: 12px; color: var(--secondary-text); }
    .period-year {
        font-size: 11px;
        color: var(--secondary-text);
        background: var(--page-bg);
        padding: 1px 8px;
        border-radius: 4px;
        display: inline-block;
        width: fit-content;
        margin-top: 2px;
    }

    .status-badge {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.approved { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected { background: #FDF0ED; color: #8A4A3A; }

    .reviewed-by { font-size: 11px; color: var(--secondary-text); margin-top: 4px; }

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
    .btn-sm { padding: 4px 8px; font-size: 12px; min-width: 28px; min-height: 28px; }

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
        text-align: center;
        padding: 60px 20px;
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
    }

    .empty-icon { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { font-size: 22px; color: var(--primary-text); margin-bottom: 8px; }
    .empty-state p { color: var(--secondary-text); margin-bottom: 20px; }

    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0;
        overflow: hidden;
        margin-bottom: 20px;
    }

    @media (max-width: 1024px) { .table-wrapper { overflow-x: auto; } }

    @media (max-width: 768px) {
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

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>