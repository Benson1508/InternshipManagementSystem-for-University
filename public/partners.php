<?php
// public/partners.php - Partner Companies page

// Define page title
$pageTitle = 'Partner Companies';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 12;
$offset = ($page - 1) * $perPage;

// Search/filter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$industry = isset($_GET['industry']) ? trim($_GET['industry']) : '';

// Build query conditions
$whereConditions = ["consent_listed = 1"];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(company_name LIKE ? OR contact_name LIKE ? OR industry LIKE ?)";
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($industry)) {
    $whereConditions[] = "industry = ?";
    $params[] = $industry;
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get total count for pagination
$countSql = "SELECT COUNT(*) FROM employers $whereClause";
$totalPartners = dbFetchValue($countSql, $params) ?: 0;
$totalPages = ceil($totalPartners / $perPage);

// Get partner companies
$sql = "SELECT employer_id, company_name, industry, contact_name, contact_email,
               contact_phone, website, address, company_description,
               profile_verification_status, created_at
        FROM employers 
        $whereClause
        ORDER BY company_name ASC 
        LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$partners = dbFetchAll($sql, $params);

// Get industries for filter dropdown
$industries = dbFetchAll("SELECT DISTINCT industry FROM employers WHERE consent_listed = 1 ORDER BY industry");

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- PARTNERS PAGE CONTENT -->
<!-- ============================================ -->

<div class="partners-page">
    
    <!-- Page Header -->
    <div class="page-header">
        <div>
            <h1>Partner Companies</h1>
            <p class="subtitle">Companies that provide internship opportunities to our students</p>
        </div>
        <div class="page-actions">
            <a href="<?php echo BASE_URL; ?>/public/index.php" class="btn btn-secondary">
                Back to Home
            </a>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="search-filter-section">
        <form method="GET" action="" class="search-form">
            <div class="search-row">
                <div class="search-input-wrapper">
                    <input type="text" 
                           name="search" 
                           class="form-control" 
                           placeholder="Search by company name, contact, or industry..."
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="search-btn" aria-label="Search">Search</button>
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
                
                <?php if (!empty($search) || !empty($industry)): ?>
                    <a href="<?php echo BASE_URL; ?>/public/partners.php" class="btn btn-secondary">
                        Clear Filters
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Results Count -->
    <div class="results-count">
        <?php if ($totalPartners > 0): ?>
            <p>Showing <strong><?php echo $totalPartners; ?></strong> partner companies</p>
        <?php else: ?>
            <p>No partner companies found.</p>
        <?php endif; ?>
    </div>

    <!-- Partners Grid -->
    <?php if (!empty($partners)): ?>
    <div class="partners-grid">
        <?php foreach ($partners as $partner): ?>
            <div class="partner-card">
                <div class="partner-card-header">
                    <div class="partner-icon" aria-hidden="true"><?php echo htmlspecialchars(substr($partner['company_name'], 0, 1)); ?></div>
                    <div class="partner-info">
                        <h3 class="partner-name"><?php echo htmlspecialchars($partner['company_name']); ?></h3>
                        <span class="partner-industry"><?php echo htmlspecialchars($partner['industry']); ?></span>
                        <?php if (($partner['profile_verification_status'] ?? '') === 'verified'): ?>
                            <span class="partner-verified-badge" title="Company profile verified">Verified company</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="partner-card-body">
                    <?php if (!empty($partner['company_description'])): ?>
                        <p class="partner-description"><?php echo nl2br(htmlspecialchars($partner['company_description'])); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($partner['contact_name'])): ?>
                        <div class="partner-detail">
                            <span class="detail-label">Contact:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($partner['contact_name']); ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($partner['contact_email'])): ?>
                        <div class="partner-detail">
                            <span class="detail-label">Email:</span>
                            <a href="mailto:<?php echo htmlspecialchars($partner['contact_email']); ?>" class="detail-link">
                                <?php echo htmlspecialchars($partner['contact_email']); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($partner['contact_phone'])): ?>
                        <div class="partner-detail">
                            <span class="detail-label">Phone:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($partner['contact_phone']); ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($partner['website'])): ?>
                        <div class="partner-detail">
                            <span class="detail-label">Website:</span>
                            <a href="<?php echo htmlspecialchars($partner['website']); ?>" target="_blank" rel="noopener noreferrer" class="detail-link">
                                <?php echo htmlspecialchars(str_replace(['http://', 'https://'], '', $partner['website'])); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($partner['address'])): ?>
                        <div class="partner-detail">
                            <span class="detail-label">Address:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($partner['address']); ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <div class="partner-detail partner-since">
                        <span class="detail-label">Since:</span>
                        <span class="detail-value"><?php echo formatDate($partner['created_at'], 'M Y'); ?></span>
                    </div>
                </div>
                
                <div class="partner-card-footer">
                    <?php if (isLoggedIn() && hasRole('student')): ?>
                        <a href="<?php echo BASE_URL; ?>/public/student/browse_opportunities.php?company=<?php echo urlencode($partner['company_name']); ?>" 
                           class="btn btn-primary btn-sm">
                            View Opportunities
                        </a>
                    <?php elseif (!isLoggedIn()): ?>
                        <a href="<?php echo BASE_URL; ?>/auth/login.php" class="btn btn-secondary btn-sm">
                            Login to Apply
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
                <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&industry=<?php echo urlencode($industry); ?>" 
                   class="page-link">&laquo; Previous</a>
            <?php endif; ?>
            
            <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);
            
            if ($startPage > 1): ?>
                <a href="?page=1&search=<?php echo urlencode($search); ?>&industry=<?php echo urlencode($industry); ?>" 
                   class="page-link">1</a>
                <?php if ($startPage > 2): ?>
                    <span class="page-ellipsis">...</span>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&industry=<?php echo urlencode($industry); ?>" 
                   class="page-link <?php echo ($i === $page) ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
            
            <?php if ($endPage < $totalPages): ?>
                <?php if ($endPage < $totalPages - 1): ?>
                    <span class="page-ellipsis">...</span>
                <?php endif; ?>
                <a href="?page=<?php echo $totalPages; ?>&search=<?php echo urlencode($search); ?>&industry=<?php echo urlencode($industry); ?>" 
                   class="page-link"><?php echo $totalPages; ?></a>
            <?php endif; ?>
            
            <?php if ($page < $totalPages): ?>
                <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&industry=<?php echo urlencode($industry); ?>" 
                   class="page-link">Next &raquo;</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <?php else: ?>
        <!-- No Partners Found -->
        <div class="empty-state">
            <div class="empty-icon" aria-hidden="true">No partners</div>
            <h3>No Partner Companies Found</h3>
            <p>There are currently no partner companies available.</p>
            <?php if (!empty($search) || !empty($industry)): ?>
                <a href="<?php echo BASE_URL; ?>/public/partners.php" class="btn btn-primary">Clear Filters</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<!-- ============================================ -->
<!-- PARTNERS PAGE STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       PARTNERS PAGE
       ========================================== */
    .partners-page {
        max-width: 1200px;
        margin: 0 auto;
    }

    /* Search & Filter */
    .search-filter-section {
        margin-bottom: 24px;
    }

    .search-form {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
    }

    .search-row {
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

    .filter-wrapper {
        min-width: 180px;
    }

    .filter-wrapper .form-control {
        height: 44px;
        border-radius: 8px;
        cursor: pointer;
    }

    .results-count {
        margin-bottom: 24px;
        padding: 8px 0;
        color: var(--secondary-text);
        font-size: 14px;
        border-bottom: 1px solid var(--border-color);
    }

    .results-count strong {
        color: var(--primary-text);
    }

    /* Partners Grid */
    .partners-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
        gap: 24px;
        margin-bottom: 32px;
    }

    .partner-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 24px;
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
    }

    .partner-verified-badge {
        display: inline-flex;
        margin-top: 6px;
        padding: 3px 8px;
        border-radius: 999px;
        background: #e4f4eb;
        color: #24633c;
        font-size: 11px;
        font-weight: 700;
    }

    .partner-description {
        color: var(--secondary-text);
        line-height: 1.55;
        margin: 0 0 14px;
    }

    .partner-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 8px 32px rgba(0,0,0,0.08);
        border-color: var(--accent-color);
    }

    .partner-card-header {
        display: flex;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 16px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--border-color);
    }

    .partner-icon {
        font-size: 36px;
        flex-shrink: 0;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--page-bg);
        border-radius: 10px;
    }

    .partner-info {
        flex: 1;
        min-width: 0;
    }

    .partner-name {
        font-size: 18px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 4px 0;
        line-height: 1.3;
    }

    .partner-industry {
        font-size: 13px;
        color: var(--secondary-text);
        display: inline-block;
        background: var(--page-bg);
        padding: 2px 10px;
        border-radius: 50px;
        border: 1px solid var(--border-color);
    }

    .partner-card-body {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-bottom: 16px;
    }

    .partner-detail {
        display: flex;
        align-items: baseline;
        font-size: 14px;
        line-height: 1.6;
        gap: 4px;
        flex-wrap: wrap;
    }

    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
        min-width: 65px;
    }

    .detail-value {
        color: var(--primary-text);
        word-break: break-word;
    }

    .detail-link {
        color: var(--accent-color);
        text-decoration: none;
        word-break: break-all;
    }

    .detail-link:hover {
        text-decoration: underline;
    }

    .partner-since {
        margin-top: 4px;
        padding-top: 8px;
        border-top: 1px dashed var(--border-color);
        font-size: 13px;
        color: var(--secondary-text);
    }

    .partner-card-footer {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        padding-top: 16px;
        border-top: 1px solid var(--border-color);
    }

    /* Empty State */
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

    /* Pagination */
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

    .page-link.active:hover {
        background: var(--accent-color);
        color: white;
    }

    .page-ellipsis {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 8px 4px;
        color: var(--secondary-text);
    }

    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .partners-grid {
            grid-template-columns: 1fr;
        }

        .search-row {
            flex-direction: column;
        }

        .search-input-wrapper {
            width: 100%;
        }

        .filter-wrapper {
            width: 100%;
        }

        .filter-wrapper .form-control {
            width: 100%;
        }

        .partner-card-header {
            flex-wrap: wrap;
        }

        .partner-detail {
            font-size: 13px;
        }

        .detail-label {
            min-width: 55px;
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
        .partner-card {
            padding: 16px;
        }

        .partner-icon {
            font-size: 28px;
            width: 40px;
            height: 40px;
        }

        .partner-name {
            font-size: 16px;
        }

        .partner-detail {
            font-size: 12px;
        }

        .detail-label {
            min-width: 50px;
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