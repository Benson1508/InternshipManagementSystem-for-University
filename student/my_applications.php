<?php
// student/my_applications.php - View and track applications
// Shows all applications this student has submitted, with status,
// rejection reasons, and download/share actions for approved acceptance letters.

$pageTitle = 'My Applications';
$pageSubtitle = 'Track the status of every internship you have applied for';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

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

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'share_acceptance_letter'
) {
    if (!validateCsrf()) {
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
    $recipientScope = $_POST['recipient_scope'] ?? '';
    if (!$applicationId || !in_array($recipientScope, ['faculty', 'main'], true)) {
        setFlash('error', 'Select a valid approved application and administrator type.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    $sharedApplication = dbFetchOne(
        "SELECT a.application_id, a.status, a.acceptance_letter_path,
                o.title AS opportunity_title, e.company_name
         FROM applications a
         JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
         JOIN employers e ON e.employer_id = o.employer_id
         WHERE a.application_id = ? AND a.student_id = ?",
        [(int)$applicationId, $studentId]
    );
    if (!$sharedApplication || $sharedApplication['status'] !== 'approved') {
        setFlash('error', 'Only your approved applications can be shared.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    $expectedLetterPath = (int)$applicationId . '/acceptance_letter.pdf';
    if ($sharedApplication['acceptance_letter_path'] !== $expectedLetterPath) {
        $letterResult = generateAcceptanceLetter((int)$applicationId);
        if (empty($letterResult['success'])) {
            setFlash('error', 'The acceptance letter is not ready to share. Please try again or contact an administrator.');
            redirect(BASE_URL . '/student/my_applications.php');
            exit;
        }
    }

    $letterFilePath = APPLICATION_UPLOAD_PATH . DIRECTORY_SEPARATOR
        . (int)$applicationId . DIRECTORY_SEPARATOR . 'acceptance_letter.pdf';
    if (!is_file($letterFilePath) || !is_readable($letterFilePath)) {
        setFlash('error', 'The acceptance letter could not be found. Please contact an administrator.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    if ($recipientScope === 'faculty') {
        $recipients = dbFetchAll(
            "SELECT user_id FROM users
             WHERE role = 'admin' AND admin_scope = 'faculty'
               AND faculty_id = ? AND status = 'active' AND is_deleted = 0",
            [(int)$student['faculty_id']]
        );
        $recipientDescription = 'faculty administrators';
    } else {
        $recipients = dbFetchAll(
            "SELECT user_id FROM users
             WHERE role = 'admin' AND admin_scope = 'main'
               AND status = 'active' AND is_deleted = 0"
        );
        $recipientDescription = 'system administrators';
    }

    if (!$recipients) {
        setFlash('error', 'No active ' . $recipientDescription . ' are available to receive the acceptance letter.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    $adminLetterUrl = BASE_URL . '/admin/view_acceptance_letter.php?id=' . (int)$applicationId;
    $notificationMessage = $student['full_name'] . ' shared an acceptance letter for '
        . $sharedApplication['opportunity_title'] . ' at ' . $sharedApplication['company_name'] . '.';
    try {
        db()->beginTransaction();
        foreach ($recipients as $recipient) {
            createNotification((int)$recipient['user_id'], $notificationMessage, $adminLetterUrl);
        }
        db()->commit();
    } catch (Throwable $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('Acceptance letter sharing failed for application #' . (int)$applicationId . ': ' . $exception->getMessage());
        setFlash('error', 'The acceptance letter could not be shared. Please try again.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }

    setFlash('success', 'Acceptance letter shared with the ' . $recipientDescription . '.');
    redirect(BASE_URL . '/student/my_applications.php');
    exit;
}

// ============================================
// Fetch applications
// ============================================
$applications = dbFetchAll(
    "SELECT a.application_id, a.status, a.cover_note, a.rejection_reason,
            a.acceptance_letter_path, a.submitted_at, a.reviewed_at,
            o.opportunity_id, o.title AS opportunity_title, o.academic_year,
            o.start_date AS opp_start_date, o.end_date AS opp_end_date,
            o.location AS opp_location,
            e.employer_id, e.company_name, e.industry,
            u.email AS reviewer_email,
            (SELECT COUNT(*) FROM application_documents d
             WHERE d.application_id = a.application_id) AS document_count
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     LEFT JOIN users u               ON a.reviewed_by    = u.user_id
     WHERE a.student_id = ?
     ORDER BY a.submitted_at DESC",
    [$studentId]
);

// ============================================
// Counts for the summary strip
// ============================================
$counts = [
    'total'       => count($applications),
    'submitted'   => 0,
    'under_review'=> 0,
    'approved'    => 0,
    'rejected'    => 0,
];

foreach ($applications as $a) {
    $s = $a['status'];
    if (isset($counts[$s])) {
        $counts[$s]++;
    }
}

// ============================================
// Status label + style helpers
// ============================================
function appStatusLabel($status) {
    return [
        'submitted'    => 'Submitted',
        'under_review' => 'Under Review',
        'approved'     => 'Approved',
        'rejected'     => 'Not Successful',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function appStatusIcon($status) {
    return [
        'submitted'    => '',
        'under_review' => '',
        'approved'     => '',
        'rejected'     => '',
    ][$status] ?? '';
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="my-applications-page">

    <!-- Summary strip -->
    <div class="stats-strip">
        <div class="stat-block">
            <div class="stat-number"><?php echo (int)$counts['total']; ?></div>
            <div class="stat-label">Total</div>
        </div>
        <div class="stat-block stat-submitted">
            <div class="stat-number"><?php echo (int)$counts['submitted']; ?></div>
            <div class="stat-label">Submitted</div>
        </div>
        <div class="stat-block stat-review">
            <div class="stat-number"><?php echo (int)$counts['under_review']; ?></div>
            <div class="stat-label">Under Review</div>
        </div>
        <div class="stat-block stat-approved">
            <div class="stat-number"><?php echo (int)$counts['approved']; ?></div>
            <div class="stat-label">Approved</div>
        </div>
        <div class="stat-block stat-rejected">
            <div class="stat-number"><?php echo (int)$counts['rejected']; ?></div>
            <div class="stat-label">Not Successful</div>
        </div>
    </div>

    <!-- Applications list -->
    <?php if (!empty($applications)): ?>

        <div class="applications-list">
            <?php foreach ($applications as $app): ?>
                <?php
                $status      = $app['status'];
                $isApproved  = ($status === 'approved');
                $isRejected  = ($status === 'rejected');
                $letterUrl   = null;
                if ($isApproved && !empty($app['acceptance_letter_path'])) {
                    $letterUrl = acceptanceLetterUrl($app['acceptance_letter_path']);
                }
                ?>

                <div class="application-card status-<?php echo htmlspecialchars($status); ?>">

                    <!-- Header -->
                    <div class="app-header">
                        <div class="app-title-block">
                            <h3 class="app-title">
                                <?php echo htmlspecialchars($app['opportunity_title']); ?>
                            </h3>
                            <p class="app-company">
                                 <?php echo htmlspecialchars($app['company_name']); ?>
                                <?php if (!empty($app['industry'])): ?>
                                    · <?php echo htmlspecialchars($app['industry']); ?>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="app-status-block">
                            <span class="status-badge <?php echo htmlspecialchars($status); ?>">
                                <?php echo appStatusIcon($status); ?>
                                <?php echo appStatusLabel($status); ?>
                            </span>
                            <div class="app-submitted">
                                Applied on <?php echo formatDate($app['submitted_at'], 'd M Y'); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Meta grid -->
                    <div class="app-meta">
                        <div class="meta-item">
                            <span class="meta-label">Academic Year</span>
                            <span class="meta-value"><?php echo htmlspecialchars($app['academic_year']); ?></span>
                        </div>
                        <?php if (!empty($app['opp_start_date'])): ?>
                        <div class="meta-item">
                            <span class="meta-label">Start Date</span>
                            <span class="meta-value"><?php echo formatDate($app['opp_start_date'], 'd M Y'); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($app['opp_end_date'])): ?>
                        <div class="meta-item">
                            <span class="meta-label">End Date</span>
                            <span class="meta-value"><?php echo formatDate($app['opp_end_date'], 'd M Y'); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($app['opp_location'])): ?>
                        <div class="meta-item">
                            <span class="meta-label">Location</span>
                            <span class="meta-value"><?php echo htmlspecialchars($app['opp_location']); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="meta-item">
                            <span class="meta-label">Documents</span>
                            <span class="meta-value">
                                 <?php echo (int)$app['document_count']; ?> attached
                            </span>
                        </div>
                    </div>

                    <!-- Cover note -->
                    <?php if (!empty($app['cover_note'])): ?>
                        <div class="cover-note-block">
                            <div class="cover-note-label">Your cover note</div>
                            <div class="cover-note-text">
                                <?php echo nl2br(htmlspecialchars($app['cover_note'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Status-specific action panel -->
                    <?php if ($isApproved): ?>
                        <div class="action-panel panel-approved">
                            <div class="panel-content">
                                <div class="panel-icon"></div>
                                <div class="panel-text">
                                    <strong>Congratulations! Your application was approved.</strong>
                                    <p>
                                        <?php if ($letterUrl): ?>
                                            Your official acceptance letter is ready. You can share it with your university administrator or download a copy.
                                        <?php else: ?>
                                            Your acceptance letter is being generated and will appear here shortly.
                                        <?php endif; ?>
                                    </p>
                                    <?php if (!empty($app['reviewed_at'])): ?>
                                        <div class="panel-meta">
                                            Approved on <?php echo formatDate($app['reviewed_at'], 'd M Y H:i'); ?>
                                            <?php if (!empty($app['reviewer_email'])): ?>
                                                · by <?php echo htmlspecialchars($app['reviewer_email']); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="panel-actions">
                                <?php if ($letterUrl): ?>
                                    <a href="<?php echo htmlspecialchars($letterUrl); ?>"
                                       target="_blank"
                                       class="btn btn-primary">
                                         Download Acceptance Letter
                                    </a>
                                    <form method="post" class="share-letter-form">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="share_acceptance_letter">
                                        <input type="hidden" name="application_id" value="<?php echo (int)$app['application_id']; ?>">
                                        <label for="recipient_scope_<?php echo (int)$app['application_id']; ?>">Share with</label>
                                        <select
                                            id="recipient_scope_<?php echo (int)$app['application_id']; ?>"
                                            name="recipient_scope"
                                            required>
                                            <option value="faculty">My faculty admin</option>
                                            <option value="main">System admin</option>
                                        </select>
                                        <button type="submit" class="btn btn-secondary">Share letter</button>
                                    </form>
                                <?php endif; ?>
                                <a href="<?php echo BASE_URL; ?>/student/submit_placement.php?application_id=<?php echo (int)$app['application_id']; ?>"
                                   class="btn btn-secondary">
                                     Submit to University
                                </a>
                            </div>
                        </div>

                    <?php elseif ($isRejected): ?>
                        <div class="action-panel panel-rejected">
                            <div class="panel-content">
                                <div class="panel-icon"></div>
                                <div class="panel-text">
                                    <strong>This application was not successful.</strong>
                                    <?php if (!empty($app['rejection_reason'])): ?>
                                        <div class="reason-box">
                                            <span class="reason-label">Reason from employer:</span>
                                            <p><?php echo nl2br(htmlspecialchars($app['rejection_reason'])); ?></p>
                                        </div>
                                    <?php else: ?>
                                        <p>No additional feedback was provided by the employer.</p>
                                    <?php endif; ?>
                                    <?php if (!empty($app['reviewed_at'])): ?>
                                        <div class="panel-meta">
                                            Reviewed on <?php echo formatDate($app['reviewed_at'], 'd M Y H:i'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="panel-actions">
                                <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php"
                                   class="btn btn-secondary">
                                     Browse More Opportunities
                                </a>
                            </div>
                        </div>

                    <?php elseif ($status === 'under_review'): ?>
                        <div class="action-panel panel-review">
                            <div class="panel-content">
                                <div class="panel-text">
                                    <strong>Your application is under review.</strong>
                                    <p>The employer is currently evaluating your submission. You'll be notified once a decision is made.</p>
                                </div>
                            </div>
                        </div>

                    <?php else: /* submitted */ ?>
                        <div class="action-panel panel-submitted">
                            <div class="panel-content">
                                <div class="panel-icon"></div>
                                <div class="panel-text">
                                    <strong>Your application has been submitted.</strong>
                                    <p>The employer has been notified and will review your submission. You'll be notified as soon as they respond.</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>

        <!-- Empty state -->
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Applications Yet</h3>
            <p>You haven't applied to any internship opportunities yet. Browse what's available and submit your first application.</p>
            <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php"
               class="btn btn-primary">
                 Browse Opportunities
            </a>
        </div>

    <?php endif; ?>
</div>

<style>
    .my-applications-page { max-width: 1000px; margin: 0 auto; }

    /* Stats strip */
    .stats-strip {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 12px;
        margin-bottom: 24px;
    }
    .stat-block {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        padding: 16px 14px;
        text-align: center;
    }
    .stat-number {
        font-size: 26px;
        font-weight: 700;
        color: var(--primary-text);
        line-height: 1.1;
    }
    .stat-label {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 4px;
        font-weight: 500;
    }
    .stat-submitted .stat-number { color: #4A6FA5; }
    .stat-review    .stat-number { color: #8A6D2A; }
    .stat-approved  .stat-number { color: #2D6B56; }
    .stat-rejected  .stat-number { color: #8A4A3A; }

    /* Applications list */
    .applications-list {
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    /* Application card */
    .application-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    }
    .application-card.status-approved { border-left: 4px solid #7FB69E; }
    .application-card.status-rejected { border-left: 4px solid #D08770; }
    .application-card.status-under_review { border-left: 4px solid #E4B75B; }
    .application-card.status-submitted { border-left: 4px solid #4A6FA5; }

    /* Card header */
    .app-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        padding: 18px 22px;
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap;
    }
    .app-title-block { flex: 1; min-width: 220px; }
    .app-title {
        font-size: 17px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    .app-company {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 0;
    }

    .app-status-block {
        text-align: right;
        flex-shrink: 0;
    }
    .app-submitted {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 6px;
    }

    /* Status badge */
    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 14px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
    }
    .status-badge.submitted    { background: #EBF2FA; color: #2A4A6F; }
    .status-badge.under_review { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.approved     { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected     { background: #FDF0ED; color: #8A4A3A; }

    /* Meta grid */
    .app-meta {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 12px;
        padding: 14px 22px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
    }
    .meta-item { display: flex; flex-direction: column; gap: 2px; }
    .meta-label {
        font-size: 11px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        font-weight: 600;
    }
    .meta-value {
        font-size: 13px;
        color: var(--primary-text);
        font-weight: 500;
    }

    /* Cover note */
    .cover-note-block {
        padding: 14px 22px;
        border-bottom: 1px solid var(--border-color);
    }
    .cover-note-label {
        font-size: 11px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        font-weight: 600;
        margin-bottom: 4px;
    }
    .cover-note-text {
        font-size: 13px;
        color: var(--primary-text);
        line-height: 1.6;
        max-height: 120px;
        overflow-y: auto;
    }

    /* Action panel */
    .action-panel {
        padding: 16px 22px;
    }
    .action-panel .panel-content {
        display: flex;
        align-items: flex-start;
        gap: 14px;
    }
    .panel-icon {
        font-size: 28px;
        flex-shrink: 0;
        line-height: 1;
    }
    .panel-text { flex: 1; min-width: 0; font-size: 14px; }
    .panel-text strong {
        display: block;
        font-size: 14px;
        color: var(--primary-text);
        margin-bottom: 4px;
    }
    .panel-text p {
        margin: 0;
        color: var(--secondary-text);
        font-size: 13px;
        line-height: 1.6;
    }
    .panel-meta {
        margin-top: 6px;
        font-size: 12px;
        color: var(--secondary-text);
    }

    .panel-approved  { background: #EDF7F3; }
    .panel-rejected  { background: #FDF0ED; }
    .panel-review    { background: #FDF7EB; }
    .panel-submitted { background: #EBF2FA; }

    /* Reason box (rejections) */
    .reason-box {
        margin-top: 8px;
        padding: 10px 14px;
        background: rgba(255,255,255,0.7);
        border-left: 3px solid #D08770;
        border-radius: 4px;
    }
    .reason-label {
        display: block;
        font-size: 11px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        font-weight: 600;
        margin-bottom: 4px;
    }
    .reason-box p {
        margin: 0;
        font-size: 13px;
        color: var(--primary-text);
        line-height: 1.6;
    }

    /* Panel actions */
    .panel-actions {
        display: flex;
        gap: 10px;
        margin-top: 14px;
        flex-wrap: wrap;
    }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 9px 20px;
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

    /* Empty state */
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
        max-width: 460px;
        margin-left: auto;
        margin-right: auto;
    }

    /* Responsive */
    @media (max-width: 900px) {
        .stats-strip { grid-template-columns: repeat(3, 1fr); }
    }
    @media (max-width: 640px) {
        .stats-strip { grid-template-columns: repeat(2, 1fr); }
        .app-header { flex-direction: column; }
        .app-status-block { text-align: left; width: 100%; }
        .app-meta { padding: 12px 16px; }
        .cover-note-block,
        .action-panel { padding: 14px 16px; }
        .app-header { padding: 14px 16px; }
        .panel-actions { flex-direction: column; }
        .panel-actions .btn { width: 100%; justify-content: center; }
        .empty-state { padding: 40px 16px; }
        .empty-icon { font-size: 48px; }
        .empty-state h3 { font-size: 18px; }
    }
    @media (max-width: 480px) {
        .stat-number { font-size: 22px; }
        .app-title { font-size: 15px; }
    }
</style>

<style>
    .share-letter-form { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .share-letter-form label { margin: 0; font-size: 13px; color: var(--secondary-text); }
    .share-letter-form select { min-height: 38px; padding: 6px 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--card-bg); color: var(--primary-text); }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>