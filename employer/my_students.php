<?php
// employer/my_students.php - View all assigned students

// Define page title
$pageTitle = 'My Students';
$pageSubtitle = 'View all students assigned to your company';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Get employer ID from user session
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name FROM employers WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$employerId = $employer['employer_id'];

// Get filter parameters
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'start_date';
$order = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'ASC' : 'DESC';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Build query conditions
$whereConditions = ["i.employer_id = ?", "i.is_deleted = 0"];
$params = [$employerId];

if (!empty($status)) {
    $whereConditions[] = "i.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(s.full_name LIKE ? OR s.student_number LIKE ? OR i.title LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM internships i 
             JOIN students s ON i.student_id = s.student_id 
             $whereClause";
$totalStudents = dbFetchValue($countSql, $params) ?: 0;
$totalPages = ceil($totalStudents / $perPage);

// Get students
$sql = "SELECT i.*, 
            s.student_id, s.full_name as student_name, 
            s.student_number, s.course, s.email as student_email, 
            s.phone as student_phone, s.resume_path,
            f.faculty_name,
            (SELECT COUNT(*) FROM evaluations e WHERE e.internship_id = i.internship_id) as evaluation_count,
            (SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) as report_count,
            (SELECT e.status FROM evaluations e WHERE e.internship_id = i.internship_id ORDER BY e.evaluation_id DESC LIMIT 1) as latest_evaluation_status
        FROM internships i
        JOIN students s ON i.student_id = s.student_id
        JOIN faculties f ON s.faculty_id = f.faculty_id
        $whereClause
        ORDER BY $sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$students = dbFetchAll($sql, $params);

// Get status counts for badges
$statusCounts = [
    'pending' => dbCount('internships', 'employer_id = ? AND status = "pending" AND is_deleted = 0', [$employerId]),
    'in_progress' => dbCount('internships', 'employer_id = ? AND status = "in_progress" AND is_deleted = 0', [$employerId]),
    'completed' => dbCount('internships', 'employer_id = ? AND status = "completed" AND is_deleted = 0', [$employerId])
];

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- MY STUDENTS -->
<!-- ============================================ -->

<div class="my-students-page">
    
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
                           placeholder="Search by student name, number, or internship..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>
                
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
                
                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($status)): ?>
                        <a href="<?php echo BASE_URL; ?>/employer/my_students.php" class="btn btn-secondary">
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
            <p>Showing <strong><?php echo $totalStudents; ?></strong> students</p>
        <?php else: ?>
            <p>No students found.</p>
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
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'student_name', 'order' => ($sort === 'student_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>" 
                               class="sort-link">
                                Student
                                <?php if ($sort === 'student_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Internship</th>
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
                        <th>Evaluation</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td>
                                <div class="student-info">
                                    <div class="student-name"><?php echo htmlspecialchars($student['student_name']); ?></div>
                                    <div class="student-number"><?php echo htmlspecialchars($student['student_number']); ?></div>
                                    <div class="student-course"><?php echo htmlspecialchars($student['course']); ?></div>
                                    <div class="student-faculty"> <?php echo htmlspecialchars($student['faculty_name']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="internship-info">
                                    <div class="internship-title"><?php echo htmlspecialchars($student['title']); ?></div>
                                    <div class="internship-location"> <?php echo htmlspecialchars($student['location']); ?></div>
                                    <div class="internship-supervisor"> <?php echo htmlspecialchars($student['supervisor_name']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="period-info">
                                    <div><?php echo formatDate($student['start_date'], 'd M Y'); ?></div>
                                    <div class="period-end">→ <?php echo formatDate($student['end_date'], 'd M Y'); ?></div>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $student['status']; ?>">
                                    <?php 
                                    $statusLabels = [
                                        'pending' => 'Pending',
                                        'in_progress' => 'In Progress',
                                        'completed' => 'Completed'
                                    ];
                                    echo $statusLabels[$student['status']] ?? ucfirst($student['status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <div class="report-info">
                                    <span class="report-count"> <?php echo $student['report_count']; ?></span>
                                </div>
                            </td>
                            <td>
                                <?php if ($student['evaluation_count'] > 0): ?>
                                    <div class="evaluation-status">
                                        <span class="status-badge <?php echo $student['latest_evaluation_status']; ?>">
                                            <?php echo ucfirst($student['latest_evaluation_status']); ?>
                                        </span>
                                        <div class="evaluation-count">⭐ <?php echo $student['evaluation_count']; ?> evaluations</div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">Not evaluated</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/employer/view_student.php?id=<?php echo $student['student_id']; ?>" 
                                       class="btn btn-sm btn-secondary" title="View Student">
                                        
                                    </a>
                                    <?php if ($student['status'] !== 'completed' && $student['evaluation_count'] == 0): ?>
                                        <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?student_id=<?php echo $student['student_id']; ?>" 
                                           class="btn btn-sm btn-primary" title="Evaluate">
                                            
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
            <div class="empty-icon">‍</div>
            <h3>No Students Assigned</h3>
            <p>You don't have any students assigned to your company yet.</p>
            <p class="text-muted">Students will appear here once an administrator assigns them to your company.</p>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       MY STUDENTS PAGE
       ========================================== */
    .my-students-page {
        max-width: 1200px;
        margin: 0 auto;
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
    
    .tab-count.pending {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .tab-count.in_progress {
        background: #EBF2FA;
        color: #2A4A6F;
    }
    
    .tab-count.completed {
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
       TABLE
       ========================================== */
    .table-wrapper {
        overflow-x: auto;
    }
    
    table {
        width: 100%;
        border-collapse: collapse;
        font-size: 14px;
    }
    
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
    
    table tbody tr:hover td {
        background: var(--page-bg);
    }
    
    /* ==========================================
       SORT LINK
       ========================================== */
    .sort-link {
        color: var(--secondary-text);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    
    .sort-link:hover {
        color: var(--primary-text);
    }
    
    .sort-icon {
        font-size: 10px;
    }
    
    /* ==========================================
       STUDENT INFO
       ========================================== */
    .student-info {
        display: flex;
        flex-direction: column;
        gap: 1px;
    }
    
    .student-name {
        font-weight: 600;
        color: var(--primary-text);
    }
    
    .student-number {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    .student-course {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    .student-faculty {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       INTERNSHIP INFO
       ========================================== */
    .internship-info {
        display: flex;
        flex-direction: column;
        gap: 1px;
    }
    
    .internship-title {
        font-weight: 500;
        color: var(--primary-text);
    }
    
    .internship-location {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    .internship-supervisor {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       PERIOD INFO
       ========================================== */
    .period-info {
        display: flex;
        flex-direction: column;
        gap: 1px;
        font-size: 13px;
        color: var(--primary-text);
    }
    
    .period-end {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       STATUS BADGE
       ========================================== */
    .status-badge {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }
    
    .status-badge.pending {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .status-badge.in_progress {
        background: #EBF2FA;
        color: #2A4A6F;
    }
    
    .status-badge.completed {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .status-badge.approved {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .status-badge.rejected {
        background: #FDF0ED;
        color: #8A4A3A;
    }
    
    /* ==========================================
       REPORT INFO
       ========================================== */
    .report-info {
        display: flex;
        align-items: center;
        gap: 4px;
    }
    
    .report-count {
        font-size: 14px;
        font-weight: 500;
        color: var(--primary-text);
    }
    
    /* ==========================================
       EVALUATION STATUS
       ========================================== */
    .evaluation-status {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    
    .evaluation-count {
        font-size: 11px;
        color: var(--secondary-text);
    }
    
    .text-muted {
        color: var(--secondary-text);
        font-size: 13px;
    }
    
    /* ==========================================
       ACTION BUTTONS
       ========================================== */
    .action-buttons {
        display: flex;
        gap: 4px;
        flex-wrap: wrap;
    }
    
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        padding: 6px 10px;
        border-radius: 6px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
        min-width: 32px;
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
        padding: 4px 8px;
        font-size: 12px;
        min-width: 28px;
        min-height: 28px;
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
       CARD
       ========================================== */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0;
        overflow: hidden;
        margin-bottom: 20px;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 1024px) {
        .table-wrapper {
            overflow-x: auto;
        }
    }
    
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
        
        table {
            font-size: 13px;
        }
        
        table thead th,
        table tbody td {
            padding: 8px 10px;
        }
        
        .action-buttons {
            flex-direction: column;
            gap: 2px;
        }
        
        .action-buttons .btn {
            width: 100%;
            justify-content: center;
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
        table {
            font-size: 12px;
        }
        
        table thead th,
        table tbody td {
            padding: 6px 8px;
        }
        
        .student-name {
            font-size: 13px;
        }
        
        .status-badge {
            font-size: 10px;
            padding: 2px 8px;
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