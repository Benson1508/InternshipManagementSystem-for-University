<?php
// student/my_placements.php - View student's placement submissions

// Define page title
$pageTitle = 'My Placements';
$pageSubtitle = 'View and track your internship placement submissions';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';

// Get student details
$student = dbFetchOne(
    "SELECT s.*, f.faculty_name
     FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

// Get all placements for this student
$placements = dbFetchAll(
    "SELECT p.*, 
            u.email as reviewed_by_email
     FROM internship_placements p
     LEFT JOIN users u ON p.reviewed_by = u.user_id
     WHERE p.student_id = ?
     ORDER BY p.submitted_at DESC",
    [$student['student_id']]
);

// Count by status
$statusCounts = [
    'pending'  => 0,
    'approved' => 0,
    'rejected' => 0,
];
foreach ($placements as $p) {
    if (isset($statusCounts[$p['status']])) {
        $statusCounts[$p['status']]++;
    }
}

// Check if there is a pending submission (to show/hide the submit button)
$hasPending = $statusCounts['pending'] > 0;

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- MY PLACEMENTS -->
<!-- ============================================ -->

<div class="my-placements-page">

    <!-- Page Header Actions -->
    <div class="page-header-actions">
        <?php if (!$hasPending): ?>
            <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-primary">
                <span class="btn-icon"></span> Submit New Placement
            </a>
        <?php else: ?>
            <span class="btn btn-secondary" style="cursor:not-allowed; opacity:0.6;">
                Pending Submission in Review
            </span>
        <?php endif; ?>
    </div>

    <!-- Status Tabs -->
    <div class="status-tabs">
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => ''])); ?>"
           class="tab <?php echo empty($_GET['status']) ? 'active' : ''; ?>">
            All
            <span class="tab-count"><?php echo count($placements); ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'pending'])); ?>"
           class="tab <?php echo (isset($_GET['status']) && $_GET['status'] === 'pending') ? 'active' : ''; ?>">
            Pending
            <span class="tab-count pending"><?php echo $statusCounts['pending']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'approved'])); ?>"
           class="tab <?php echo (isset($_GET['status']) && $_GET['status'] === 'approved') ? 'active' : ''; ?>">
             Approved
            <span class="tab-count approved"><?php echo $statusCounts['approved']; ?></span>
        </a>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'rejected'])); ?>"
           class="tab <?php echo (isset($_GET['status']) && $_GET['status'] === 'rejected') ? 'active' : ''; ?>">
             Rejected
            <span class="tab-count rejected"><?php echo $statusCounts['rejected']; ?></span>
        </a>
    </div>

    <!-- Filter by status if a tab is active -->
    <?php
    $activeStatus = $_GET['status'] ?? '';
    $visiblePlacements = $placements;
    if (!empty($activeStatus)) {
        $visiblePlacements = array_values(array_filter($placements, function($p) use ($activeStatus) {
            return $p['status'] === $activeStatus;
        }));
    }
    ?>

    <!-- Placements List -->
    <?php if (!empty($visiblePlacements)): ?>
        <div class="placements-list">
            <?php foreach ($visiblePlacements as $placement): ?>
                <div class="placement-card placement-<?php echo htmlspecialchars($placement['status']); ?>">

                    <!-- Header -->
                    <div class="placement-header">
                        <div class="placement-header-left">
                            <div class="placement-icon">
                                <?php
                                $icons = [
                                    'pending'  => '',
                                    'approved' => '',
                                    'rejected' => ''
                                ];
                                echo $icons[$placement['status']] ?? '';
                                ?>
                            </div>
                            <div class="placement-title-block">
                                <h3 class="placement-company">
                                    <?php echo htmlspecialchars($placement['company_name']); ?>
                                </h3>
                                <div class="placement-meta">
                                    <?php if (!empty($placement['start_date']) && !empty($placement['end_date'])): ?>
                                        <?php if (!empty($placement['academic_year'])): ?>
                                            <span class="meta-item"><?php echo htmlspecialchars($placement['academic_year']); ?></span>
                                            <span class="meta-sep">•</span>
                                        <?php endif; ?>
                                        <span class="meta-item">
                                            <?php echo formatDate($placement['start_date'], 'd M Y'); ?>
                                            → <?php echo formatDate($placement['end_date'], 'd M Y'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="meta-item">Awaiting admin-scheduled internship dates</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="placement-header-right">
                            <span class="status-badge <?php echo htmlspecialchars($placement['status']); ?>">
                                <?php echo ucfirst($placement['status']); ?>
                            </span>
                            <div class="placement-submitted">
                                Submitted <?php echo formatDate($placement['submitted_at'], 'd M Y H:i'); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="placement-body">
                        <div class="placement-details">
                            <?php if (!empty($placement['supervisor_name'])): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Supervisor</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($placement['supervisor_name']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($placement['supervisor_email'])): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Supervisor Email</span>
                                    <span class="detail-value">
                                        <a href="mailto:<?php echo htmlspecialchars($placement['supervisor_email']); ?>">
                                            <?php echo htmlspecialchars($placement['supervisor_email']); ?>
                                        </a>
                                    </span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($placement['supervisor_phone'])): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Supervisor Phone</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($placement['supervisor_phone']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($placement['company_address'])): ?>
                                <div class="detail-item">
                                    <span class="detail-label">Address</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($placement['company_address']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($placement['additional_notes'])): ?>
                                <div class="detail-item full-width">
                                    <span class="detail-label">Notes</span>
                                    <span class="detail-value"><?php echo nl2br(htmlspecialchars($placement['additional_notes'])); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Admin Remarks (only for reviewed placements) -->
                        <?php if ($placement['status'] !== 'pending' && !empty($placement['admin_remarks'])): ?>
                            <div class="admin-remarks <?php echo $placement['status'] === 'approved' ? 'approved' : 'rejected'; ?>">
                                <div class="remarks-icon">
                                    <?php echo $placement['status'] === 'approved' ? '' : ''; ?>
                                </div>
                                <div class="remarks-content">
                                    <strong>
                                        <?php echo $placement['status'] === 'approved' ? 'Approved' : 'Rejected'; ?>
                                        by the Internship Office
                                    </strong>
                                    <p><?php echo nl2br(htmlspecialchars($placement['admin_remarks'])); ?></p>
                                    <?php if (!empty($placement['reviewed_by_email']) && !empty($placement['reviewed_at'])): ?>
                                        <div class="remarks-meta">
                                            Reviewed by <?php echo htmlspecialchars($placement['reviewed_by_email']); ?>
                                            on <?php echo formatDate($placement['reviewed_at'], 'd M Y H:i'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Pending message -->
                        <?php if ($placement['status'] === 'pending'): ?>
                            <div class="admin-remarks pending-info">
                                <div class="remarks-content">
                                    <strong>Awaiting Review</strong>
                                    <p>Your placement is pending review by the internship office and your faculty administrator.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Footer (actions) -->
                    <div class="placement-footer">
                        <a href="<?php echo BASE_URL; ?>/public/uploads/placements/<?php echo htmlspecialchars($placement['acceptance_letter']); ?>"
                           target="_blank" class="btn btn-sm btn-secondary">
                             View Acceptance Letter
                        </a>

                        <?php if ($placement['status'] === 'rejected'): ?>
                            <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-sm btn-primary">
                                 Resubmit Placement
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>

        <!-- Empty State -->
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>
                <?php if (!empty($activeStatus)): ?>
                    No <?php echo htmlspecialchars($activeStatus); ?> placements
                <?php else: ?>
                    No Placements Submitted Yet
                <?php endif; ?>
            </h3>
            <p>
                <?php if (!empty($activeStatus)): ?>
                    You have no placements with this status.
                <?php else: ?>
                    Submit your first internship placement to get started.
                    You'll need the acceptance letter from your host organization.
                <?php endif; ?>
            </p>
            <?php if (!$hasPending): ?>
                <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-primary">
                     Submit Your First Placement
                </a>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .my-placements-page { max-width: 1000px; margin: 0 auto; }

    .page-header-actions {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 16px;
        flex-wrap: wrap;
        gap: 10px;
    }

    /* Status Tabs */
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

    .tab:hover { background: var(--page-bg); color: var(--primary-text); }
    .tab.active { background: var(--accent-color); color: white; }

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

    .tab.active .tab-count { background: rgba(255,255,255,0.2); color: white; }
    .tab-count.pending  { background: #FDF7EB; color: #8A6D2A; }
    .tab-count.approved { background: #EDF7F3; color: #2D6B56; }
    .tab-count.rejected { background: #FDF0ED; color: #8A4A3A; }

    /* Placements List */
    .placements-list {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .placement-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        transition: all 0.3s ease;
    }

    .placement-card:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    }

    .placement-card.placement-pending  { border-left: 4px solid var(--warning); }
    .placement-card.placement-approved { border-left: 4px solid var(--success); }
    .placement-card.placement-rejected { border-left: 4px solid var(--danger); }

    /* Header */
    .placement-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        padding: 18px 24px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        gap: 16px;
        flex-wrap: wrap;
    }

    .placement-header-left {
        display: flex;
        gap: 14px;
        align-items: center;
        flex: 1;
        min-width: 0;
    }

    .placement-icon {
        font-size: 32px;
        flex-shrink: 0;
        width: 48px;
        height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--card-bg);
        border-radius: 10px;
        border: 1px solid var(--border-color);
    }

    .placement-title-block { min-width: 0; }

    .placement-company {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }

    .placement-meta {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 13px;
        color: var(--secondary-text);
    }

    .meta-sep { color: var(--border-color); }

    .placement-header-right {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 6px;
        flex-shrink: 0;
    }

    .placement-submitted {
        font-size: 12px;
        color: var(--secondary-text);
    }

    /* Status Badge */
    .status-badge {
        display: inline-block;
        padding: 4px 14px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.approved { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected { background: #FDF0ED; color: #8A4A3A; }

    /* Body */
    .placement-body {
        padding: 20px 24px;
    }

    .placement-details {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px 24px;
    }

    .detail-item {
        display: flex;
        justify-content: space-between;
        padding: 6px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
        gap: 8px;
    }

    .detail-item:last-child { border-bottom: none; }

    .detail-item.full-width {
        grid-column: 1 / -1;
        flex-direction: column;
        gap: 4px;
        align-items: flex-start;
    }

    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
        flex-shrink: 0;
    }

    .detail-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
    }

    .detail-item.full-width .detail-value {
        text-align: left;
        width: 100%;
    }

    .detail-value a {
        color: var(--accent-color);
        text-decoration: none;
    }

    .detail-value a:hover { text-decoration: underline; }

    /* Admin Remarks */
    .admin-remarks {
        display: flex;
        gap: 12px;
        align-items: flex-start;
        margin-top: 16px;
        padding: 14px 18px;
        border-radius: 8px;
        font-size: 14px;
    }

    .admin-remarks.approved {
        background: #EDF7F3;
        border: 1px solid var(--success);
        color: #2D6B56;
    }

    .admin-remarks.rejected {
        background: #FDF0ED;
        border: 1px solid var(--danger);
        color: #8A4A3A;
    }

    .admin-remarks.pending-info {
        background: #FDF7EB;
        border: 1px solid var(--warning);
        color: #8A6D2A;
    }

    .remarks-icon {
        font-size: 20px;
        flex-shrink: 0;
        margin-top: 2px;
    }

    .remarks-content { flex: 1; min-width: 0; }

    .remarks-content strong {
        display: block;
        font-size: 14px;
        font-weight: 700;
        margin-bottom: 4px;
    }

    .remarks-content p {
        margin: 0;
        line-height: 1.5;
        font-size: 14px;
    }

    .remarks-meta {
        margin-top: 8px;
        font-size: 12px;
        opacity: 0.75;
    }

    /* Footer */
    .placement-footer {
        display: flex;
        gap: 8px;
        padding: 14px 24px;
        background: var(--page-bg);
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

    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--card-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 6px 14px; font-size: 13px; }
    .btn-icon { font-size: 14px; }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 60px 20px;
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
    }

    .empty-icon { font-size: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { font-size: 22px; color: var(--primary-text); margin-bottom: 8px; }
    .empty-state p { color: var(--secondary-text); margin-bottom: 20px; font-size: 14px; }

    /* Responsive */
    @media (max-width: 768px) {
        .placement-header { flex-direction: column; }
        .placement-header-right { align-items: flex-start; }
        .placement-details { grid-template-columns: 1fr; }
        .detail-item { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .status-tabs { flex-wrap: nowrap; overflow-x: auto; }
        .tab { padding: 8px 14px; font-size: 12px; }
        .placement-body { padding: 16px; }
        .placement-header { padding: 14px 16px; }
        .placement-footer { padding: 12px 16px; }
    }

    @media (max-width: 480px) {
        .placement-company { font-size: 16px; }
        .placement-icon { font-size: 24px; width: 40px; height: 40px; }
        .btn-sm { font-size: 12px; padding: 5px 10px; }
        .empty-icon { font-size: 48px; }
        .empty-state h3 { font-size: 18px; }
    }
</style>

<?php
require_once dirname(__DIR__) . '/includes/footer.php';
?>