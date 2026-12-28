<?php
// admin/placements/view_placement.php - View placement details
// Scoped: a faculty admin can only view placements for their own faculty.

$pageTitle = 'View Placement';
$pageSubtitle = 'Placement submission details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

$facultyScope = getFacultyScope();

$placementId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($placementId <= 0) {
    setFlash('error', 'Invalid placement ID.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
    exit;
}

// Load placement
$placement = dbFetchOne(
    "SELECT p.*,
            s.full_name as student_name,
            s.student_number,
            s.registration_number,
            s.course,
            s.email as student_email,
            s.phone as student_phone,
            f.faculty_name,
            u.email as reviewer_email
     FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     JOIN faculties f ON p.faculty_id = f.faculty_id
     LEFT JOIN users u ON p.reviewed_by = u.user_id
     WHERE p.placement_id = ?",
    [$placementId]
);

if (!$placement) {
    setFlash('error', 'Placement not found.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
    exit;
}

// ============================================
// Faculty scope guard
// ============================================
if ($facultyScope !== null && (int)$placement['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to view that placement.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
    exit;
}

// Audit log
$auditLogs = [];
if (function_exists('getAuditLogsForEntity')) {
    $auditLogs = getAuditLogsForEntity('placement', $placementId, 20, 0);
}

// File-type detection
$letterFile = $placement['acceptance_letter'] ?? '';
$fileExtension = strtolower(pathinfo($letterFile, PATHINFO_EXTENSION));
$isImage = in_array($fileExtension, ['jpg', 'jpeg', 'png'], true);
$isPdf   = $fileExtension === 'pdf';
$letterUrl = $letterFile !== ''
    ? PUBLIC_URL . '/uploads/placements/' . rawurlencode($letterFile)
    : '';

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="view-placement-page">

    <!-- Action bar -->
    <div class="action-bar">
        <a href="<?php echo BASE_URL; ?>/admin/placements/list_placements.php" class="btn btn-secondary">
            ← Back to List
        </a>

        <div class="action-bar-right">
            <?php if ($placement['status'] === 'pending'): ?>
                <a href="<?php echo BASE_URL; ?>/admin/placements/review_placement.php?id=<?php echo (int)$placement['placement_id']; ?>"
                   class="btn btn-primary">
                     Review & Approve
                </a>
            <?php endif; ?>

            <?php if ($letterUrl !== ''): ?>
                <a href="<?php echo htmlspecialchars($letterUrl); ?>"
                   target="_blank"
                   class="btn btn-success">
                     Open Acceptance Letter
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Banner -->
    <div class="status-banner status-<?php echo htmlspecialchars($placement['status']); ?>">
        <div class="banner-icon">
            <?php
            $icons = [
                'pending'  => '',
                'approved' => '',
                'rejected' => '',
            ];
            echo $icons[$placement['status']] ?? '';
            ?>
        </div>
        <div class="banner-content">
            <div class="banner-title">
                Status: <?php echo ucfirst(htmlspecialchars($placement['status'])); ?>
            </div>
            <div class="banner-subtitle">
                <?php if ($placement['status'] === 'pending'): ?>
                    This submission is awaiting review.
                <?php elseif ($placement['status'] === 'approved'): ?>
                    Approved<?php echo $placement['reviewed_at'] ? ' on ' . formatDate($placement['reviewed_at'], 'd M Y H:i') : ''; ?>
                    <?php if (!empty($placement['reviewer_email'])): ?>
                        by <?php echo htmlspecialchars($placement['reviewer_email']); ?>
                    <?php endif; ?>
                <?php else: ?>
                    Rejected<?php echo $placement['reviewed_at'] ? ' on ' . formatDate($placement['reviewed_at'], 'd M Y H:i') : ''; ?>
                    <?php if (!empty($placement['reviewer_email'])): ?>
                        by <?php echo htmlspecialchars($placement['reviewer_email']); ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Info grid -->
    <div class="info-grid">

        <!-- Student info -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">‍ Student Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Full Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['student_number']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Registration Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['registration_number'] ?? ''); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['course']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['faculty_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($placement['student_email']); ?>">
                            <?php echo htmlspecialchars($placement['student_email']); ?>
                        </a>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['student_phone'] ?? ''); ?></span>
                </div>
            </div>
        </div>

        <!-- Company info -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Host Organization</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['company_name']); ?></span>
                </div>
                <?php if (!empty($placement['company_address'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Address</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['company_address']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($placement['supervisor_name'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">Supervisor</span>
                        <span class="detail-value"><?php echo htmlspecialchars($placement['supervisor_name']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($placement['supervisor_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($placement['supervisor_email']); ?>">
                            <?php echo htmlspecialchars($placement['supervisor_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($placement['supervisor_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['supervisor_phone']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Placement period -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Placement Period</h3>
            </div>
            <div class="card-body">
                <?php if (!empty($placement['start_date']) && !empty($placement['end_date'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">Start Date</span>
                        <span class="detail-value"><?php echo formatDate($placement['start_date'], 'd M Y'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">End Date</span>
                        <span class="detail-value"><?php echo formatDate($placement['end_date'], 'd M Y'); ?></span>
                    </div>
                    <?php
                    $start = strtotime($placement['start_date']);
                    $end   = strtotime($placement['end_date']);
                    $weeks = $start && $end ? round(($end - $start) / (7 * 24 * 60 * 60), 1) : 0;
                    ?>
                    <div class="detail-row">
                        <span class="detail-label">Duration</span>
                        <span class="detail-value"><?php echo $weeks; ?> weeks</span>
                    </div>
                <?php else: ?>
                    <div class="detail-row">
                        <span class="detail-label">Period</span>
                        <span class="detail-value">Awaiting admin schedule</span>
                    </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo !empty($placement['academic_year']) ? htmlspecialchars($placement['academic_year']) : 'Pending schedule'; ?></span>
                </div>
            </div>
        </div>

        <!-- Submission info -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Submission Info</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Submitted</span>
                    <span class="detail-value"><?php echo formatDate($placement['submitted_at'], 'd M Y H:i'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Status</span>
                    <span class="detail-value">
                        <span class="status-badge <?php echo htmlspecialchars($placement['status']); ?>">
                            <?php echo ucfirst(htmlspecialchars($placement['status'])); ?>
                        </span>
                    </span>
                </div>
                <?php if (!empty($placement['reviewed_at'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Reviewed</span>
                    <span class="detail-value"><?php echo formatDate($placement['reviewed_at'], 'd M Y H:i'); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($placement['reviewer_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Reviewed By</span>
                    <span class="detail-value"><?php echo htmlspecialchars($placement['reviewer_email']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Additional notes -->
    <?php if (!empty($placement['additional_notes'])): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Additional Notes from Student</h3>
        </div>
        <div class="card-body">
            <div class="notes-box">
                <?php echo nl2br(htmlspecialchars($placement['additional_notes'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Admin remarks -->
    <?php if ($placement['status'] !== 'pending' && !empty($placement['admin_remarks'])): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <?php echo $placement['status'] === 'approved' ? '' : ''; ?>
                Admin Remarks
            </h3>
        </div>
        <div class="card-body">
            <div class="remarks-box remarks-<?php echo htmlspecialchars($placement['status']); ?>">
                <?php echo nl2br(htmlspecialchars($placement['admin_remarks'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Acceptance Letter Preview -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Acceptance Letter</h3>
            <?php if ($letterUrl !== ''): ?>
                <a href="<?php echo htmlspecialchars($letterUrl); ?>"
                   target="_blank"
                   class="btn btn-sm btn-secondary">
                     Open in New Tab
                </a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if ($letterUrl === ''): ?>
                <div class="letter-fallback">
                    <div class="fallback-icon"></div>
                    <p>No acceptance letter attached to this placement.</p>
                </div>
            <?php elseif ($isPdf): ?>
                <div class="letter-preview">
                    <iframe src="<?php echo htmlspecialchars($letterUrl); ?>"
                            class="letter-frame"
                            title="Acceptance Letter"></iframe>
                </div>
                <div class="letter-hint">
                    If the letter doesn't display,
                    <a href="<?php echo htmlspecialchars($letterUrl); ?>" target="_blank">open it in a new tab</a>.
                </div>
            <?php elseif ($isImage): ?>
                <div class="letter-preview image-preview">
                    <img src="<?php echo htmlspecialchars($letterUrl); ?>"
                         alt="Acceptance Letter"
                         class="letter-image">
                </div>
            <?php else: ?>
                <div class="letter-fallback">
                    <div class="fallback-icon"></div>
                    <p>Preview not available for this file type.</p>
                    <a href="<?php echo htmlspecialchars($letterUrl); ?>"
                       target="_blank"
                       class="btn btn-primary">
                         Download / Open
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Audit log -->
    <?php if (!empty($auditLogs)): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Activity Log</h3>
        </div>
        <div class="card-body">
            <div class="activity-list">
                <?php foreach ($auditLogs as $log): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <?php
                            $icon = '';
                            if (strpos($log['action'], 'submitted') !== false) $icon = '';
                            elseif (strpos($log['action'], 'approved') !== false) $icon = '';
                            elseif (strpos($log['action'], 'rejected') !== false) $icon = '';
                            echo $icon;
                            ?>
                        </div>
                        <div class="activity-content">
                            <div class="activity-message">
                                <strong><?php echo htmlspecialchars($log['actor_email'] ?? 'System'); ?></strong>
                                <?php echo htmlspecialchars(str_replace('_', ' ', $log['action'])); ?>
                                <?php if (!empty($log['details'])): ?>
                                    <span class="activity-detail">— <?php echo htmlspecialchars($log['details']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="activity-time"><?php echo formatDateTime($log['created_at']); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<style>
    .view-placement-page { max-width: 1000px; margin: 0 auto; }

    .action-bar {
        display: flex; justify-content: space-between; align-items: center;
        margin-bottom: 20px; gap: 12px; flex-wrap: wrap;
    }
    .action-bar-right { display: flex; gap: 8px; flex-wrap: wrap; }

    .status-banner {
        display: flex; gap: 16px; align-items: center;
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 24px; border-left: 4px solid transparent;
    }
    .status-banner.status-pending  { background: #FDF7EB; border-left-color: var(--warning); }
    .status-banner.status-approved { background: #EDF7F3; border-left-color: var(--success); }
    .status-banner.status-rejected { background: #FDF0ED; border-left-color: var(--danger); }

    .banner-icon { font-size: 32px; flex-shrink: 0; }
    .banner-title { font-size: 16px; font-weight: 700; color: var(--primary-text); }
    .banner-subtitle { font-size: 13px; color: var(--secondary-text); margin-top: 2px; }

    .info-grid {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 20px; margin-bottom: 20px;
    }

    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }

    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 14px 20px; background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        gap: 8px; flex-wrap: wrap;
    }

    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-body { padding: 16px 20px; }

    .detail-row {
        display: flex; justify-content: space-between;
        padding: 8px 0; border-bottom: 1px solid var(--border-color);
        font-size: 14px; gap: 12px;
    }
    .detail-row:last-child { border-bottom: none; }

    .detail-label { color: var(--secondary-text); font-weight: 500; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; text-align: right; word-break: break-word; }
    .detail-value a { color: var(--accent-color); text-decoration: none; }
    .detail-value a:hover { text-decoration: underline; }

    .status-badge {
        display: inline-block; padding: 3px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.approved { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected { background: #FDF0ED; color: #8A4A3A; }

    .notes-box {
        padding: 14px 16px; background: var(--page-bg);
        border-radius: 8px; border: 1px solid var(--border-color);
        font-size: 14px; line-height: 1.7; color: var(--primary-text);
    }

    .remarks-box {
        padding: 14px 16px; border-radius: 8px;
        font-size: 14px; line-height: 1.7;
    }
    .remarks-box.remarks-approved {
        background: #EDF7F3; border: 1px solid var(--success); color: #2D6B56;
    }
    .remarks-box.remarks-rejected {
        background: #FDF0ED; border: 1px solid var(--danger); color: #8A4A3A;
    }

    .letter-preview {
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        overflow: hidden;
    }
    .letter-frame {
        width: 100%; height: 600px; border: none;
        display: block; background: white;
    }
    .image-preview { padding: 12px; text-align: center; }
    .letter-image { max-width: 100%; max-height: 600px; height: auto; border-radius: 6px; }
    .letter-hint {
        margin-top: 8px; font-size: 13px;
        color: var(--secondary-text); text-align: center;
    }
    .letter-hint a { color: var(--accent-color); }

    .letter-fallback { text-align: center; padding: 40px 20px; }
    .fallback-icon { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
    .letter-fallback p { font-size: 14px; color: var(--secondary-text); margin-bottom: 16px; }

    .activity-list { display: flex; flex-direction: column; gap: 6px; }
    .activity-item {
        display: flex; gap: 12px; padding: 8px 10px;
        border-radius: 6px; align-items: flex-start;
    }
    .activity-item:hover { background: var(--page-bg); }
    .activity-icon { font-size: 18px; flex-shrink: 0; width: 28px; text-align: center; }
    .activity-content { flex: 1; min-width: 0; }
    .activity-message { font-size: 14px; color: var(--primary-text); word-break: break-word; }
    .activity-message strong { color: var(--accent-color); }
    .activity-detail { color: var(--secondary-text); font-size: 13px; }
    .activity-time { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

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
    .btn-success   { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; border-color: #6BA68C; }
    .btn-sm { padding: 5px 12px; font-size: 13px; }

    @media (max-width: 768px) {
        .info-grid { grid-template-columns: 1fr; gap: 16px; }
        .action-bar { flex-direction: column; align-items: stretch; }
        .action-bar .btn,
        .action-bar-right .btn { width: 100%; justify-content: center; }
        .action-bar-right { flex-direction: column; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .letter-frame { height: 400px; }
        .card-body { padding: 12px 16px; }
    }

    @media (max-width: 480px) {
        .status-banner { flex-direction: column; text-align: center; }
        .banner-icon { font-size: 28px; }
        .card-body { padding: 12px 14px; }
        .letter-frame { height: 320px; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>