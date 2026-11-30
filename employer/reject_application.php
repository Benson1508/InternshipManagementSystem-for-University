<?php
// employer/reject_application.php - Reject an application
// Flow (Design B):
//   GET  → confirmation page + required reason textarea
//   POST → marks rejected, saves reason, notifies student, logs
// Scoped to applications on opportunities owned by this employer.

$pageTitle = 'Reject Application';
$pageSubtitle = 'Provide a reason and confirm the decision';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';

if (!function_exists('logAction')) {
    require_once dirname(__DIR__) . '/includes/audit_log.php';
}

// ============================================
// Load this employer's row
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
// Load the application (scoped)
// ============================================
$applicationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($applicationId <= 0) {
    setFlash('error', 'Invalid application ID.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

$app = dbFetchOne(
    "SELECT a.*,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.course,
            o.opportunity_id, o.title AS opportunity_title,
            e.employer_id, e.company_name
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     WHERE a.application_id = ? AND o.employer_id = ?",
    [$applicationId, $employerId]
);

if (!$app) {
    setFlash('error', 'Application not found.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

// ============================================
// State guards
// ============================================
if ($app['status'] === 'rejected') {
    setFlash('warning', 'This application has already been rejected.');
    redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
    exit;
}

if ($app['status'] === 'approved') {
    setFlash('warning', 'This application has already been approved and cannot be rejected.');
    redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
    exit;
}

// ============================================
// Handle POST
// ============================================
$errors = [];
$reason = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $reason = trim($_POST['reason'] ?? '');

        if ($reason === '') {
            $errors[] = 'Please provide a reason for rejecting this application. The student will see this message.';
        } elseif (mb_strlen($reason) > 1000) {
            $errors[] = 'Reason must be 1000 characters or fewer.';
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbUpdate(
                    'applications',
                    [
                        'status'           => 'rejected',
                        'reviewed_by'      => $_SESSION['user_id'],
                        'reviewed_at'      => date('Y-m-d H:i:s'),
                        'rejection_reason' => $reason,
                    ],
                    'application_id = ?',
                    [$applicationId]
                );

                dbInsert('application_status_log', [
                    'application_id' => $applicationId,
                    'old_status'     => $app['status'],
                    'new_status'     => 'rejected',
                    'changed_by'     => $_SESSION['user_id'],
                    'note'           => "Rejected by {$employer['company_name']}. Reason: {$reason}",
                    'changed_at'     => date('Y-m-d H:i:s'),
                ]);

                if (function_exists('logAction')) {
                    logAction(
                        $_SESSION['user_id'],
                        'rejected_application',
                        'application',
                        $applicationId,
                        "Rejected application for {$app['student_name']}. Reason: {$reason}"
                    );
                }

                dbCommit();

                // Notify the student (best-effort)
                try {
                    $studentUser = dbFetchOne(
                        "SELECT user_id FROM students WHERE student_id = ?",
                        [(int)$app['student_id']]
                    );
                    if ($studentUser && function_exists('notifyApplicationRejected')) {
                        notifyApplicationRejected(
                            $applicationId,
                            (int)$studentUser['user_id'],
                            $employer['company_name'],
                            $app['opportunity_title'],
                            $reason
                        );
                    }
                } catch (Throwable $e) {
                    error_log('notifyApplicationRejected failed: ' . $e->getMessage());
                }

                setFlash('success', 'Application rejected. The student has been notified.');
                redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
                exit;

            } catch (Throwable $e) {
                dbRollback();
                error_log('Error rejecting application: ' . $e->getMessage());
                $errors[] = 'An error occurred while rejecting the application. Nothing was saved.';
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="reject-page">

    <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$applicationId; ?>"
       class="back-link">
        ← Back to Application
    </a>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Header banner -->
    <div class="reject-banner">
        <div class="banner-icon"></div>
        <div class="banner-text">
            <strong>Reject this application</strong>
            <p>You are about to mark the application from
               <strong><?php echo htmlspecialchars($app['student_name']); ?></strong>
               for <strong><?php echo htmlspecialchars($app['opportunity_title']); ?></strong> as not successful.</p>
        </div>
    </div>

    <!-- Application summary (read-only) -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Application Summary</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Student</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($app['student_name']); ?>
                    (<?php echo htmlspecialchars($app['student_number']); ?>)
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Course</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['course']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Opportunity</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['opportunity_title']); ?></span>
            </div>
        </div>
    </div>

    <!-- Reason form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Reason for Rejection</h3>
            <span class="card-subtitle">Required — the student will see this message</span>
        </div>
        <div class="card-body">
            <form method="POST" action="" class="reject-form">
                <?php echo csrfField(); ?>

                <div class="form-group">
                    <label class="form-label" for="reason">
                        Why was this application not successful? <span class="req">*</span>
                    </label>
                    <textarea id="reason"
                              name="reason"
                              class="form-control"
                              rows="5"
                              maxlength="1000"
                              placeholder="e.g. We have filled this position. / We were looking for a candidate with different skills. / The applicant's profile did not match our requirements."
                              required><?php echo htmlspecialchars($reason); ?></textarea>
                    <div class="form-hint">
                        Up to 1000 characters. This will appear in the student's notification and on their dashboard.
                    </div>
                </div>

                <div class="confirm-actions">
                    <button type="submit" class="btn btn-reject"
                            onclick="return confirm('Reject this application? The student will be notified with the reason you provided.');">
                         Confirm Rejection
                    </button>
                    <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$applicationId; ?>"
                       class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .reject-page { max-width: 720px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .reject-banner {
        display: flex; align-items: flex-start; gap: 16px;
        padding: 20px 24px;
        background: #FDF0ED;
        border: 1px solid #D08770;
        border-radius: 12px;
        margin-bottom: 20px;
    }
    .banner-icon { font-size: 34px; flex-shrink: 0; }
    .banner-text strong { display: block; font-size: 17px; color: #8A4A3A; margin-bottom: 4px; }
    .banner-text p { margin: 0; font-size: 14px; color: #2F3B52; line-height: 1.6; }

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

    .detail-row {
        display: flex; justify-content: space-between; gap: 12px;
        padding: 8px 0; border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label { color: var(--secondary-text); font-weight: 500; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; text-align: right; }

    .reject-form { display: flex; flex-direction: column; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .req { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
        transition: all 0.2s ease;
        resize: vertical;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62,98,145,0.1);
    }

    .confirm-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 8px; border-top: 1px solid var(--border-color);
        margin-top: 8px;
    }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 12px 26px; border-radius: 8px;
        font-size: 15px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-reject {
        background: #D08770; color: white; border-color: #D08770;
    }
    .btn-reject:hover {
        background: #C0705A; border-color: #C0705A; color: white;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(208,135,112,0.3);
    }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: #D08770; color: #8A4A3A; }
    .alert ul { margin: 8px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .reject-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .confirm-actions { flex-direction: column; }
        .confirm-actions .btn { width: 100%; justify-content: center; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>