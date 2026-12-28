<?php
// admin/internships/update_status.php - Change internship status
// Flow: GET shows a confirm page → POST performs the update.
// Faculty-scoped: a faculty admin can only change status for
// internships belonging to students in their faculty.

$pageTitle = 'Update Internship Status';
$pageSubtitle = 'Confirm the status change';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/internship_start_notification.php';

$facultyScope = getFacultyScope();

// ============================================
// Inputs
// ============================================
$internshipId    = isset($_GET['id'])     ? (int)$_GET['id']     : 0;
$requestedStatus = isset($_GET['status']) ? trim($_GET['status']) : '';

// Allowed status values
$allowedStatuses = ['pending', 'in_progress', 'completed'];

// Valid transitions: from → [to, to, ...]
$validTransitions = [
    'pending'     => ['in_progress'],
    'in_progress' => ['completed'],
    'completed'   => [],  // terminal; nothing further allowed via this page
];

$statusLabels = [
    'pending'     => 'Pending',
    'in_progress' => 'In Progress',
    'completed'   => 'Completed',
];

// ============================================
// Validate inputs
// ============================================
if ($internshipId <= 0) {
    setFlash('error', 'Invalid internship ID.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

if (!in_array($requestedStatus, $allowedStatuses, true)) {
    setFlash('error', 'Invalid status requested.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

// ============================================
// Load internship (with student + employer info for the confirm page)
// ============================================
$internship = dbFetchOne(
    "SELECT i.internship_id, i.status, i.title, i.start_date, i.end_date,
            i.academic_year, i.is_deleted,
            s.student_id, s.user_id AS student_user_id, u.email AS student_email,
            s.full_name as student_name, s.student_number,
            s.course, s.faculty_id,
            f.faculty_name,
            e.company_name
     FROM internships i
     JOIN students s   ON i.student_id  = s.student_id
     JOIN users u      ON u.user_id = s.user_id
     JOIN faculties f  ON s.faculty_id  = f.faculty_id
     JOIN employers e  ON i.employer_id = e.employer_id
     WHERE i.internship_id = ?",
    [$internshipId]
);

if (!$internship || (int)$internship['is_deleted'] === 1) {
    setFlash('error', 'Internship not found.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

// ============================================
// Faculty scope guard
// ============================================
if ($facultyScope !== null && (int)$internship['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to change that internship.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

// ============================================
// Transition validity
// ============================================
$currentStatus = $internship['status'];

if ($currentStatus === $requestedStatus) {
    setFlash('warning', "This internship is already {$statusLabels[$currentStatus]}.");
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$allowedNext = $validTransitions[$currentStatus] ?? [];
if (!in_array($requestedStatus, $allowedNext, true)) {
    setFlash(
        'error',
        'Cannot change status from ' . $statusLabels[$currentStatus]
        . ' to ' . $statusLabels[$requestedStatus] . '.'
    );
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

// ============================================
// Handle POST — perform the update
// ============================================
$errors  = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Re-check the requested status came through the form (defence in depth)
        $postStatus = $_POST['status'] ?? '';
        if (!in_array($postStatus, $allowedNext, true)) {
            $errors[] = 'The requested status change is no longer valid.';
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbUpdate(
                    'internships',
                    ['status' => $requestedStatus],
                    'internship_id = ?',
                    [$internshipId]
                );

                // Optional — the internship_status_log table records the change
                // if you have that table from your schema.
                $hasStatusLog = dbFetchValue(
                    "SELECT COUNT(*) FROM information_schema.tables
                     WHERE table_schema = DATABASE() AND table_name = 'internship_status_log'"
                );
                if ($hasStatusLog) {
                    dbInsert('internship_status_log', [
                        'internship_id' => $internshipId,
                        'old_status'    => $currentStatus,
                        'new_status'    => $requestedStatus,
                        'changed_by'    => $_SESSION['user_id'],
                        'changed_at'    => date('Y-m-d H:i:s'),
                    ]);
                }

                logAction(
                    $_SESSION['user_id'],
                    'changed_internship_status',
                    'internship',
                    $internshipId,
                    "Status changed from {$statusLabels[$currentStatus]} to {$statusLabels[$requestedStatus]} for {$internship['student_name']}"
                );

                dbCommit();

                $flashType = 'success';
                $flashMessage = "Internship marked as {$statusLabels[$requestedStatus]}.";
                if ($requestedStatus === 'in_progress') {
                    $delivery = notifyStudentInternshipStarted(
                        $internshipId,
                        (int)$internship['student_user_id'],
                        (string)$internship['student_email'],
                        (string)$internship['student_name'],
                        (string)$internship['title'],
                        (string)$internship['company_name']
                    );
                    if ($delivery['dashboard'] && $delivery['email_queued']) {
                        $flashMessage .= ' The student was notified on the dashboard and an email was queued.';
                    } else {
                        $failedChannels = [];
                        if (!$delivery['dashboard']) {
                            $failedChannels[] = 'dashboard';
                        }
                        if (!$delivery['email_queued']) {
                            $failedChannels[] = 'email';
                        }
                        $flashType = 'warning';
                        $flashMessage .= ' The student could not be notified through ' .
                            implode(' and ', $failedChannels) . '. Check the application logs.';
                    }
                } elseif (function_exists('notifyInternshipStatusChanged')) {
                    notifyInternshipStatusChanged(
                        $internshipId,
                        $internship['student_id'],
                        $currentStatus,
                        $requestedStatus
                    );
                } elseif (function_exists('createNotification')) {
                    createNotification(
                        (int)$internship['student_user_id'],
                        "Your internship status has been updated to " . $statusLabels[$requestedStatus] . ".",
                        BASE_URL . '/student/dashboard.php'
                    );
                }

                setFlash($flashType, $flashMessage);
                redirect(BASE_URL . '/admin/internships/list_internships.php');
                exit;

            } catch (Exception $e) {
                dbRollback();
                error_log('Error updating internship status: ' . $e->getMessage());
                $errors[] = 'An error occurred while updating the internship status.';
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="update-status-page">

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Please fix the following:</strong>
                    <ul>
                        <?php foreach ($errors as $e): ?>
                            <li><?php echo htmlspecialchars($e); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Status transition banner -->
    <div class="status-transition">
        <div class="status-from">
            <div class="status-chip <?php echo htmlspecialchars($currentStatus); ?>">
                <?php echo $statusLabels[$currentStatus]; ?>
            </div>
        </div>

        <div class="transition-arrow">→</div>

        <div class="status-to">
            <div class="status-chip <?php echo htmlspecialchars($requestedStatus); ?>">
                <?php echo $statusLabels[$requestedStatus]; ?>
            </div>
        </div>
    </div>

    <!-- Internship details -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Internship Details</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Student</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($internship['student_name']); ?>
                    <span class="detail-sub">
                        (<?php echo htmlspecialchars($internship['student_number']); ?>)
                    </span>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Course</span>
                <span class="detail-value"><?php echo htmlspecialchars($internship['course']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Faculty</span>
                <span class="detail-value"><?php echo htmlspecialchars($internship['faculty_name']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Company</span>
                <span class="detail-value"><?php echo htmlspecialchars($internship['company_name']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Title</span>
                <span class="detail-value"><?php echo htmlspecialchars($internship['title']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Period</span>
                <span class="detail-value">
                    <?php echo formatDate($internship['start_date']); ?>
                    –
                    <?php echo formatDate($internship['end_date']); ?>
                    <span class="detail-sub">
                        (<?php echo htmlspecialchars($internship['academic_year']); ?>)
                    </span>
                </span>
            </div>
        </div>
    </div>

    <!-- Confirm / Cancel -->
    <div class="card confirm-card">
        <div class="card-body">
            <p class="confirm-note">
                Are you sure you want to change this internship's status from
                <strong><?php echo $statusLabels[$currentStatus]; ?></strong>
                to
                <strong><?php echo $statusLabels[$requestedStatus]; ?></strong>?
            </p>

            <form method="POST" action="" class="confirm-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($requestedStatus); ?>">

                <button type="submit" class="btn btn-primary">
                     Confirm
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php"
                   class="btn btn-secondary">
                    Cancel
                </a>
            </form>
        </div>
    </div>
</div>

<style>
    .update-status-page { max-width: 700px; margin: 0 auto; }

    /* Status transition banner */
    .status-transition {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 24px;
        padding: 24px;
        margin-bottom: 24px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
    }
    .status-from, .status-to {
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .status-chip {
        display: inline-block;
        padding: 8px 20px;
        border-radius: 50px;
        font-size: 14px;
        font-weight: 600;
        text-transform: capitalize;
    }
    .status-chip.pending     { background: #FDF7EB; color: #8A6D2A; }
    .status-chip.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .status-chip.completed   { background: #EDF7F3; color: #2D6B56; }

    .transition-arrow {
        font-size: 24px;
        color: var(--secondary-text);
        font-weight: 600;
    }

    /* Card */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }
    .card-header {
        padding: 14px 20px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
    }
    .card-title {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    .card-body { padding: 16px 20px; }

    /* Detail rows */
    .detail-row {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
        gap: 12px;
    }
    .detail-row:last-child { border-bottom: none; }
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
    .detail-sub {
        color: var(--secondary-text);
        font-weight: 400;
        font-size: 13px;
    }

    /* Confirm card */
    .confirm-card { background: #FDF9EF; border-color: #E4B75B; }
    .confirm-note {
        font-size: 14px;
        color: var(--primary-text);
        margin: 0 0 16px 0;
        line-height: 1.6;
    }
    .confirm-form { display: flex; gap: 12px; flex-wrap: wrap; }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 24px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    /* Alert */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger);
        color: #8A4A3A;
    }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }

    /* Responsive */
    @media (max-width: 600px) {
        .status-transition { flex-direction: column; gap: 16px; padding: 20px; }
        .transition-arrow { transform: rotate(90deg); }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .confirm-form { flex-direction: column; }
        .confirm-form .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>