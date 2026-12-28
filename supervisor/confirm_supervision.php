<?php
// supervisor/confirm_supervision.php
// Supervisor confirms (or reopens) a supervision period.

$pageTitle = 'Confirm Supervision';
$pageSubtitle = 'Mark a supervision period as completed or reopen it';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';

if (!function_exists('logAction')) {
    require_once dirname(__DIR__) . '/includes/audit_log.php';
}

// ============================================
// Load this supervisor
// ============================================
$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title
     FROM university_supervisors
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$supervisorId = (int)$supervisor['supervisor_id'];
$supervisorName = trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? 'Supervisor'));

// ============================================
// Load the period — must belong to this supervisor
// ============================================
$periodId = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;

if ($periodId <= 0) {
    setFlash('error', 'Invalid supervision period.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$period = dbFetchOne(
    "SELECT sp.*,
            sa.assignment_id, sa.supervisor_id,
            sa.assigned_by, sa.assigned_at, sa.status AS assignment_status,
            i.internship_id, i.title AS internship_title,
            i.start_date AS internship_start, i.end_date AS internship_end,
            i.location AS internship_location,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.course,
            e.company_name
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
     JOIN internships i              ON sa.internship_id = i.internship_id
     JOIN students s                 ON i.student_id     = s.student_id
     JOIN employers e                ON i.employer_id    = e.employer_id
     WHERE sp.period_id = ? AND sa.supervisor_id = ?",
    [$periodId, $supervisorId]
);

if (!$period) {
    setFlash('error', 'Supervision period not found, or it does not belong to you.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

// ============================================
// State
// ============================================
$errors  = [];
$success = false;
$isDone  = ($period['status'] === 'done');
$isInactive = ($period['status'] === 'inactive');

// Safe accessors
$studentName   = $period['student_name']   ?? 'Student';
$studentNumber = $period['student_number'] ?? '';
$course        = $period['course']         ?? '';
$companyName   = $period['company_name']   ?? '';
$internshipTtl = $period['internship_title'] ?? '';
$periodLabel   = $period['period_label']   ?? 'Supervision';
$startDate     = $period['start_date']     ?? null;
$endDate       = $period['expected_end_date'] ?? null;
$isExpired     = $isInactive || isSupervisionPeriodExpired($endDate);
$hasStarted    = hasSupervisionPeriodStarted($startDate);
$isNotStarted  = !$isDone && !$hasStarted;

// ============================================
// Handle POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action  = $_POST['action'] ?? '';
        $comment = trim($_POST['supervisor_comment'] ?? '');

        if ($action === 'confirm') {

            if ($isInactive || $isExpired) {
                $errors[] = $isInactive
                    ? 'This supervision period is inactive. Only an administrator can extend it.'
                    : 'The confirmation period has ended. Please contact an administrator if this supervision still needs to be recorded.';
            } elseif ($isDone) {
                $errors[] = 'This supervision has already been confirmed.';
            } elseif (!$hasStarted) {
                $errors[] = 'This supervision period is scheduled to start on ' . formatDate($startDate, 'd M Y') . '. You can confirm it on or after that date.';
            } elseif (mb_strlen($comment) > 2000) {
                $errors[] = 'Comment must be 2000 characters or fewer.';
            } else {
                try {
                    dbBeginTransaction();
                    $lockedPeriod = dbFetchOne(
                        'SELECT status, start_date, expected_end_date
                         FROM supervision_periods
                         WHERE period_id = ?
                         FOR UPDATE',
                        [$periodId]
                    );
                    if (!$lockedPeriod) {
                        throw new DomainException('This supervision has already changed. Refresh and try again.');
                    }
                    if ($lockedPeriod['status'] === 'inactive') {
                        throw new DomainException('This supervision period is inactive. Only an administrator can extend it.');
                    }
                    if ($lockedPeriod['status'] !== 'pending') {
                        throw new DomainException('This supervision has already changed. Refresh and try again.');
                    }
                    if (isSupervisionPeriodExpired($lockedPeriod['expected_end_date'])) {
                        throw new DomainException('The confirmation period has ended. Please contact an administrator.');
                    }
                    if (!hasSupervisionPeriodStarted($lockedPeriod['start_date'])) {
                        throw new DomainException('This supervision period is scheduled to start on ' . formatDate($lockedPeriod['start_date'], 'd M Y') . '. You can confirm it on or after that date.');
                    }

                    // 1. Mark the period done
                    dbUpdate(
                        'supervision_periods',
                        [
                            'status'             => 'done',
                            'completed_at'       => date('Y-m-d H:i:s'),
                            'completed_by'       => $_SESSION['user_id'],
                            'supervisor_comment' => $comment !== '' ? $comment : null,
                        ],
                        'period_id = ? AND status = ?',
                        [$periodId, 'pending']
                    );

                    // 2. Log the change
                    try {
                        dbInsert('supervision_log', [
                            'period_id'     => $periodId,
                            'assignment_id' => (int)$period['assignment_id'],
                            'action'        => 'confirmed',
                            'actor_id'      => $_SESSION['user_id'],
                            'note'          => $comment !== '' ? $comment : null,
                            'created_at'    => date('Y-m-d H:i:s'),
                        ]);
                    } catch (Throwable $e) {
                        error_log('supervision_log insert failed (confirm): ' . $e->getMessage());
                    }

                    // 3. Audit log
                    if (function_exists('logAction')) {
                        logAction(
                            $_SESSION['user_id'],
                            'confirmed_supervision',
                            'supervision_period',
                            $periodId,
                            "{$periodLabel} confirmed for {$studentName}"
                        );
                    }

                    // 4. Check: does this complete the whole assignment?
                    $stillPending = dbFetchValue(
                        "SELECT COUNT(*) FROM supervision_periods
                         WHERE assignment_id = ? AND status IN ('pending', 'inactive')",
                        [(int)$period['assignment_id']]
                    ) ?: 0;

                    if ((int)$stillPending === 0) {
                        // All periods done → mark the assignment completed
                        dbUpdate(
                            'supervisor_assignments',
                            ['status' => 'completed'],
                            'assignment_id = ?',
                            [(int)$period['assignment_id']]
                        );
                    }

                    dbCommit();

                    // 5. Notify the admin who made the assignment (best-effort)
                    try {
                        $adminUserId = (int)($period['assigned_by'] ?? 0);
                        if ($adminUserId > 0 && function_exists('notifySupervisionConfirmed')) {
                            notifySupervisionConfirmed(
                                $adminUserId,
                                $supervisorName,
                                $studentName,
                                $periodLabel
                            );
                        }
                    } catch (Throwable $e) {
                        error_log('notifySupervisionConfirmed failed: ' . $e->getMessage());
                    }

                    setFlash('success', "{$periodLabel} marked as completed for {$studentName}.");
                    redirect(BASE_URL . '/supervisor/dashboard.php');
                    exit;

                } catch (Throwable $e) {
                    dbRollback();
                    if ($e instanceof DomainException) {
                        $errors[] = $e->getMessage();
                    } else {
                        error_log('Error confirming supervision: ' . $e->getMessage());
                        $errors[] = 'An error occurred while confirming the supervision.';
                    }
                }
            }

        } elseif ($action === 'reopen') {

            if (!$isDone) {
                $errors[] = 'This supervision is not currently completed.';
            } else {
                try {
                    dbBeginTransaction();

                    // 1. Flip back to pending
                    dbUpdate(
                        'supervision_periods',
                        [
                            'status'             => 'pending',
                            'completed_at'       => null,
                            'completed_by'       => null,
                            'supervisor_comment' => null,
                        ],
                        'period_id = ?',
                        [$periodId]
                    );

                    // 2. Log the reopen
                    try {
                        dbInsert('supervision_log', [
                            'period_id'     => $periodId,
                            'assignment_id' => (int)$period['assignment_id'],
                            'action'        => 'reopened',
                            'actor_id'      => $_SESSION['user_id'],
                            'note'          => null,
                            'created_at'    => date('Y-m-d H:i:s'),
                        ]);
                    } catch (Throwable $e) {
                        error_log('supervision_log insert failed (reopen): ' . $e->getMessage());
                    }

                    // 3. If the assignment had been auto-completed, reactivate it
                    if (($period['assignment_status'] ?? '') === 'completed') {
                        dbUpdate(
                            'supervisor_assignments',
                            ['status' => 'active'],
                            'assignment_id = ?',
                            [(int)$period['assignment_id']]
                        );
                    }

                    // 4. Audit log
                    if (function_exists('logAction')) {
                        logAction(
                            $_SESSION['user_id'],
                            'reopened_supervision',
                            'supervision_period',
                            $periodId,
                            "{$periodLabel} reopened for {$studentName}"
                        );
                    }

                    dbCommit();

                    setFlash('success', "{$periodLabel} reopened. You can now edit and confirm it again.");
                    redirect(BASE_URL . '/supervisor/confirm_supervision.php?period_id=' . $periodId);
                    exit;

                } catch (Throwable $e) {
                    dbRollback();
                    error_log('Error reopening supervision: ' . $e->getMessage());
                    $errors[] = 'An error occurred while reopening the supervision.';
                }
            }
        } else {
            $errors[] = 'Invalid action.';
        }
    }
}

// Refresh to reflect any change
$period = dbFetchOne(
    "SELECT sp.*,
            sa.assignment_id, sa.supervisor_id,
            sa.assigned_by, sa.assigned_at, sa.status AS assignment_status,
            i.internship_id, i.title AS internship_title,
            i.start_date AS internship_start, i.end_date AS internship_end,
            i.location AS internship_location,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.course,
            e.company_name
     FROM supervision_periods sp
     JOIN supervisor_assignments sa ON sp.assignment_id = sa.assignment_id
     JOIN internships i              ON sa.internship_id = i.internship_id
     JOIN students s                 ON i.student_id     = s.student_id
     JOIN employers e                ON i.employer_id    = e.employer_id
     WHERE sp.period_id = ? AND sa.supervisor_id = ?",
    [$periodId, $supervisorId]
);

$isDone = ($period['status'] === 'done');
$isInactive = ($period['status'] === 'inactive');
$isExpired = $isInactive || isSupervisionPeriodExpired($period['expected_end_date'] ?? null);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="confirm-supervision-page">

    <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?php echo htmlspecialchars($e); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Status banner -->
    <div class="status-banner <?php echo $isDone ? 'banner-done' : ($isExpired ? 'banner-expired' : 'banner-pending'); ?>">
        <div class="banner-icon"><?php echo $isDone ? '' : ($isExpired ? '!' : ''); ?></div>
        <div class="banner-body">
            <strong>
                <?php echo $isDone ? 'This supervision is already completed' : ($isInactive ? 'This supervision period is inactive' : ($isExpired ? 'Confirmation period has ended' : 'This supervision is pending')); ?>
            </strong>
            <p>
                <?php if ($isDone): ?>
                    Confirmed on <?php echo formatDate($period['completed_at'], 'd M Y H:i'); ?>.
                    You can reopen it if you need to correct something.
                <?php elseif ($isInactive): ?>
                    This supervision period is inactive. Only an administrator can extend it.
                <?php elseif ($isExpired): ?>
                    This supervision was not confirmed before <?php echo formatDate($endDate, 'd M Y'); ?>.
                    Contact an administrator if it still needs to be recorded.
                <?php else: ?>
                    Review the details below and confirm the supervision when it has taken place.
                <?php endif; ?>
            </p>
        </div>
    </div>

    <!-- Context: student + internship -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Supervision Details</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Student</span>
                <span class="detail-value">
                    <strong><?php echo htmlspecialchars($studentName); ?></strong>
                    <?php if ($studentNumber !== ''): ?>
                        (<?php echo htmlspecialchars($studentNumber); ?>)
                    <?php endif; ?>
                </span>
            </div>
            <?php if ($course !== ''): ?>
            <div class="detail-row">
                <span class="detail-label">Course</span>
                <span class="detail-value"><?php echo htmlspecialchars($course); ?></span>
            </div>
            <?php endif; ?>
            <div class="detail-row">
                <span class="detail-label">Internship</span>
                <span class="detail-value"><?php echo htmlspecialchars($internshipTtl); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Company</span>
                <span class="detail-value"><?php echo htmlspecialchars($companyName); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Internship Period</span>
                <span class="detail-value">
                    <?php echo formatDate($period['internship_start'], 'd M Y'); ?>
                    –
                    <?php echo formatDate($period['internship_end'], 'd M Y'); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- The period itself -->
    <div class="card period-card <?php echo $isDone ? 'period-card-done' : ($isExpired ? 'period-card-expired' : 'period-card-pending'); ?>">
        <div class="card-header">
            <h3 class="card-title">
                <?php echo htmlspecialchars($periodLabel); ?>
            </h3>
            <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                <?php echo $isDone ? 'Done' : ($isInactive ? 'Inactive — admin extension required' : ($isExpired ? 'Expired — admin extension required' : 'Pending')); ?>
            </span>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Start Date</span>
                <span class="detail-value"><?php echo formatDate($startDate, 'd M Y'); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Expected End Date</span>
                <span class="detail-value"><?php echo formatDate($endDate, 'd M Y'); ?></span>
            </div>

            <?php if ($isDone): ?>
                <div class="detail-row">
                    <span class="detail-label">Confirmed On</span>
                    <span class="detail-value"><?php echo formatDate($period['completed_at'], 'd M Y H:i'); ?></span>
                </div>
                <?php if (!empty($period['supervisor_comment'])): ?>
                    <div class="comment-display">
                        <div class="comment-label">Your comment</div>
                        <div class="comment-text"><?php echo nl2br(htmlspecialchars($period['supervisor_comment'])); ?></div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Confirm / Reopen form -->
    <?php if (!$isDone && !$isExpired && !$isNotStarted): ?>
        <form method="POST" action="" class="confirm-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="confirm">

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Supervisor Comment</h3>
                    <span class="card-subtitle">Optional — shown on the admin's record</span>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label" for="supervisor_comment">
                            Notes about this supervision
                        </label>
                        <textarea id="supervisor_comment"
                                  name="supervisor_comment"
                                  class="form-control"
                                  rows="5"
                                  maxlength="2000"
                                  placeholder="e.g. Student was present at the workplace, made progress on assigned tasks, discussed mid-term goals..."></textarea>
                        <div class="form-hint">
                            Up to 2000 characters. The admin who created this assignment will be notified when you confirm.
                        </div>
                    </div>

                    <div class="confirm-actions">
                        <button type="submit" class="btn btn-primary"
                                onclick="return confirm('Mark this supervision as completed? The admin will be notified.');">
                             Confirm Supervision
                        </button>
                        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php"
                           class="btn btn-secondary">Cancel</a>
                    </div>
                </div>
            </div>
        </form>
    <?php elseif ($isDone): ?>
        <form method="POST" action="" class="reopen-form">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="reopen">

            <div class="card reopen-card">
                <div class="card-body">
                    <strong>Need to correct something?</strong>
                    <p>
                        Reopening will clear the confirmation date and comment.
                        The admin's record will show this supervision is pending again until you re-confirm it.
                    </p>
                    <div class="confirm-actions">
                        <button type="submit" class="btn btn-warning"
                                onclick="return confirm('Reopen this supervision? The confirmation will be cleared.');">
                            Reopen Supervision
                        </button>
                        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php"
                           class="btn btn-secondary">Back to Dashboard</a>
                    </div>
                </div>
            </div>
        </form>
    <?php elseif ($isNotStarted && !$isExpired): ?>
        <div class="card">
            <div class="card-body">
                <strong>This supervision period has not started yet.</strong>
                <p>Confirmation will be available on or after <?php echo formatDate($startDate, 'd M Y'); ?>.</p>
                <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body">
                <strong>Confirmation is no longer available.</strong>
                <p>The scheduled period ended without confirmation. Contact an administrator if you believe the period should be extended.</p>
                <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    .confirm-supervision-page { max-width: 780px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    /* Status banner */
    .status-banner {
        display: flex; gap: 14px; align-items: flex-start;
        padding: 16px 20px; border-radius: 12px;
        border-left: 4px solid transparent;
        margin-bottom: 20px;
    }
    .banner-pending { background: #FDF9EF; border-left-color: #E4B75B; }
    .banner-done    { background: #EDF7F3; border-left-color: #7FB69E; }
    .banner-expired { background: #FCEDEC; border-left-color: #D08770; }
    .banner-icon { font-size: 30px; flex-shrink: 0; }
    .banner-body strong {
        display: block; font-size: 15px;
        color: var(--primary-text); margin-bottom: 2px;
    }
    .banner-body p {
        margin: 0; font-size: 13.5px; color: var(--secondary-text); line-height: 1.55;
    }

    /* Card */
    .card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px; overflow: hidden;
    }
    .card-header {
        padding: 14px 22px; background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        display: flex; justify-content: space-between;
        align-items: center; flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 12.5px; color: var(--secondary-text); }
    .card-body { padding: 16px 22px; }

    /* Detail rows */
    .detail-row {
        display: flex; justify-content: space-between; gap: 12px;
        padding: 8px 0; border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label { color: var(--secondary-text); font-weight: 500; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; text-align: right; }

    /* Comment display */
    .comment-display {
        margin-top: 14px;
        padding: 12px 16px;
        background: rgba(255,255,255,0.6);
        border-left: 3px solid #7FB69E;
        border-radius: 6px;
    }
    .comment-label {
        font-size: 11px; font-weight: 700;
        color: #2D6B56; text-transform: uppercase;
        letter-spacing: 0.4px; margin-bottom: 6px;
    }
    .comment-text {
        font-size: 14px; color: var(--primary-text);
        line-height: 1.6;
    }

    /* Period card accents */
    .period-card-pending { border-left: 4px solid #E4B75B; }
    .period-card-done    { border-left: 4px solid #7FB69E; }
    .period-card-expired { border-left: 4px solid #D08770; }

    /* Period badge */
    .period-badge {
        display: inline-block; padding: 3px 12px;
        border-radius: 50px; font-size: 11.5px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.4px;
    }
    .badge-pending { background: #FDF7EB; color: #8A6D2A; }
    .badge-done    { background: #EDF7F3; color: #2D6B56; }
    .badge-expired { background: #FCEDEC; color: #9B3D34; }

    /* Form */
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 4px; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
        resize: vertical;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    .confirm-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid var(--border-color);
    }

    /* Reopen card */
    .reopen-card { background: #FDF9EF; border-color: #E4B75B; }
    .reopen-card .card-body strong {
        display: block; font-size: 15px;
        color: #8A6D2A; margin-bottom: 6px;
    }
    .reopen-card .card-body p {
        margin: 0; font-size: 13.5px;
        color: var(--primary-text); line-height: 1.6;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 11px 22px; border-radius: 8px;
        font-size: 14px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-warning   { background: #E4B75B; color: #4A3C15; border-color: #E4B75B; }
    .btn-warning:hover { background: #D4A94A; border-color: #D4A94A; }

    /* Alerts */
    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: var(--danger); color: #8A4A3A; }
    .alert ul { margin: 8px 0 0 20px; padding: 0; }

    /* Responsive */
    @media (max-width: 640px) {
        .confirm-supervision-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .confirm-actions { flex-direction: column; }
        .confirm-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>