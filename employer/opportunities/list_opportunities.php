<?php
// employer/opportunities/list_opportunities.php
// This employer's own posted opportunities.

$pageTitle = 'My Opportunities';
$pageSubtitle = 'Manage the internship positions you have posted';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

// ============================================
// Load this employer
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
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page   = isset($_GET['page'])   ? max(1, (int)$_GET['page']) : 1;
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$whereConditions = ["o.employer_id = ?"];
$params = [$employerId];

if (!empty($status) && in_array($status, ['open','closed'], true)) {
    $whereConditions[] = "o.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $whereConditions[] = "(o.title LIKE ? OR o.description LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Counts
// ============================================
$totalOpportunities = dbFetchValue(
    "SELECT COUNT(*) FROM internship_opportunities o $whereClause",
    $params
) ?: 0;
$totalPages = $totalOpportunities > 0 ? (int)ceil($totalOpportunities / $perPage) : 1;

$statusCounts = [
    'all'    => dbFetchValue("SELECT COUNT(*) FROM internship_opportunities WHERE employer_id = ?", [$employerId]) ?: 0,
    'open'   => dbFetchValue("SELECT COUNT(*) FROM internship_opportunities WHERE employer_id = ? AND status = 'open'", [$employerId]) ?: 0,
    'closed' => dbFetchValue("SELECT COUNT(*) FROM internship_opportunities WHERE employer_id = ? AND status = 'closed'", [$employerId]) ?: 0,
];

// ============================================
// Fetch
// ============================================
$opportunities = dbFetchAll(
    "SELECT o.*,
            (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id) AS application_count,
            (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id AND a.status = 'submitted') AS pending_count,
            (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count
     FROM internship_opportunities o
     $whereClause
     ORDER BY o.created_at DESC
     LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $offset])
);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="emp-opportunities-page">

    <!-- Page header actions -->
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/employer/opportunities/add_opportunity.php" class="btn btn-primary">
             Post New Opportunity
        </a>
    </div>

    <!-- Status tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => '', 'page' => 1])); ?>"
           class="tab <?php echo empty($status) ? 'active' : ''; ?>">
            All <span class="tab-count"><?php echo $statusCounts['all']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'open', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'open' ? 'active' : ''; ?>">
             Open <span class="tab-count open"><?php echo $statusCounts['open']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'closed', 'page' => 1])); ?>"
           class="tab <?php echo $status === 'closed' ? 'active' : ''; ?>">
             Closed <span class="tab-count closed"><?php echo $statusCounts['closed']; ?></span>
        </a>
    </div>

    <!-- Search -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="search-input-wrapper">
                <input type="text" name="search" class="form-control"
                       placeholder="Search by title or description..."
                       value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="search-btn"></button>
            </div>
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
            <div class="filter-actions">
                <?php if (!empty($search) || !empty($status)): ?>
                    <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php"
                       class="btn btn-secondary">Clear Filters</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Results count -->
    <div class="results-count">
        <?php if ($totalOpportunities > 0): ?>
            <p>Showing <strong><?php echo $totalOpportunities; ?></strong>
               opportunit<?php echo $totalOpportunities === 1 ? 'y' : 'ies'; ?></p>
        <?php else: ?>
            <p>No opportunities found.</p>
        <?php endif; ?>
    </div>

    <!-- Opportunities -->
    <?php if (!empty($opportunities)): ?>
        <div class="opp-grid">
            <?php foreach ($opportunities as $opp):
                $oppId      = (int)$opp['opportunity_id'];
                $isClosed   = ($opp['status'] === 'closed');
                $slotsLeft  = max(0, (int)$opp['slots_available'] - (int)$opp['assigned_count']);
            ?>
                <div class="opp-card <?php echo $isClosed ? 'is-closed' : ''; ?>">

                    <div class="opp-card-header">
                        <span class="opp-status <?php echo htmlspecialchars($opp['status']); ?>">
                            <?php echo $isClosed ? ' Closed' : ' Open'; ?>
                        </span>
                        <span class="opp-app-count">
                             <?php echo (int)$opp['application_count']; ?>
                            application<?php echo $opp['application_count'] == 1 ? '' : 's'; ?>
                        </span>
                    </div>

                    <h3 class="opp-title"><?php echo htmlspecialchars($opp['title']); ?></h3>

                    <div class="opp-meta">
                        <div class="opp-meta-item">
                            <span class="opp-meta-label">Academic Year</span>
                            <span class="opp-meta-value"><?php echo htmlspecialchars($opp['academic_year']); ?></span>
                        </div>
                        <?php if (!empty($opp['start_date']) && !empty($opp['end_date'])): ?>
                        <div class="opp-meta-item">
                            <span class="opp-meta-label">Period</span>
                            <span class="opp-meta-value">
                                <?php echo formatDate($opp['start_date'], 'd M Y'); ?> –
                                <?php echo formatDate($opp['end_date'], 'd M Y'); ?>
                            </span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($opp['location'])): ?>
                        <div class="opp-meta-item">
                            <span class="opp-meta-label">Location</span>
                            <span class="opp-meta-value"><?php echo htmlspecialchars($opp['location']); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="opp-meta-item">
                            <span class="opp-meta-label">Slots</span>
                            <span class="opp-meta-value">
                                <?php echo $slotsLeft; ?> of <?php echo (int)$opp['slots_available']; ?> available
                            </span>
                        </div>
                    </div>

                    <?php if ($opp['pending_count'] > 0): ?>
                        <div class="opp-pending-hint">
                            ⏳ <?php echo (int)$opp['pending_count']; ?> new application<?php echo $opp['pending_count'] == 1 ? '' : 's'; ?> awaiting review
                        </div>
                    <?php endif; ?>

                    <div class="opp-actions">
                        <a href="<?php echo BASE_URL; ?>/employer/applications.php?opportunity_id=<?php echo $oppId; ?>"
                           class="btn btn-primary btn-sm">
                             View Applications
                        </a>
                        <a href="<?php echo BASE_URL; ?>/employer/opportunities/edit_opportunity.php?id=<?php echo $oppId; ?>"
                           class="btn btn-secondary btn-sm">
                             Edit
                        </a>
                        <?php if (!$isClosed): ?>
                            <a href="<?php echo BASE_URL; ?>/employer/opportunities/edit_opportunity.php?id=<?php echo $oppId; ?>&action=close"
                               class="btn btn-secondary btn-sm"
                               onclick="return confirm('Close this opportunity? Students will no longer be able to apply.');">
                                 Close
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination-section">
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="page-link">&laquo; Previous</a>
                <?php endif; ?>
                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"
                       class="page-link <?php echo ($i === $page) ? 'active' : ''; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="page-link">Next &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Opportunities Posted Yet</h3>
            <p>Post your first internship opportunity to start receiving applications from students.</p>
            <a href="<?php echo BASE_URL; ?>/employer/opportunities/add_opportunity.php" class="btn btn-primary">
                 Post Your First Opportunity
            </a>
        </div>
    <?php endif; ?>
</div>

<style>
    .emp-opportunities-page { max-width: 1200px; margin: 0 auto; }

    .page-header-actions {
        display: flex; justify-content: flex-end; gap: 10px;
        margin-bottom: 16px; flex-wrap: wrap;
    }

    .status-tabs {
        display: flex; gap: 4px;
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 4px; margin-bottom: 16px;
        overflow-x: auto;
    }
    .tab {
        display: flex; align-items: center; gap: 8px;
        padding: 10px 20px; border-radius: 8px;
        color: var(--secondary-text); text-decoration: none;
        font-size: 14px; font-weight: 500; white-space: nowrap;
        transition: all 0.2s ease;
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
    .tab-count.closed { background: var(--page-bg); color: var(--secondary-text); }

    .search-filter-section {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 14px 18px; margin-bottom: 16px;
    }
    .filter-form { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
    .search-input-wrapper { flex: 2; position: relative; min-width: 220px; }
    .search-input-wrapper .form-control { padding-right: 44px; height: 44px; border-radius: 8px; width: 100%; }
    .search-btn {
        position: absolute; right: 4px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none; padding: 8px 12px;
        cursor: pointer; font-size: 18px; color: var(--secondary-text);
    }
    .filter-actions { display: flex; gap: 8px; }

    .results-count {
        margin-bottom: 16px; color: var(--secondary-text); font-size: 14px;
    }
    .results-count strong { color: var(--primary-text); }

    /* Cards */
    .opp-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
        gap: 20px; margin-bottom: 24px;
    }

    .opp-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 20px;
        display: flex; flex-direction: column; gap: 12px;
        transition: box-shadow 0.2s ease, transform 0.2s ease;
    }
    .opp-card:hover { box-shadow: 0 6px 20px rgba(0,0,0,0.07); transform: translateY(-2px); }
    .opp-card.is-closed { opacity: 0.72; }
    .opp-card.is-closed:hover { transform: none; }

    .opp-card-header {
        display: flex; justify-content: space-between; align-items: center;
        gap: 8px; flex-wrap: wrap;
    }
    .opp-status {
        display: inline-block; padding: 3px 12px;
        border-radius: 50px; font-size: 11.5px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
    }
    .opp-status.open   { background: #EDF7F3; color: #2D6B56; }
    .opp-status.closed { background: var(--page-bg); color: var(--secondary-text); }

    .opp-app-count { font-size: 12.5px; color: var(--secondary-text); font-weight: 500; }

    .opp-title {
        font-size: 17px; font-weight: 700;
        color: var(--primary-text); margin: 0;
        line-height: 1.35;
    }

    .opp-meta {
        display: flex; flex-direction: column; gap: 6px;
        padding: 10px 12px;
        background: var(--page-bg);
        border-radius: 8px;
    }
    .opp-meta-item { display: flex; justify-content: space-between; gap: 10px; font-size: 13px; }
    .opp-meta-label { color: var(--secondary-text); font-weight: 500; }
    .opp-meta-value { color: var(--primary-text); font-weight: 500; text-align: right; }

    .opp-pending-hint {
        font-size: 12.5px; color: #8A6D2A;
        background: #FDF7EB; padding: 8px 12px;
        border-radius: 6px; font-weight: 500;
    }

    .opp-actions {
        display: flex; gap: 8px; flex-wrap: wrap;
        margin-top: auto; padding-top: 8px;
        border-top: 1px solid var(--border-color);
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 6px 12px; font-size: 12px; }

    /* Empty */
    .empty-state {
        text-align: center; padding: 60px 20px;
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
    }
    .empty-icon { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { font-size: 22px; color: var(--primary-text); margin-bottom: 8px; }
    .empty-state p { color: var(--secondary-text); margin-bottom: 20px; }

    /* Pagination */
    .pagination-section { display: flex; justify-content: center; padding: 20px 0; }
    .pagination { display: flex; gap: 6px; flex-wrap: wrap; }
    .page-link {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 8px 16px; min-width: 40px;
        border: 1px solid var(--border-color); border-radius: 6px;
        background: var(--card-bg); color: var(--secondary-text);
        text-decoration: none; font-size: 14px; font-weight: 500;
    }
    .page-link:hover { background: var(--page-bg); border-color: var(--accent-color); color: var(--accent-color); }
    .page-link.active { background: var(--accent-color); border-color: var(--accent-color); color: white; }

    @media (max-width: 640px) {
        .opp-grid { grid-template-columns: 1fr; }
        .opp-actions { flex-direction: column; }
        .opp-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>