<?php
// employer/applications.php - List applications received for this employer's opportunities

$pageTitle = 'Applications';
$pageSubtitle = 'Students who have applied to your opportunities';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// Load this employer's row
// ============================================
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name
     FROM employers
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerId = (int)$employer['employer_id'];

// ============================================
// Filters
// ============================================
$status      = isset($_GET['status'])      ? trim($_GET['status'])      : '';
$search      = isset($_GET['search'])      ? trim($_GET['search'])      : '';
$opportunityId = isset($_GET['opportunity_id']) ? (int)$_GET['opportunity_id'] : 0;
$page        = isset($_GET['page'])        ? max(1, (int)$_GET['page']) : 1;

// Sort whitelist
$sortWhitelist = ['submitted_at', 'status'];
$sort  = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'submitted_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause (always scoped to this employer)
// ============================================
$whereConditions = ["o.employer_id = ?"];
$params = [$employerId];

if (!empty($status) && in_array($status, ['submitted','under_review','approved','rejected'], true)) {
    $whereConditions[] = "a.status = ?";
    $params[] = $status;
}

if ($opportunityId > 0) {
    $whereConditions[] = "a.opportunity_id = ?";
    $params[] = $opportunityId;
}

if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR o.title LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalApplications = dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalApplications > 0 ? (int)ceil($totalApplications / $perPage) : 1;

// ============================================
// Fetch applications
// ============================================
$sql = "SELECT a.application_id, a.status, a.submitted_at, a.reviewed_at,
               a.rejection_reason,
               s.student_id, s.full_name AS student_name, s.student_number,
               s.course, s.phone AS student_phone, s.email AS student_email,
               f.faculty_name,
               o.opportunity_id, o.title AS opportunity_title, o.academic_year,
               (SELECT COUNT(*) FROM application_documents d
                WHERE d.application_id = a.application_id) AS document_count
        FROM applications a
        JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
        JOIN students s                 ON a.student_id     = s.student_id
        JOIN faculties f                ON s.faculty_id     = f.faculty_id
        $whereClause
        ORDER BY a.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$applications = dbFetchAll($sql, $params);

// ============================================
// Status counts (always scoped to this employer)
// ============================================
$statusCounts = [
    'all'          => dbFetchValue(
        "SELECT COUNT(*) FROM applications a
         JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
         WHERE o.employer_id = ?",
        [$employerId]
    ) ?: 0,
    'submitted'    => dbFetchValue(
        "SELECT COUNT(*) FROM applications a
         JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
         WHERE o.employer_id = ? AND a.status = 'submitted'",
        [$employerId]
    ) ?: 0,
    'under_review' => dbFetchValue(
        "SELECT COUNT(*) FROM applications a
         JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
         WHERE o.employer_id = ? AND a.status = 'under_review'",
        [$employerId]
    ) ?: 0,
    'approved'     => dbFetchValue(
        "SELECT COUNT(*) FROM applications a
         JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
         WHERE o.employer_id = ? AND a.status = 'approved'",
        [$employerId]
    ) ?: 0,
    'rejected'     => dbFetchValue(
        "SELECT COUNT(*) FROM applications a
         JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
         WHERE o.employer_id = ? AND a.status = 'rejected'",
        [$employerId]
    ) ?: 0,
];

// ============================================
// This employer's opportunities (for the filter dropdown)
// ============================================
$myOpportunities = dbFetchAll(
    "SELECT opportunity_id, title FROM internship_opportunities
     WHERE employer_id = ?
     ORDER BY created_at DESC",
    [$employerId]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="applications-page">

    <!-- Status filter tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo $statusCounts['all']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'submitted', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'submitted' ? 'active' : ''; ?>">
             Submitted
            <span class="tab-count submitted"><?php echo $statusCounts['submitted']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'under_review', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'under_review' ? 'active' : ''; ?>">
            ⏳ In Review
            <span class="tab-count review"><?php echo $statusCounts['under_review']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'approved', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'approved' ? 'active' : ''; ?>">
             Approved
            <span class="tab-count approved"><?php echo $statusCounts['approved']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'rejected', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'rejected' ? 'active' : ''; ?>">
             Not Successful
            <span class="tab-count rejected"><?php echo $statusCounts['rejected']; ?></span>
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
                           placeholder="Search by student name, student number, or opportunity..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <?php if (!empty($myOpportunities)): ?>
                <div class="filter-wrapper">
                    <select name="opportunity_id" class="form-control" onchange="this.form.submit()">
                        <option value="">All Opportunities</option>
                        <?php foreach ($myOpportunities as $opp): ?>
                            <option value="<?php echo (int)$opp['opportunity_id']; ?>"
                                    <?php echo ($opportunityId === (int)$opp['opportunity_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($opp['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($status) || $opportunityId > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results count -->
    <div class="results-count">
        <?php if ($totalApplications > 0): ?>
            <p>
                Showing <strong><?php echo $totalApplications; ?></strong>
                application<?php echo $totalApplications === 1 ? '' : 's'; ?>
            </p>
        <?php else: ?>
            <p>No applications found.</p>
        <?php endif; ?>
    </div>

    <!-- Table -->
    <?php if (!empty($applications)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Opportunity</th>
                        <th>Documents</th>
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
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($app['student_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($app['student_number']); ?></div>
                                    <div class="student-course"><?php echo htmlspecialchars($app['course']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="opportunity-info">
                                    <div class="opp-title"><?php echo htmlspecialchars($app['opportunity_title']); ?></div>
                                    <div class="opp-year"><?php echo htmlspecialchars($app['academic_year']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="doc-count">
                                     <?php echo (int)$app['document_count']; ?> file<?php echo $app['document_count'] == 1 ? '' : 's'; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($app['status']); ?>">
                                    <?php echo [
                                        'submitted'    => ' Submitted',
                                        'under_review' => '⏳ In Review',
                                        'approved'     => ' Approved',
                                        'rejected'     => ' Not Successful',
                                    ][$app['status']] ?? ucfirst($app['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="submitted-info">
                                    <div><?php echo formatDate($app['submitted_at'], 'd M Y'); ?></div>
                                    <div class="submitted-time"><?php echo formatDate($app['submitted_at'], 'H:i'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$app['application_id']; ?>"
                                       class="btn btn-sm btn-primary" title="Review application">
                                         Review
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
            <h3>No Applications Yet</h3>
            <p>
                <?php if (!empty($search) || !empty($status) || $opportunityId > 0): ?>
                    No applications match the current filters.
                <?php else: ?>
                    When students apply for your posted opportunities, their applications will appear here.
                <?php endif; ?>
            </p>
            <?php if (!empty($search) || !empty($status) || $opportunityId > 0): ?>
                <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="btn btn-primary">
                    Clear Filters
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<style>
    .applications-page { max-width: 1300px; margin: 0 auto; }

    /* Status tabs */
    .status-tabs {
        display: flex; gap: 4px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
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
    .tab-count.submitted { background: #EBF2FA; color: #2A4A6F; }
    .tab-count.review    { background: #FDF7EB; color: #8A6D2A; }
    .tab-count.approved  { background: #EDF7F3; color: #2D6B56; }
    .tab-count.rejected  { background: #FDF0ED; color: #8A4A3A; }

    /* Search & filter */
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

    /* Results */
    .results-count {
        margin-bottom: 16px; padding: 8px 0;
        color: var(--secondary-text); font-size: 14px;
    }
    .results-count strong { color: var(--primary-text); }

    /* Table */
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

    .opportunity-info { display: flex; flex-direction: column; gap: 1px; }
    .opp-title { font-weight: 500; color: var(--primary-text); }
    .opp-year  { font-size: 12px; color: var(--secondary-text); }

    .doc-count { font-size: 13px; color: var(--secondary-text); }

    .status-badge {
        display: inline-block; padding: 4px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; white-space: nowrap;
    }
    .status-badge.submitted    { background: #EBF2FA; color: #2A4A6F; }
    .status-badge.under_review { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.approved     { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected     { background: #FDF0ED; color: #8A4A3A; }

    .submitted-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .submitted-time { font-size: 11px; color: var(--secondary-text); }

    .action-buttons { display: flex; gap: 4px; flex-wrap: wrap; }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; justify-content: center;
        gap: 4px; padding: 6px 12px; border-radius: 6px;
        font-size: 13px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 5px 12px; font-size: 12px; }

    /* Pagination */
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

    /* Empty state */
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

    /* Responsive */
    @media (max-width: 1024px) { .table-wrapper { overflow-x: auto; } }
    @media (max-width: 768px) {
        .status-tabs { flex-wrap: nowrap; overflow-x: auto; }
        .tab { padding: 8px 14px; font-size: 12px; }
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { width: 100%; }
        .filter-wrapper { width: 100%; min-width: auto; }
        .filter-wrapper .form-control { width: 100%; }
        table { font-size: 13px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .action-buttons { flex-direction: column; }
        .action-buttons .btn { width: 100%; justify-content: center; }
    }
    @media (max-width: 480px) {
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
        .student-name { font-size: 13px; }
        .status-badge { font-size: 10px; padding: 2px 8px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>