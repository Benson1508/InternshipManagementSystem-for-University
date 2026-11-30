<?php
// admin/opportunities/list_opportunities.php - List all internship opportunities

// Define page title
$pageTitle = 'Opportunities';
$pageSubtitle = 'Manage all internship opportunities posted to students';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Get filter parameters
$status       = isset($_GET['status'])        ? trim($_GET['status'])        : '';
$search       = isset($_GET['search'])        ? trim($_GET['search'])        : '';
$employer     = isset($_GET['employer'])      ? (int)$_GET['employer']       : null;
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$sort         = isset($_GET['sort'])          ? trim($_GET['sort'])          : 'created_at';
$order        = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'ASC' : 'DESC';
$page         = isset($_GET['page'])          ? (int)$_GET['page']           : 1;

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// Build query conditions
// NOTE: internship_opportunities table has no is_deleted column.
$whereConditions = ["1=1"];
$params = [];

if (!empty($status)) {
    $whereConditions[] = "o.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(o.title LIKE ? OR e.company_name LIKE ? OR e.contact_name LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($employer)) {
    $whereConditions[] = "o.employer_id = ?";
    $params[] = $employer;
}

if (!empty($academicYear)) {
    $whereConditions[] = "o.academic_year = ?";
    $params[] = $academicYear;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM internship_opportunities o
             JOIN employers e ON o.employer_id = e.employer_id
             $whereClause";
$totalOpportunities = dbFetchValue($countSql, $params) ?: 0;
$totalPages = ceil($totalOpportunities / $perPage);

// Get opportunities
$sql = "SELECT o.*,
            e.company_name,
            e.contact_name as employer_contact,
            e.contact_email as employer_email,
            u.email as posted_by_email,
            (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) as assigned_count
        FROM internship_opportunities o
        JOIN employers e ON o.employer_id = e.employer_id
        JOIN users u ON o.posted_by = u.user_id
        $whereClause
        ORDER BY $sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$opportunities = dbFetchAll($sql, $params);

// Get employers for filter dropdown
$employers = dbFetchAll(
    "SELECT employer_id, company_name FROM employers ORDER BY company_name"
);

// Get academic years for filter
$academicYears = dbFetchAll(
    "SELECT DISTINCT academic_year FROM internship_opportunities ORDER BY academic_year DESC"
);

// Get status counts
$statusCounts = [
    'open'   => dbCount('internship_opportunities', 'status = "open"'),
    'closed' => dbCount('internship_opportunities', 'status = "closed"')
];

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- OPPORTUNITIES LIST -->
<!-- ============================================ -->

<div class="opportunities-list-page">

    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/opportunities/add_opportunity.php" class="btn btn-primary">
            <span class="btn-icon"></span> Post Opportunity
        </a>
    </div>

    <!-- Status Filter Tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo array_sum($statusCounts); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'open', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'open' ? 'active' : ''; ?>">
             Open
            <span class="tab-count open"><?php echo $statusCounts['open']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'closed', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'closed' ? 'active' : ''; ?>">
             Closed
            <span class="tab-count closed"><?php echo $statusCounts['closed']; ?></span>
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
                           placeholder="Search by title or company..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <div class="filter-wrapper">
                    <select name="employer" class="form-control" onchange="this.form.submit()">
                        <option value="">All Employers</option>
                        <?php foreach ($employers as $emp): ?>
                            <option value="<?php echo $emp['employer_id']; ?>"
                                    <?php echo ($employer == $emp['employer_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($emp['company_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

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
                    <?php if (!empty($search) || !empty($employer) || !empty($status) || !empty($academicYear)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/opportunities/list_opportunities.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalOpportunities > 0): ?>
            <p>Showing <strong><?php echo $totalOpportunities; ?></strong> opportunities</p>
        <?php else: ?>
            <p>No opportunities found.</p>
        <?php endif; ?>
    </div>

    <!-- Opportunities Table -->
    <?php if (!empty($opportunities)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'title', 'order' => ($sort === 'title' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Title
                                <?php if ($sort === 'title'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Company</th>
                        <th>Slots</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'academic_year', 'order' => ($sort === 'academic_year' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Year
                                <?php if ($sort === 'academic_year'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Status</th>
                        <th>Posted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($opportunities as $opportunity): ?>
                        <tr>
                            <td>
                                <div class="title-info">
                                    <div class="opportunity-title"><?php echo htmlspecialchars($opportunity['title']); ?></div>
                                    <div class="opportunity-description">
                                        <?php echo htmlspecialchars(truncateText($opportunity['description'], 80)); ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="company-info">
                                    <div class="company-name"><?php echo htmlspecialchars($opportunity['company_name']); ?></div>
                                    <div class="company-contact"><?php echo htmlspecialchars($opportunity['employer_contact']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="slots-info">
                                    <?php $available = $opportunity['slots_available'] - $opportunity['assigned_count']; ?>
                                    <div class="slots-available <?php echo $available > 0 ? 'has-slots' : 'no-slots'; ?>">
                                        <span class="slots-number"><?php echo $available; ?></span>
                                        <span class="slots-label">available</span>
                                    </div>
                                    <div class="slots-total">/ <?php echo $opportunity['slots_available']; ?> total</div>
                                    <div class="slots-assigned"><?php echo $opportunity['assigned_count']; ?> assigned</div>
                                </div>
                            </td>
                            <td>
                                <span class="year-badge"><?php echo htmlspecialchars($opportunity['academic_year']); ?></span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $opportunity['status']; ?>">
                                    <?php echo ucfirst($opportunity['status']); ?>
                                </span>
                                <?php if ($opportunity['status'] === 'open' && $available <= 0): ?>
                                    <span class="status-badge warning">Full</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="posted-info">
                                    <div><?php echo formatDate($opportunity['created_at'], 'd M Y'); ?></div>
                                    <div class="posted-by">by <?php echo htmlspecialchars($opportunity['posted_by_email']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/opportunities/view_opportunity.php?id=<?php echo $opportunity['opportunity_id']; ?>"
                                       class="btn btn-sm btn-secondary" title="View">
                                        
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/opportunities/edit_opportunity.php?id=<?php echo $opportunity['opportunity_id']; ?>"
                                       class="btn btn-sm btn-primary" title="Edit">
                                        
                                    </a>
                                    <?php if ($opportunity['status'] === 'open'): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/opportunities/toggle_status.php?id=<?php echo $opportunity['opportunity_id']; ?>&status=closed"
                                           class="btn btn-sm btn-warning" title="Close">
                                            
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/opportunities/toggle_status.php?id=<?php echo $opportunity['opportunity_id']; ?>&status=open"
                                           class="btn btn-sm btn-success" title="Open">
                                            
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/internships/assign_internship.php?opportunity_id=<?php echo $opportunity['opportunity_id']; ?>"
                                       class="btn btn-sm btn-success" title="Assign from this">
                                        
                                    </a>
                                    <button onclick="deleteOpportunity(<?php echo $opportunity['opportunity_id']; ?>, '<?php echo htmlspecialchars($opportunity['title']); ?>')"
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
        <!-- Empty State -->
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Opportunities Found</h3>
            <p>There are currently no internship opportunities posted.</p>
            <a href="<?php echo BASE_URL; ?>/admin/opportunities/add_opportunity.php" class="btn btn-primary">
                Post Your First Opportunity
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .opportunities-list-page { max-width: 1200px; margin: 0 auto; }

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
    .tab-count.open   { background: #EDF7F3; color: #2D6B56; }
    .tab-count.closed { background: #FDF0ED; color: #8A4A3A; }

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

    .title-info { display: flex; flex-direction: column; gap: 2px; }
    .opportunity-title { font-weight: 600; color: var(--primary-text); }
    .opportunity-description { font-size: 12px; color: var(--secondary-text); }

    .company-info { display: flex; flex-direction: column; gap: 1px; }
    .company-name { font-weight: 500; color: var(--primary-text); }
    .company-contact { font-size: 12px; color: var(--secondary-text); }

    .slots-info { display: flex; flex-direction: column; gap: 1px; align-items: flex-start; }
    .slots-available {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 2px 10px; border-radius: 4px; font-size: 13px;
    }
    .slots-available.has-slots { background: #EDF7F3; color: #2D6B56; }
    .slots-available.no-slots  { background: #FDF0ED; color: #8A4A3A; }
    .slots-number { font-weight: 700; font-size: 15px; }
    .slots-label  { font-size: 11px; }
    .slots-total    { font-size: 11px; color: var(--secondary-text); }
    .slots-assigned { font-size: 11px; color: var(--secondary-text); }

    .year-badge {
        display: inline-block; padding: 2px 10px; border-radius: 4px;
        background: var(--page-bg); color: var(--secondary-text);
        font-size: 12px; border: 1px solid var(--border-color);
    }

    .status-badge {
        display: inline-block; padding: 4px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.open    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.closed  { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.warning { background: #FDF7EB; color: #8A6D2A; }

    .posted-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .posted-by { font-size: 11px; color: var(--secondary-text); }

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
        .slots-info { align-items: center; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }
    @media (max-width: 480px) {
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
        .opportunity-title { font-size: 13px; }
        .status-badge { font-size: 10px; padding: 2px 8px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function deleteOpportunity(opportunityId, title) {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', '<?php echo BASE_URL; ?>/admin/opportunities/ajax_check_opportunity.php?id=' + opportunityId, true);
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var response = JSON.parse(xhr.responseText);
                if (response.has_assignments) {
                    alert('This opportunity has ' + response.assigned_count + ' assigned internships. You cannot delete it until all assignments are removed.');
                    return;
                }

                if (confirm('Are you sure you want to delete "' + title + '"? This action cannot be undone.')) {
                    var deleteXhr = new XMLHttpRequest();
                    deleteXhr.open('POST', '<?php echo BASE_URL; ?>/admin/opportunities/ajax_delete_opportunity.php', true);
                    deleteXhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                    deleteXhr.onload = function() {
                        if (deleteXhr.status === 200) {
                            try {
                                var result = JSON.parse(deleteXhr.responseText);
                                if (result.success) { location.reload(); }
                                else { alert('Error: ' + result.message); }
                            } catch (e) { alert('An error occurred. Please try again.'); }
                        } else { alert('Server error. Please try again.'); }
                    };
                    deleteXhr.onerror = function() { alert('Network error. Please try again.'); };
                    deleteXhr.send('opportunity_id=' + opportunityId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
                }
            } catch (e) { alert('An error occurred. Please try again.'); }
        } else { alert('Server error. Please try again.'); }
    };
    xhr.onerror = function() { alert('Network error. Please try again.'); };
    xhr.send();
}
</script>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>