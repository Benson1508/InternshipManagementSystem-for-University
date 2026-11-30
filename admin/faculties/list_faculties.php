<?php
// admin/faculties/list_faculties.php - List all faculties

// Define page title
$pageTitle = 'Faculties';
$pageSubtitle = 'Manage all faculties in the system';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true); // Only main admin can manage faculties

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

// Delete only faculties that are no longer referenced anywhere in the database.
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $facultyId = (int)($_POST['faculty_id'] ?? 0);
        $faculty = $facultyId > 0
            ? dbFetchOne('SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?', [$facultyId])
            : null;

        if (!$faculty) {
            $errors[] = 'The selected faculty could not be found.';
        } else {
            try {
                $referenceTables = dbFetchAll(
                    "SELECT TABLE_NAME AS table_name
                     FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND COLUMN_NAME = 'faculty_id'
                       AND TABLE_NAME <> 'faculties'"
                );
                $references = [];
                foreach ($referenceTables as $referenceTable) {
                    $tableName = (string)$referenceTable['table_name'];
                    $quotedTable = '`' . str_replace('`', '``', $tableName) . '`';
                    $referenceCount = (int)dbFetchValue(
                        "SELECT COUNT(*) FROM {$quotedTable} WHERE faculty_id = ?",
                        [$facultyId]
                    );
                    if ($referenceCount > 0) {
                        $references[] = number_format($referenceCount) . ' '
                            . str_replace('_', ' ', $tableName) . ' record'
                            . ($referenceCount === 1 ? '' : 's');
                    }
                }

                if ($references) {
                    $errors[] = 'This faculty is still in use by ' . implode(', ', $references)
                        . '. Reassign or remove those records before deleting it.';
                } else {
                    dbBeginTransaction();
                    if (!dbDelete('faculties', 'faculty_id = ?', [$facultyId])) {
                        throw new RuntimeException('Faculty delete query failed.');
                    }
                    logAction(
                        (int)$_SESSION['user_id'],
                        'deleted_faculty',
                        'faculty',
                        $facultyId,
                        'Deleted faculty: ' . $faculty['faculty_name']
                    );
                    if (!dbCommit()) {
                        throw new RuntimeException('Faculty delete transaction could not be committed.');
                    }
                    setFlash('success', 'Faculty deleted successfully.');
                    redirect(BASE_URL . '/admin/faculties/list_faculties.php');
                }
            } catch (Throwable $e) {
                if (db()->inTransaction()) {
                    dbRollback();
                }
                error_log('Error deleting faculty ' . $facultyId . ': ' . $e->getMessage());
                $errors[] = 'The faculty could not be deleted. No changes were saved.';
            }
        }
    }
}

// Get filter parameters
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) && is_string($_GET['sort']) ? trim($_GET['sort']) : 'faculty_name';
$sortColumns = [
    'faculty_name' => 'f.faculty_name',
    'student_count' => 'student_count',
    'admin_count' => 'admin_count',
    'created_at' => 'f.created_at',
];
if (!isset($sortColumns[$sort])) {
    $sort = 'faculty_name';
}
$order = isset($_GET['order']) && $_GET['order'] === 'desc' ? 'DESC' : 'ASC';
$page = max(1, isset($_GET['page']) ? (int)$_GET['page'] : 1);
$perPage = 20;

// Build query conditions
$whereConditions = ["1=1"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "faculty_name LIKE ?";
    $params[] = '%' . $search . '%';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM faculties $whereClause";
$totalFaculties = dbFetchValue($countSql, $params) ?: 0;
$totalPages = (int)ceil($totalFaculties / $perPage);
$page = $totalPages > 0 ? min($page, $totalPages) : 1;
$offset = ($page - 1) * $perPage;

// Get faculties
$sql = "SELECT f.*, 
               (SELECT COUNT(*) FROM students s WHERE s.faculty_id = f.faculty_id) as student_count,
               (SELECT COUNT(*) FROM users u WHERE u.faculty_id = f.faculty_id AND u.role = 'admin' AND u.admin_scope = 'faculty') as admin_count
        FROM faculties f
        $whereClause
        ORDER BY {$sortColumns[$sort]} $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$faculties = dbFetchAll($sql, $params);

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- FACULTIES LIST -->
<!-- ============================================ -->

<div class="faculties-list-page">

    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    
    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/faculties/add_faculty.php" class="btn btn-primary">
            <span class="btn-icon"></span> Add Faculty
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
                           placeholder="Search faculties..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>
                
                <div class="filter-actions">
                    <?php if (!empty($search)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
    
    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalFaculties > 0): ?>
            <p>Showing <strong><?php echo $totalFaculties; ?></strong> faculties</p>
        <?php else: ?>
            <p>No faculties found.</p>
        <?php endif; ?>
    </div>
    
    <!-- Faculties Table -->
    <?php if (!empty($faculties)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'faculty_name', 'order' => ($sort === 'faculty_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>" 
                               class="sort-link">
                                Faculty Name
                                <?php if ($sort === 'faculty_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'student_count', 'order' => ($sort === 'student_count' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>" 
                               class="sort-link">
                                Students
                                <?php if ($sort === 'student_count'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'admin_count', 'order' => ($sort === 'admin_count' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>" 
                               class="sort-link">
                                Admins
                                <?php if ($sort === 'admin_count'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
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
                    <?php foreach ($faculties as $faculty): ?>
                        <tr>
                            <td>
                                <div class="faculty-info">
                                    <span class="faculty-name"><?php echo htmlspecialchars($faculty['faculty_name']); ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="stats-badge">
                                    <span class="stat-number"><?php echo number_format($faculty['student_count']); ?></span>
                                    <span class="stat-label">students</span>
                                </div>
                            </td>
                            <td>
                                <div class="stats-badge">
                                    <span class="stat-number"><?php echo number_format($faculty['admin_count']); ?></span>
                                    <span class="stat-label">admins</span>
                                </div>
                            </td>
                            <td>
                                <div class="created-info">
                                    <div><?php echo formatDate($faculty['created_at'], 'd M Y'); ?></div>
                                    <div class="created-time"><?php echo formatDate($faculty['created_at'], 'H:i'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/faculties/edit_faculty.php?id=<?php echo (int)$faculty['faculty_id']; ?>"
                                       class="btn btn-sm btn-primary" title="Edit">
                                        Edit
                                    </a>
                                    <form method="POST" action="" class="inline-delete-form"
                                          onsubmit="return confirm('Delete this faculty? This cannot be undone.');">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="faculty_id" value="<?php echo (int)$faculty['faculty_id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete">Delete</button>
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
            <h3>No Faculties Found</h3>
            <p>There are currently no faculties in the system.</p>
            <a href="<?php echo BASE_URL; ?>/admin/faculties/add_faculty.php" class="btn btn-primary">
                Add Your First Faculty
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       FACULTIES LIST PAGE
       ========================================== */
    .faculties-list-page {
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
        flex: 1;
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
       FACULTY INFO
       ========================================== */
    .faculty-info {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .faculty-name {
        font-weight: 600;
        color: var(--primary-text);
    }
    
    /* ==========================================
       STATS BADGE
       ========================================== */
    .stats-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 2px 10px;
        background: var(--page-bg);
        border-radius: 4px;
        font-size: 13px;
    }
    
    .stats-badge .stat-number {
        font-weight: 700;
        color: var(--primary-text);
    }
    
    .stats-badge .stat-label {
        color: var(--secondary-text);
        font-size: 12px;
    }
    
    /* ==========================================
       CREATED INFO
       ========================================== */
    .created-info {
        display: flex;
        flex-direction: column;
        gap: 1px;
        font-size: 13px;
        color: var(--primary-text);
    }
    
    .created-time {
        font-size: 11px;
        color: var(--secondary-text);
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
    
    .btn-danger {
        background: var(--danger);
        color: white;
        border-color: var(--danger);
    }
    
    .btn-danger:hover {
        background: #C0705A;
        border-color: #C0705A;
    }
    
    .btn-sm {
        padding: 4px 8px;
        font-size: 12px;
        min-width: 28px;
        min-height: 28px;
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
        .page-header-actions {
            justify-content: flex-start;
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
        
        .stats-badge {
            font-size: 12px;
            padding: 2px 8px;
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
        
        .faculty-name {
            font-size: 13px;
        }
        
        .page-link {
            padding: 4px 10px;
            font-size: 12px;
            min-width: 30px;
        }
        
        .stats-badge {
            font-size: 11px;
            padding: 1px 6px;
        }
        
        .stats-badge .stat-number {
            font-size: 13px;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>