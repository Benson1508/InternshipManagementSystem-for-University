<?php
// student/my_reports.php - View student's reports

// Define page title
$pageTitle = 'My Reports';
$pageSubtitle = 'View and manage your internship reports';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

// Get student details
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, email, phone, faculty_id 
     FROM students 
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$studentId = $student['student_id'];

// Get filter parameters
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'submission_date';
$order = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'ASC' : 'DESC';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Build query conditions
$whereConditions = ["r.student_id = ?"];
$params = [$studentId];

if (!empty($status)) {
    $whereConditions[] = "r.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(r.title LIKE ? OR i.title LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM internship_reports r 
             JOIN internships i ON r.internship_id = i.internship_id
             $whereClause";
$totalReports = dbFetchValue($countSql, $params) ?: 0;
$totalPages = ceil($totalReports / $perPage);

// Get reports
$sql = "SELECT r.*, 
            i.title as internship_title,
            i.start_date,
            i.end_date,
            i.supervisor_name,
            e.company_name
        FROM internship_reports r
        JOIN internships i ON r.internship_id = i.internship_id
        JOIN employers e ON i.employer_id = e.employer_id
        $whereClause
        ORDER BY $sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$reports = dbFetchAll($sql, $params);

// Get status counts for badges
$statusCounts = [
    'submitted' => dbCount('internship_reports', 'student_id = ? AND status = "submitted"', [$studentId]),
    'reviewed' => dbCount('internship_reports', 'student_id = ? AND status = "reviewed"', [$studentId])
];

// Check if student has active internship for submitting reports
$activeInternship = dbFetchOne(
    "SELECT internship_id, title FROM internships 
     WHERE student_id = ? AND status = 'in_progress' AND is_deleted = 0",
    [$studentId]
);

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- MY REPORTS -->
<!-- ============================================ -->

<div class="my-reports-page">
    
    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <?php if ($activeInternship): ?>
            <a href="<?php echo BASE_URL; ?>/public/student/submit_report.php" class="btn btn-primary">
                <span class="btn-icon"></span> Submit New Report
            </a>
        <?php endif; ?>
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
                           placeholder="Search by report title or internship..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>
                
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                
                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($status)): ?>
                        <a href="<?php echo BASE_URL; ?>/public/student/my_reports.php" class="btn btn-secondary">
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
            <p>Showing <strong><?php echo $totalReports; ?></strong> reports</p>
        <?php else: ?>
            <p>No reports found.</p>
        <?php endif; ?>
    </div>
    
    <!-- Reports List -->
    <?php if (!empty($reports)): ?>
        <?php foreach ($reports as $report): ?>
            <div class="report-card">
                <div class="report-card-header">
                    <div class="report-title-section">
                        <h3 class="report-title"><?php echo htmlspecialchars($report['title']); ?></h3>
                        <span class="status-badge <?php echo $report['status']; ?>">
                            <?php echo ucfirst($report['status']); ?>
                        </span>
                    </div>
                    <div class="report-date">
                        <?php echo formatDate($report['submission_date'], 'd M Y'); ?>
                    </div>
                </div>
                
                <div class="report-card-body">
                    <div class="report-details">
                        <div class="detail-item">
                            <span class="detail-label">Internship</span>
                            <span class="detail-value"><?php echo htmlspecialchars($report['internship_title']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Company</span>
                            <span class="detail-value"><?php echo htmlspecialchars($report['company_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Supervisor</span>
                            <span class="detail-value"><?php echo htmlspecialchars($report['supervisor_name']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Submitted</span>
                            <span class="detail-value"><?php echo formatDateTime($report['submission_date']); ?></span>
                        </div>
                        <?php if ($report['status'] === 'reviewed' && $report['admin_remarks']): ?>
                            <div class="detail-item admin-remarks">
                                <span class="detail-label">Admin Remarks</span>
                                <span class="detail-value"><?php echo htmlspecialchars($report['admin_remarks']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="report-card-footer">
                    <?php if ($report['file_path']): ?>
                        <?php if (isWeeklyLogbookReport($report)): ?>
                            <a href="<?php echo BASE_URL; ?>/student/view_weekly_logbook.php?id=<?php echo (int)$report['report_id']; ?>"
                               class="btn btn-sm btn-secondary">View Logbook</a>
                            <a href="<?php echo BASE_URL; ?>/student/view_weekly_logbook.php?id=<?php echo (int)$report['report_id']; ?>&download=1"
                               class="btn btn-sm btn-secondary">Download</a>
                        <?php else: ?>
                            <a href="<?php echo BASE_URL; ?>/public/uploads/reports/<?php echo htmlspecialchars($report['file_path']); ?>"
                               target="_blank" class="btn btn-sm btn-secondary">View Report</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php if ($report['status'] === 'submitted'): ?>
                        <span class="status-message">⏳ Pending review by administrator</span>
                    <?php elseif ($report['status'] === 'reviewed'): ?>
                        <span class="status-message reviewed"> Reviewed by administrator</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        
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
                $endPage = min($totalPages, $page + 2);
                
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
            <h3>No Reports Found</h3>
            <p>You haven't submitted any reports yet.</p>
            <?php if ($activeInternship): ?>
                <a href="<?php echo BASE_URL; ?>/public/student/submit_report.php" class="btn btn-primary">
                    Submit Your First Report
                </a>
            <?php else: ?>
                <p class="text-muted">You need an active internship to submit reports.</p>
                <a href="<?php echo BASE_URL; ?>/public/student/browse_opportunities.php" class="btn btn-secondary">
                    Browse Opportunities
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       MY REPORTS PAGE
       ========================================== */
    .my-reports-page {
        max-width: 1000px;
        margin: 0 auto;
    }
    
    /* ==========================================
       PAGE HEADER ACTIONS
       ========================================== */
    .page-header-actions {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 16px;
    }
    
    /* ==========================================
       STATUS TABS
       ========================================== */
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
    
    .tab:hover {
        background: var(--page-bg);
        color: var(--primary-text);
    }
    
    .tab.active {
        background: var(--accent-color);
        color: white;
    }
    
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
    
    .tab.active .tab-count {
        background: rgba(255,255,255,0.2);
        color: white;
    }
    
    .tab-count.submitted {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .tab-count.reviewed {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    /* ==========================================
       SEARCH & FILTER
       ========================================== */
    .search-filter-section {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 16px;
    }
    
    .filter-form {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
    }
    
    .filter-row {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        width: 100%;
        align-items: center;
    }
    
    .search-input-wrapper {
        flex: 2;
        position: relative;
        min-width: 200px;
    }
    
    .search-input-wrapper .form-control {
        padding-right: 44px;
        height: 44px;
        border-radius: 8px;
        width: 100%;
    }
    
    .search-btn {
        position: absolute;
        right: 4px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        padding: 8px 12px;
        cursor: pointer;
        font-size: 18px;
        color: var(--secondary-text);
        border-radius: 6px;
        transition: var(--transition);
    }
    
    .search-btn:hover {
        background: var(--page-bg);
        color: var(--primary-text);
    }
    
    .filter-actions {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }
    
    /* ==========================================
       RESULTS COUNT
       ========================================== */
    .results-count {
        margin-bottom: 16px;
        padding: 8px 0;
        color: var(--secondary-text);
        font-size: 14px;
    }
    
    .results-count strong {
        color: var(--primary-text);
    }
    
    /* ==========================================
       REPORT CARD
       ========================================== */
    .report-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        margin-bottom: 16px;
        overflow: hidden;
        transition: all 0.2s ease;
    }
    
    .report-card:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.06);
        border-color: var(--accent-color);
    }
    
    .report-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .report-title-section {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    
    .report-title {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    
    .report-date {
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    .report-card-body {
        padding: 16px 20px;
    }
    
    .report-details {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px 24px;
    }
    
    .detail-item {
        display: flex;
        justify-content: space-between;
        padding: 4px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    
    .detail-item:last-child {
        border-bottom: none;
    }
    
    .detail-item.admin-remarks {
        grid-column: 1 / -1;
    }
    
    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
    }
    
    .detail-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
    }
    
    .report-card-footer {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 12px 20px;
        border-top: 1px solid var(--border-color);
        background: var(--page-bg);
        flex-wrap: wrap;
    }
    
    .status-message {
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    .status-message.reviewed {
        color: var(--success);
        font-weight: 500;
    }
    
    /* ==========================================
       STATUS BADGE
       ========================================== */
    .status-badge {
        display: inline-block;
        padding: 3px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }
    
    .status-badge.submitted {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .status-badge.reviewed {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    /* ==========================================
       BUTTONS
       ========================================== */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 18px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }
    
    .btn-primary {
        background: var(--accent-color);
        color: white;
        border-color: var(--accent-color);
    }
    
    .btn-primary:hover {
        background: var(--accent-dark);
        border-color: var(--accent-dark);
        color: white;
    }
    
    .btn-secondary {
        background: var(--page-bg);
        color: var(--primary-text);
        border-color: var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .btn-sm {
        padding: 4px 12px;
        font-size: 12px;
    }
    
    .btn-icon {
        font-size: 14px;
    }
    
    /* ==========================================
       PAGINATION
       ========================================== */
    .pagination-section {
        display: flex;
        justify-content: center;
        padding: 20px 0;
    }
    
    .pagination {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }
    
    .page-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 8px 16px;
        min-width: 40px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--card-bg);
        color: var(--secondary-text);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    
    .page-link:hover {
        background: var(--page-bg);
        border-color: var(--accent-color);
        color: var(--accent-color);
    }
    
    .page-link.active {
        background: var(--accent-color);
        border-color: var(--accent-color);
        color: white;
        cursor: default;
    }
    
    .page-ellipsis {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 8px 4px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       EMPTY STATE
       ========================================== */
    .empty-state {
        text-align: center;
        padding: 60px 20px;
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
    }
    
    .empty-icon {
        font-size: 64px;
        margin-bottom: 16px;
        opacity: 0.5;
    }
    
    .empty-state h3 {
        font-size: 22px;
        color: var(--primary-text);
        margin-bottom: 8px;
    }
    
    .empty-state p {
        color: var(--secondary-text);
        margin-bottom: 20px;
    }
    
    .text-muted {
        color: var(--secondary-text);
        font-size: 14px;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .status-tabs {
            flex-wrap: nowrap;
            overflow-x: auto;
        }
        
        .tab {
            padding: 8px 14px;
            font-size: 12px;
        }
        
        .filter-row {
            flex-direction: column;
            align-items: stretch;
        }
        
        .search-input-wrapper {
            width: 100%;
        }
        
        .filter-actions {
            justify-content: flex-start;
        }
        
        .report-details {
            grid-template-columns: 1fr;
        }
        
        .detail-item {
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
        }
        
        .detail-value {
            text-align: left;
        }
        
        .report-card-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .report-card-footer {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .page-header-actions {
            justify-content: flex-start;
        }
        
        .pagination {
            gap: 4px;
        }
        
        .page-link {
            padding: 6px 12px;
            font-size: 13px;
            min-width: 34px;
        }
    }
    
    @media (max-width: 480px) {
        .report-title {
            font-size: 14px;
        }
        
        .report-card-body {
            padding: 12px 14px;
        }
        
        .report-card-footer {
            padding: 10px 14px;
        }
        
        .page-link {
            padding: 4px 10px;
            font-size: 12px;
            min-width: 30px;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>