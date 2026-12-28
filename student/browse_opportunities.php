<?php
// student/browse_opportunities.php - Browse internship opportunities
// Shows which opportunities the student has applied to, which ones they
// can still apply to, and enough details for them to make a choice.

$pageTitle = 'Browse Opportunities';
$pageSubtitle = 'Find and explore available internship opportunities';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// Load student
// ============================================
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, faculty_id
     FROM students
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = (int)$student['student_id'];

// ============================================
// A pending placement or started internship blocks new applications.
// ============================================
$hasActiveInternship = dbFetchOne(
    "SELECT internship_id FROM internships
     WHERE student_id = ? AND status IN ('pending','in_progress','active') AND is_deleted = 0",
    [$studentId]
);

// ============================================
// Which opportunities has the student already applied to?
// Fetched as a lookup map: opportunity_id => status
// ============================================
$appliedMap = [];
$rows = dbFetchAll(
    "SELECT opportunity_id, status FROM applications WHERE student_id = ?",
    [$studentId]
);
foreach ($rows as $r) {
    $appliedMap[(int)$r['opportunity_id']] = $r['status'];
}

// ============================================
// Filters
// ============================================
$search   = isset($_GET['search'])   ? trim($_GET['search'])   : '';
$industry = isset($_GET['industry']) ? trim($_GET['industry']) : '';
$page     = isset($_GET['page'])     ? max(1, (int)$_GET['page']) : 1;
$perPage  = 12;
$offset   = ($page - 1) * $perPage;

// Sort whitelist
$sortWhitelist = ['created_at', 'title', 'academic_year'];
$sort = isset($_GET['sort']) && in_array($_GET['sort'], $sortWhitelist, true)
    ? $_GET['sort']
    : 'created_at';
$order = (isset($_GET['order']) && strtolower($_GET['order']) === 'asc') ? 'ASC' : 'DESC';

// ============================================
// WHERE clause
// ============================================
$whereConditions = ["o.status = 'open'", "(o.application_deadline IS NULL OR o.application_deadline >= CURDATE())"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(o.title LIKE ? OR o.description LIKE ? OR e.company_name LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($industry)) {
    $whereConditions[] = "e.industry = ?";
    $params[] = $industry;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// ============================================
// Total count
// ============================================
$totalOpportunities = dbFetchValue(
    "SELECT COUNT(*) FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     $whereClause",
    $params
) ?: 0;

$totalPages = $totalOpportunities > 0 ? (int)ceil($totalOpportunities / $perPage) : 1;

// ============================================
// Fetch opportunities
// ============================================
$sql = "SELECT o.*,
            e.company_name,
            e.industry,
            e.contact_name AS employer_contact,
            e.contact_email AS employer_email,
            (SELECT COUNT(*) FROM internships i
             WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count,
            (SELECT COUNT(*) FROM applications a
             WHERE a.opportunity_id = o.opportunity_id) AS application_count
        FROM internship_opportunities o
        JOIN employers e ON o.employer_id = e.employer_id
        $whereClause
        ORDER BY o.$sort $order
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$opportunities = dbFetchAll($sql, $params);

// ============================================
// Industries filter options
// ============================================
$industries = dbFetchAll(
    "SELECT DISTINCT e.industry
     FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE o.status = 'open'
       AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
       AND e.industry IS NOT NULL AND e.industry != ''
     ORDER BY e.industry"
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="browse-opportunities-page">

    <!-- Info banner if student already has an active internship -->
    <?php if ($hasActiveInternship): ?>
        <div class="alert alert-info">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>You already have a pending or started internship.</strong>
                    <p>You can still browse opportunities, but you can't apply for new ones until your current placement is completed.</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Search and Filter -->
    <div class="search-filter-section">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <div class="search-input-wrapper">
                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Search by title, company, or description..."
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

                <div class="filter-actions">
                    <?php if (!empty($search) || !empty($industry)): ?>
                        <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="btn btn-secondary">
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

    <!-- Opportunities Grid -->
    <?php if (!empty($opportunities)): ?>
    <div class="opportunities-grid">
        <?php foreach ($opportunities as $opportunity):
            $opportunityId    = (int)$opportunity['opportunity_id'];
            $availableSlots   = (int)$opportunity['slots_available'] - (int)$opportunity['assigned_count'];
            $isFull           = $availableSlots <= 0;

            // Has the student already applied to this opportunity?
            $appliedStatus    = $appliedMap[$opportunityId] ?? null;
            $hasApplied       = $appliedStatus !== null;

            // Can they apply?
            $canApply = !$hasApplied && !$hasActiveInternship && !$isFull;
        ?>
            <div class="opportunity-card <?php echo $isFull ? 'full' : ''; ?>">

                <div class="opportunity-header">
                    <div class="opportunity-badge <?php echo $isFull ? 'full' : 'open'; ?>">
                        <?php echo $isFull ? 'Full' : 'Open'; ?>
                    </div>

                    <?php if ($hasApplied): ?>
                        <span class="applied-badge status-<?php echo htmlspecialchars($appliedStatus); ?>">
                            <?php
                            echo [
                                'submitted'    => ' Applied',
                                'under_review' => 'In Review',
                                'approved'     => ' Approved',
                                'rejected'     => ' Not Successful',
                            ][$appliedStatus] ?? 'Applied';
                            ?>
                        </span>
                    <?php else: ?>
                        <div class="opportunity-company-icon"></div>
                    <?php endif; ?>
                </div>

                <h3 class="opportunity-title"><?php echo htmlspecialchars($opportunity['title']); ?></h3>

                <div class="opportunity-company">
                    <span class="company-name"><?php echo htmlspecialchars($opportunity['company_name']); ?></span>
                    <?php if (!empty($opportunity['industry'])): ?>
                        <span class="company-industry"><?php echo htmlspecialchars($opportunity['industry']); ?></span>
                    <?php endif; ?>
                </div>

                <div class="opportunity-description">
                    <?php echo nl2br(htmlspecialchars(truncateText($opportunity['description'], 150))); ?>
                </div>

                <!-- Meta grid — now includes the extra details -->
                <div class="opportunity-meta">
                    <div class="meta-item">
                        <span class="meta-icon"></span>
                        <span class="meta-text"><?php echo htmlspecialchars($opportunity['academic_year']); ?></span>
                    </div>

                    <?php if (!empty($opportunity['start_date']) && !empty($opportunity['end_date'])): ?>
                        <div class="meta-item">
                            <span class="meta-icon"></span>
                            <span class="meta-text">
                                <?php echo formatDate($opportunity['start_date'], 'd M Y'); ?>
                                –
                                <?php echo formatDate($opportunity['end_date'], 'd M Y'); ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($opportunity['location'])): ?>
                        <div class="meta-item">
                            <span class="meta-icon"></span>
                            <span class="meta-text"><?php echo htmlspecialchars($opportunity['location']); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($opportunity['supervisor_name'])): ?>
                        <div class="meta-item">
                            <span class="meta-icon"></span>
                            <span class="meta-text"><?php echo htmlspecialchars($opportunity['supervisor_name']); ?></span>
                        </div>
                    <?php endif; ?>

                    <div class="meta-item">
                        <span class="meta-icon"></span>
                        <span class="meta-text">
                            <?php echo $availableSlots; ?> slot<?php echo $availableSlots === 1 ? '' : 's'; ?> available
                        </span>
                    </div>
                </div>

                <div class="opportunity-footer">
                    <?php if ($hasApplied): ?>
                        <a href="<?php echo BASE_URL; ?>/student/my_applications.php"
                           class="btn btn-secondary btn-sm">
                             View My Application
                        </a>
                    <?php elseif ($isFull): ?>
                        <span class="btn btn-secondary btn-sm disabled">
                            No Slots Available
                        </span>
                    <?php elseif ($hasActiveInternship): ?>
                        <span class="btn btn-secondary btn-sm disabled">
                            Already has internship
                        </span>
                    <?php else: ?>
                        <a href="<?php echo BASE_URL; ?>/student/apply_opportunity.php?id=<?php echo $opportunityId; ?>"
                           class="btn btn-primary btn-sm">
                             Apply through IMS
                        </a>
                    <?php endif; ?>

                    <?php if (!$hasActiveInternship && !empty($opportunity['application_url'])): ?>
                        <a href="<?php echo htmlspecialchars($opportunity['application_url'], ENT_QUOTES, 'UTF-8'); ?>"
                           class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer">
                            Apply on Company Site
                        </a>
                    <?php endif; ?>

                    <a href="<?php echo BASE_URL; ?>/student/view_opportunity.php?id=<?php echo $opportunityId; ?>"
                       class="btn btn-secondary btn-sm">
                        View Details
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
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
            <h3>No Opportunities Available</h3>
            <p>There are currently no open internship opportunities.</p>
            <?php if (!empty($search) || !empty($industry)): ?>
                <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="btn btn-primary">
                    Clear Filters
                </a>
            <?php else: ?>
                <p class="text-muted">Check back later for new opportunities.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<style>
    .browse-opportunities-page { max-width: 1200px; margin: 0 auto; }

    /* Alerts */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    .alert-info {
        background: #EBF2FA;
        border-left-color: var(--accent-color);
        color: #2A4A6F;
    }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content p { margin: 4px 0 0 0; }

    /* Search & filter */
    .search-filter-section {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 20px;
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
        border-radius: 6px; transition: var(--transition);
    }
    .search-btn:hover { background: var(--page-bg); color: var(--primary-text); }
    .filter-wrapper { min-width: 150px; flex: 1; }
    .filter-wrapper .form-control { height: 44px; border-radius: 8px; cursor: pointer; width: 100%; }
    .filter-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

    .results-count {
        margin-bottom: 20px; padding: 8px 0;
        color: var(--secondary-text); font-size: 14px;
    }
    .results-count strong { color: var(--primary-text); }

    /* Grid */
    .opportunities-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 24px;
        margin-bottom: 32px;
    }

    /* Card */
    .opportunity-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 24px;
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
        position: relative;
    }
    .opportunity-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 8px 32px rgba(0,0,0,0.08);
        border-color: var(--accent-color);
    }
    .opportunity-card.full { opacity: 0.7; }
    .opportunity-card.full:hover {
        transform: none; box-shadow: none;
        border-color: var(--border-color);
    }

    .opportunity-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 12px;
        gap: 8px;
        flex-wrap: wrap;
    }
    .opportunity-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 4px 12px;
        border-radius: 50px;
        text-transform: uppercase;
    }
    .opportunity-badge.open { background: #EDF7F3; color: #2D6B56; }
    .opportunity-badge.full { background: #FDF0ED; color: #8A4A3A; }

    .opportunity-company-icon { font-size: 24px; }

    /* Applied badge */
    .applied-badge {
        font-size: 11px;
        font-weight: 700;
        padding: 4px 12px;
        border-radius: 50px;
        white-space: nowrap;
    }
    .applied-badge.status-submitted    { background: #EBF2FA; color: #2A4A6F; }
    .applied-badge.status-under_review { background: #FDF7EB; color: #8A6D2A; }
    .applied-badge.status-approved     { background: #EDF7F3; color: #2D6B56; }
    .applied-badge.status-rejected     { background: #FDF0ED; color: #8A4A3A; }

    .opportunity-title {
        font-size: 18px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 8px 0;
        line-height: 1.3;
    }

    .opportunity-company {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 12px;
        flex-wrap: wrap;
    }
    .company-name { font-weight: 500; color: var(--primary-text); }
    .company-industry {
        font-size: 12px;
        color: var(--secondary-text);
        background: var(--page-bg);
        padding: 2px 10px;
        border-radius: 50px;
        border: 1px solid var(--border-color);
    }

    .opportunity-description {
        font-size: 14px;
        color: var(--secondary-text);
        line-height: 1.6;
        flex: 1;
        margin-bottom: 16px;
    }

    .opportunity-meta {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-bottom: 16px;
        padding-top: 12px;
        border-top: 1px solid var(--border-color);
    }
    .meta-item {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 13px;
        color: var(--secondary-text);
    }
    .meta-icon { font-size: 14px; flex-shrink: 0; }

    .opportunity-footer {
        display: flex;
        gap: 10px;
        padding-top: 12px;
        border-top: 1px solid var(--border-color);
        flex-wrap: wrap;
    }

    /* Buttons */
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
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 5px 14px; font-size: 13px; }
    .btn-sm.disabled { opacity: 0.6; cursor: not-allowed; }

    /* Pagination */
    .pagination-section { display: flex; justify-content: center; padding: 20px 0; }
    .pagination { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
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

    /* Empty state */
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
    .text-muted { color: var(--secondary-text); font-size: 14px; }

    /* Responsive */
    @media (max-width: 768px) {
        .filter-row { flex-direction: column; align-items: stretch; }
        .search-input-wrapper,
        .filter-wrapper,
        .filter-wrapper .form-control { width: 100%; min-width: auto; }
        .filter-actions { justify-content: flex-start; }
        .opportunities-grid { grid-template-columns: 1fr; }
        .pagination { gap: 4px; }
        .page-link { padding: 6px 12px; font-size: 13px; min-width: 34px; }
    }
    @media (max-width: 480px) {
        .opportunity-card { padding: 16px; }
        .opportunity-title { font-size: 16px; }
        .opportunity-footer { flex-direction: column; gap: 6px; }
        .opportunity-footer .btn { width: 100%; justify-content: center; }
        .page-link { padding: 4px 10px; font-size: 12px; min-width: 30px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>