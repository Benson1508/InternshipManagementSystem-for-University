<?php
// admin/audit_logs.php - View audit logs
// Restricted to MAIN ADMINS only. Faculty admins are rejected even if
// they reach the URL directly — the audit log isn't faculty-scoped, so
// there's no safe subset to show them.

$pageTitle = 'Audit Log';
$pageSubtitle = 'Every action recorded in the system';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);
define('REQUIRE_MAIN_ADMIN', true);   // <-- the actual restriction

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';

// auth_check.php already enforced REQUIRE_MAIN_ADMIN before this line,
// so any faculty admin reaching this file has already been redirected
// to admin/dashboard.php. No need for another guard.

// ============================================
// Filters
// ============================================
$search       = isset($_GET['search'])       ? trim($_GET['search'])       : '';
$action       = isset($_GET['action'])       ? trim($_GET['action'])       : '';
$entityType   = isset($_GET['entity_type'])  ? trim($_GET['entity_type'])  : '';
$actorId      = isset($_GET['actor_id'])     ? (int)$_GET['actor_id']      : 0;
$dateFrom     = isset($_GET['date_from'])    ? trim($_GET['date_from'])    : '';
$dateTo       = isset($_GET['date_to'])      ? trim($_GET['date_to'])      : '';
$page         = isset($_GET['page'])         ? max(1, (int)$_GET['page'])  : 1;

// Sort whitelist
$sortWhitelist = ['created_at', 'action', 'entity_type'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'created_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

$perPage = 50;
$offset  = ($page - 1) * $perPage;

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["1=1"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(al.details LIKE ? OR u.email LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($action)) {
    $whereConditions[] = "al.action = ?";
    $params[] = $action;
}

if (!empty($entityType)) {
    $whereConditions[] = "al.entity_type = ?";
    $params[] = $entityType;
}

if ($actorId > 0) {
    $whereConditions[] = "al.actor_id = ?";
    $params[] = $actorId;
}

if (!empty($dateFrom) && validateDate($dateFrom)) {
    $whereConditions[] = "al.created_at >= ?";
    $params[] = $dateFrom . ' 00:00:00';
}

if (!empty($dateTo) && validateDate($dateTo)) {
    $whereConditions[] = "al.created_at <= ?";
    $params[] = $dateTo . ' 23:59:59';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalLogs = dbFetchValue(
    "SELECT COUNT(*) FROM audit_logs al
     LEFT JOIN users u ON al.actor_id = u.user_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalLogs > 0 ? (int)ceil($totalLogs / $perPage) : 1;

// ============================================
// Fetch logs
// ============================================
$sql = "SELECT al.*,
            u.email as actor_email,
            u.role  as actor_role
        FROM audit_logs al
        LEFT JOIN users u ON al.actor_id = u.user_id
        $whereClause
        ORDER BY al.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$logs = dbFetchAll($sql, $params);

// ============================================
// Filter options — distinct values currently in the table
// ============================================
$distinctActions = dbFetchAll(
    "SELECT DISTINCT action FROM audit_logs ORDER BY action ASC"
);
$distinctEntityTypes = dbFetchAll(
    "SELECT DISTINCT entity_type FROM audit_logs WHERE entity_type IS NOT NULL AND entity_type <> '' ORDER BY entity_type ASC"
);

// ============================================
// Actor list for filter dropdown (recent 50)
// ============================================
$actors = dbFetchAll(
    "SELECT DISTINCT al.actor_id, u.email
     FROM audit_logs al
     LEFT JOIN users u ON al.actor_id = u.user_id
     WHERE al.actor_id IS NOT NULL
     ORDER BY u.email ASC
     LIMIT 50"
);

// ============================================
// Quick stats
// ============================================
$stats = [
    'total'    => $totalLogs,
    'today'    => dbFetchValue(
        "SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) = CURDATE()"
    ) ?: 0,
    'this_week' => dbFetchValue(
        "SELECT COUNT(*) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
    ) ?: 0,
];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="audit-logs-page">

    <!-- Page header actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/audit_logs.php"
           class="btn btn-secondary"
           title="Reset filters">
             Refresh
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/audit_logs.php?<?php echo http_build_query(array_merge($_GET, ['format' => 'csv'])); ?>"
           class="btn btn-primary"
           onclick="return exportConfirm();">
             Export CSV
        </a>
    </div>

    <!-- Quick stats -->
    <div class="stats-strip">
        <div class="stat-block">
            <div class="stat-number"><?php echo number_format($stats['total']); ?></div>
            <div class="stat-label">Total entries (filtered)</div>
        </div>
        <div class="stat-block">
            <div class="stat-number"><?php echo number_format($stats['today']); ?></div>
            <div class="stat-label">Today (unfiltered)</div>
        </div>
        <div class="stat-block">
            <div class="stat-number"><?php echo number_format($stats['this_week']); ?></div>
            <div class="stat-label">Last 7 days (unfiltered)</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <div class="search-input-wrapper">
                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Search by details or actor email..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn"></button>
                </div>

                <div class="filter-wrapper">
                    <select name="action" class="form-control" onchange="this.form.submit()">
                        <option value="">All Actions</option>
                        <?php foreach ($distinctActions as $a): ?>
                            <option value="<?php echo htmlspecialchars($a['action']); ?>"
                                    <?php echo ($action === $a['action']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(str_replace('_', ' ', $a['action'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-wrapper">
                    <select name="entity_type" class="form-control" onchange="this.form.submit()">
                        <option value="">All Entities</option>
                        <?php foreach ($distinctEntityTypes as $et): ?>
                            <option value="<?php echo htmlspecialchars($et['entity_type']); ?>"
                                    <?php echo ($entityType === $et['entity_type']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(ucfirst($et['entity_type'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="filter-row">
                <div class="filter-wrapper">
                    <select name="actor_id" class="form-control" onchange="this.form.submit()">
                        <option value="">All Actors</option>
                        <?php foreach ($actors as $actor): ?>
                            <option value="<?php echo (int)$actor['actor_id']; ?>"
                                    <?php echo ($actorId == $actor['actor_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($actor['email'] ?? 'System'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-wrapper">
                    <label class="filter-label-inline">From</label>
                    <input type="date" name="date_from" class="form-control"
                           value="<?php echo htmlspecialchars($dateFrom); ?>"
                           onchange="this.form.submit()">
                </div>

                <div class="filter-wrapper">
                    <label class="filter-label-inline">To</label>
                    <input type="date" name="date_to" class="form-control"
                           value="<?php echo htmlspecialchars($dateTo); ?>"
                           onchange="this.form.submit()">
                </div>

                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                <input type="hidden" name="order" value="<?php echo htmlspecialchars($order); ?>">

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($action) || !empty($entityType) || $actorId > 0 || !empty($dateFrom) || !empty($dateTo)): ?>
                        <a href="<?php echo BASE_URL; ?>/admin/audit_logs.php" class="btn btn-secondary">
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Results count -->
    <div class="results-count">
        <?php if ($totalLogs > 0): ?>
            <p>
                Showing
                <strong><?php echo number_format($offset + 1); ?>–<?php echo number_format(min($offset + $perPage, $totalLogs)); ?></strong>
                of <strong><?php echo number_format($totalLogs); ?></strong> entries
            </p>
        <?php else: ?>
            <p>No audit log entries found<?php echo (!empty($search) || !empty($action) || !empty($entityType) || $actorId || $dateFrom || $dateTo) ? ' for the current filters.' : '.'; ?></p>
        <?php endif; ?>
    </div>

    <!-- Logs table -->
    <?php if (!empty($logs)): ?>
    <div class="card">
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'created_at', 'order' => ($sort === 'created_at' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                When
                                <?php if ($sort === 'created_at'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Actor</th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'action', 'order' => ($sort === 'action' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Action
                                <?php if ($sort === 'action'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'entity_type', 'order' => ($sort === 'entity_type' && $order === 'ASC') ? 'desc' : 'asc', 'page' => 1])); ?>"
                               class="sort-link">
                                Entity
                                <?php if ($sort === 'entity_type'): ?>
                                    <span class="sort-icon"><?php echo $order === 'ASC' ? '▲' : '▼'; ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td>
                                <div class="when-info">
                                    <div><?php echo formatDate($log['created_at'], 'd M Y'); ?></div>
                                    <div class="when-time"><?php echo formatDate($log['created_at'], 'H:i:s'); ?></div>
                                </div>
                            </td>
                            <td>
                                <div class="actor-info">
                                    <div class="actor-email"><?php echo htmlspecialchars($log['actor_email'] ?? 'System'); ?></div>
                                    <?php if (!empty($log['actor_role'])): ?>
                                        <div class="actor-role"><?php echo ucfirst(htmlspecialchars($log['actor_role'])); ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="action-badge">
                                    <?php echo htmlspecialchars(str_replace('_', ' ', $log['action'])); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($log['entity_type'])): ?>
                                    <div class="entity-info">
                                        <span class="entity-type"><?php echo htmlspecialchars(ucfirst($log['entity_type'])); ?></span>
                                        <?php if (!empty($log['entity_id'])): ?>
                                            <span class="entity-id">#<?php echo (int)$log['entity_id']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="details-cell">
                                    <?php echo htmlspecialchars($log['details'] ?? '—'); ?>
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
            <h3>No Audit Log Entries</h3>
            <p>
                <?php if (!empty($search) || !empty($action) || !empty($entityType) || $actorId > 0 || !empty($dateFrom) || !empty($dateTo)): ?>
                    No entries match the current filters.
                <?php else: ?>
                    There is no activity recorded in the system yet.
                <?php endif; ?>
            </p>
            <?php if (!empty($search) || !empty($action) || !empty($entityType) || $actorId > 0 || !empty($dateFrom) || !empty($dateTo)): ?>
                <a href="<?php echo BASE_URL; ?>/admin/audit_logs.php" class="btn btn-primary">
                    Clear Filters
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .audit-logs-page { max-width: 1400px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    /* Stats strip */
    .stats-strip {
        display: flex; flex-wrap: wrap;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 20px;
        overflow: hidden;
    }
    .stat-block {
        flex: 1 1 0;
        min-width: 160px;
        padding: 16px 20px;
        border-right: 1px solid var(--border-color);
    }
    .stat-block:last-child { border-right: none; }
    .stat-number {
        font-size: 24px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .stat-label { font-size: 12.5px; color: var(--secondary-text); margin-top: 4px; }

    /* Search & filter */
    .search-filter-section {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 16px 20px; margin-bottom: 16px;
    }
    .filter-form { display: flex; flex-direction: column; gap: 12px; }
    .filter-row {
        display: flex; flex-wrap: wrap; gap: 12px;
        width: 100%; align-items: center;
    }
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

    .filter-wrapper { min-width: 150px; flex: 1; display: flex; align-items: center; gap: 6px; }
    .filter-wrapper .form-control { height: 44px; border-radius: 8px; cursor: pointer; width: 100%; }
    .filter-label-inline {
        font-size: 13px; color: var(--secondary-text);
        font-weight: 500; white-space: nowrap; flex-shrink: 0;
    }
    .filter-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

    /* Results count */
    .results-count {
        margin-bottom: 16px; padding: 8px 0;
        color: var(--secondary-text); font-size: 14px;
    }
    .results-count strong { color: var(--primary-text); }

    /* Table */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    table thead th {
        text-align: left; padding: 12px 14px;
        background: var(--page-bg); color: var(--secondary-text);
        font-weight: 600; font-size: 11px; text-transform: uppercase;
        letter-spacing: 0.3px; border-bottom: 2px solid var(--border-color);
        white-space: nowrap;
    }
    table tbody td {
        padding: 12px 14px; border-bottom: 1px solid var(--border-color);
        color: var(--primary-text); vertical-align: top;
    }
    table tbody tr:hover td { background: var(--page-bg); }

    .sort-link { color: var(--secondary-text); text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
    .sort-link:hover { color: var(--primary-text); }
    .sort-icon { font-size: 10px; }

    .when-info { display: flex; flex-direction: column; gap: 1px; white-space: nowrap; }
    .when-time { font-size: 11px; color: var(--secondary-text); font-family: 'Monaco', 'Courier New', monospace; }

    .actor-info { display: flex; flex-direction: column; gap: 1px; }
    .actor-email { font-weight: 500; color: var(--primary-text); word-break: break-all; }
    .actor-role  { font-size: 11px; color: var(--secondary-text); }

    .action-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 500;
        background: #EBF2FA;
        color: #2A4A6F;
        text-transform: lowercase;
        white-space: nowrap;
    }

    .entity-info { display: flex; align-items: center; gap: 6px; }
    .entity-type {
        font-size: 12px;
        color: var(--primary-text);
        text-transform: capitalize;
    }
    .entity-id {
        font-size: 11px;
        color: var(--secondary-text);
        font-family: 'Monaco', 'Courier New', monospace;
    }

    .details-cell {
        max-width: 500px;
        font-size: 12.5px;
        color: var(--secondary-text);
        line-height: 1.5;
        word-break: break-word;
    }
    .text-muted { color: var(--secondary-text); }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 18px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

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

    /* Card */
    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0; overflow: hidden; margin-bottom: 20px;
    }

    /* Responsive */
    @media (max-width: 1024px) { .table-wrapper { overflow-x: auto; } }
    @media (max-width: 768px) {
        .page-header-actions { justify-content: flex-start; }
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper { width: 100%; }
        .filter-wrapper { width: 100%; min-width: auto; }
        .filter-wrapper .form-control { width: 100%; }
        .filter-actions { justify-content: flex-start; }
        .stats-strip { flex-direction: column; }
        .stat-block { border-right: none; border-bottom: 1px solid var(--border-color); }
        .stat-block:last-child { border-bottom: none; }
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .details-cell { max-width: 240px; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }
    @media (max-width: 480px) {
        .stat-block { padding: 12px 16px; }
        .stat-number { font-size: 20px; }
        table { font-size: 11px; }
        .when-time { font-size: 10px; }
        .action-badge { font-size: 10px; padding: 2px 8px; }
        .details-cell { font-size: 11.5px; max-width: 180px; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<script>
function exportConfirm() {
    return confirm('Export the current filtered audit log to CSV?');
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>