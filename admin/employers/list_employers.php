<?php
// admin/employers/list_employers.php - List all employers

// Define page title
$pageTitle = 'Employers';
$pageSubtitle = 'Manage all employer companies in the system';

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
$search   = isset($_GET['search'])   ? trim($_GET['search'])   : '';
$industry = isset($_GET['industry']) ? trim($_GET['industry']) : '';
$status   = isset($_GET['status'])   ? trim($_GET['status'])   : '';
$verification = isset($_GET['verification']) ? trim($_GET['verification']) : '';
$sort     = isset($_GET['sort'])     ? trim($_GET['sort'])     : 'company_name';
$order    = isset($_GET['order']) && $_GET['order'] === 'desc' ? 'DESC' : 'ASC';
$page     = isset($_GET['page'])     ? (int)$_GET['page']      : 1;

$perPage = 20;
$offset  = ($page - 1) * $perPage;

// Build query conditions
// NOTE: employers table has no is_deleted column — soft delete lives on users.
$whereConditions = ["1=1"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(e.company_name LIKE ? OR e.contact_name LIKE ? OR e.contact_email LIKE ? OR e.industry LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($industry)) {
    $whereConditions[] = "e.industry = ?";
    $params[] = $industry;
}

if (!empty($status)) {
    $whereConditions[] = "u.status = ?";
    $params[] = $status;
}
if (in_array($verification, ['unverified', 'pending', 'verified', 'rejected'], true)) {
    $whereConditions[] = 'e.profile_verification_status = ?';
    $params[] = $verification;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM employers e
             JOIN users u ON e.user_id = u.user_id
             $whereClause";
$totalEmployers = dbFetchValue($countSql, $params) ?: 0;
$totalPages = ceil($totalEmployers / $perPage);

// Get industries for filter dropdown
$industries = dbFetchAll(
    "SELECT DISTINCT industry FROM employers WHERE industry IS NOT NULL AND industry != '' ORDER BY industry"
);

// Get status options
$statusOptions = [
    'active'   => 'Active',
    'disabled' => 'Disabled'
];

// Get employers
$sql = "SELECT e.*, u.email, u.status as user_status, u.force_password_change, u.created_at as user_created,
               (SELECT COUNT(*) FROM internships i WHERE i.employer_id = e.employer_id AND i.is_deleted = 0) as internship_count,
               (SELECT COUNT(*) FROM evaluations ev WHERE ev.employer_id = e.employer_id) as evaluation_count
        FROM employers e
        JOIN users u ON e.user_id = u.user_id
        $whereClause
        ORDER BY $sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$employers = dbFetchAll($sql, $params);

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- EMPLOYERS LIST -->
<!-- ============================================ -->

<div class="employers-list-page">

    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php" class="btn btn-primary">
            <span class="btn-icon"></span> Add Employer
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/employers/bulk_upload.php" class="btn btn-secondary">
            Bulk Upload Employers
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
                           placeholder="Search by company, contact, email, or industry..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <div class="filter-wrapper">
                    <select name="industry" class="form-control" onchange="this.form.submit()">
                        <option value="">All Industries</option>
                        <?php foreach ($industries as $ind): ?>
                            <option value="<?php echo htmlspecialchars($ind['industry']); ?>"
                                    <?php echo ($industry === $ind['industry']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ind['industry']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-wrapper">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?php echo $value; ?>"
                                    <?php echo ($status === $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-wrapper">
                    <select name="verification" class="form-control" onchange="this.form.submit()">
                        <option value="">All profile verification</option>
                        <?php foreach (['unverified' => 'Not verified', 'pending' => 'Awaiting review', 'verified' => 'Verified', 'rejected' => 'Changes requested'] as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo $verification === $value ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($industry) || !empty($status) || !empty($verification)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalEmployers > 0): ?>
            <p>Showing <strong><?php echo $totalEmployers; ?></strong> employers</p>
        <?php else: ?>
            <p>No employers found.</p>
        <?php endif; ?>
    </div>

    <!-- Employers Table -->
    <?php if (!empty($employers)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'company_name', 'order' => ($sort === 'company_name' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Company
                                <?php if ($sort === 'company_name'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Industry</th>
                        <th>Contact</th>
                        <th>Internships</th>
                        <th>Status</th>
                        <th>Profile verification</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employers as $employer): ?>
                        <tr>
                            <td>
                                <div class="company-info">
                                    <span class="company-name"><?php echo htmlspecialchars($employer['company_name']); ?></span>
                                    <?php if ($employer['consent_listed']): ?>
                                        <span class="badge badge-success">Listed</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="industry-badge"><?php echo htmlspecialchars($employer['industry']); ?></span>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <div class="contact-name"><?php echo htmlspecialchars($employer['contact_name']); ?></div>
                                    <div class="contact-email">
                                        <a href="mailto:<?php echo htmlspecialchars($employer['contact_email']); ?>">
                                            <?php echo htmlspecialchars($employer['contact_email']); ?>
                                        </a>
                                    </div>
                                    <div class="contact-phone"><?php echo htmlspecialchars($employer['contact_phone']); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="stats-badge">
                                    <span class="stat-number"><?php echo $employer['internship_count']; ?></span>
                                    <span class="stat-label">internships</span>
                                </div>
                                <?php if ($employer['evaluation_count'] > 0): ?>
                                    <div class="stats-badge small">
                                        <span class="stat-number"><?php echo $employer['evaluation_count']; ?></span>
                                        <span class="stat-label">evaluations</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $employer['user_status']; ?>">
                                    <?php echo ucfirst($employer['user_status']); ?>
                                </span>
                                <?php if ($employer['force_password_change']): ?>
                                    <span class="status-badge warning">Pending PW Change</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $profileStatus = $employer['profile_verification_status'] ?? 'unverified'; ?>
                                <span class="status-badge <?php echo htmlspecialchars($profileStatus); ?>">
                                    <?php echo htmlspecialchars(ucfirst($profileStatus)); ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$employer['user_id']; ?>"
                                       class="action-icon" title="View employer" aria-label="View employer">
                                        <span class="btn-icon" aria-hidden="true"><?php echo navIcon('eye'); ?></span>
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/admin/employers/edit_employer.php?id=<?php echo $employer['employer_id']; ?>"
                                       class="action-icon" title="Edit employer" aria-label="Edit employer">
                                        <span class="btn-icon" aria-hidden="true"><?php echo navIcon('edit'); ?></span>
                                    </a>
                                    <?php if ($employer['user_status'] === 'active'): ?>
                                        <button onclick="toggleStatus(<?php echo $employer['user_id']; ?>, 'disabled', '<?php echo htmlspecialchars($employer['company_name']); ?>')"
                                                class="action-icon" title="Disable employer" aria-label="Disable employer">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('pause'); ?></span>
                                        </button>
                                    <?php else: ?>
                                        <button onclick="toggleStatus(<?php echo $employer['user_id']; ?>, 'active', '<?php echo htmlspecialchars($employer['company_name']); ?>')"
                                                class="action-icon" title="Enable employer" aria-label="Enable employer">
                                            <span class="btn-icon" aria-hidden="true"><?php echo navIcon('play'); ?></span>
                                        </button>
                                    <?php endif; ?>
                                    <button onclick="deleteEmployer(<?php echo (int)$employer['user_id']; ?>, <?php echo json_encode($employer['company_name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>)"
                                            class="action-icon" title="Delete employer" aria-label="Delete employer">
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
            <div class="empty-icon"></div>
            <h3>No Employers Found</h3>
            <p>There are currently no employers registered in the system.</p>
            <a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php" class="btn btn-primary">
                Add Your First Employer
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .employers-list-page { max-width: 1200px; margin: 0 auto; }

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

    .company-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .company-name { font-weight: 600; color: var(--primary-text); }

    .badge {
        display: inline-block; padding: 2px 8px;
        border-radius: 50px; font-size: 10px; font-weight: 600;
    }
    .badge-success { background: #EDF7F3; color: #2D6B56; }

    .industry-badge {
        display: inline-block; padding: 3px 10px;
        border-radius: 50px; font-size: 12px;
        background: var(--page-bg); color: var(--secondary-text);
        border: 1px solid var(--border-color);
    }

    .contact-info { display: flex; flex-direction: column; gap: 2px; }
    .contact-name { font-weight: 500; color: var(--primary-text); }
    .contact-email a { color: var(--accent-color); text-decoration: none; font-size: 13px; }
    .contact-email a:hover { text-decoration: underline; }
    .contact-phone { font-size: 13px; color: var(--secondary-text); }

    .stats-badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 2px 8px; background: var(--page-bg);
        border-radius: 4px; font-size: 12px; margin-right: 4px;
    }
    .stats-badge.small { font-size: 11px; padding: 1px 6px; }
    .stats-badge .stat-number { font-weight: 700; color: var(--primary-text); }
    .stats-badge .stat-label  { color: var(--secondary-text); }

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
    .action-icon .btn-icon svg { width: 16px; height: 16px; display: block; }
    table tbody td:last-child { min-width: 150px; width: 150px; }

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
        .company-name { font-size: 13px; }
        .industry-badge { font-size: 10px; padding: 2px 6px; }
        .status-badge { font-size: 10px; padding: 2px 6px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function toggleStatus(userId, newStatus, companyName) {
    var action = newStatus === 'active' ? 'enable' : 'disable';
    if (!confirm('Are you sure you want to ' + action + ' "' + companyName + '"?')) return;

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

function deleteEmployer(userId, companyName) {
    if (!confirm('Are you sure you want to permanently delete "' + companyName + '" and its associated data? This action cannot be undone.')) return;

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/employers/ajax_delete_employer.php', true);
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
    xhr.send('user_id=' + userId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>