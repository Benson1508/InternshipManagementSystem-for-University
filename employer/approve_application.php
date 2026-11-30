<?php
// employer/approve_application.php - Approve an application
// Flow (Design B):
//   GET  -> confirmation page with the details
//   POST -> marks approved, creates the internship, generates the
//          acceptance letter, notifies the student, logs everything
// Scoped to applications on opportunities owned by this employer.

$pageTitle = 'Approve Application';
$pageSubtitle = 'Confirm and finalize this student\'s placement';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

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

$employerId       = (int)$employer['employer_id'];
$employerCompany  = $employer['company_name'] ?? 'Your Company';
$employerContact  = $employer['contact_name'] ?? 'Employer';

// ============================================
// Load the application (scoped to this employer's opportunities)
// ============================================
$applicationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($applicationId <= 0) {
    setFlash('error', 'Invalid application ID.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

$appRow = dbFetchOne(
    "SELECT a.*,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.course, s.email AS student_email,
            s.faculty_id, f.faculty_name,
            o.opportunity_id, o.title AS opportunity_title,
            o.description AS opportunity_description,
            o.academic_year, o.start_date, o.end_date, o.location,
            o.supervisor_name, o.supervisor_email,
            e.employer_id,
            e.company_name AS employer_company_name,
            e.industry     AS employer_industry
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     JOIN faculties f                ON s.faculty_id     = f.faculty_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     WHERE a.application_id = ? AND o.employer_id = ?",
    [$applicationId, $employerId]
);

if (!$appRow) {
    setFlash('error', 'Application not found.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

// Guarantee every key the view uses exists (prevents Undefined array key warnings)
$app = array_merge([
    'application_id'          => 0,
    'opportunity_id'          => 0,
    'student_id'              => 0,
    'status'                  => 'submitted',
    'cover_note'              => null,
    'rejection_reason'        => null,
    'acceptance_letter_path'  => null,
    'reviewed_by'             => null,
    'reviewed_at'             => null,
    'submitted_at'            => null,

    'student_name'            => 'Student',
    'student_number'          => '',
    'student_email'           => '',
    'course'                  => '',

    'faculty_id'              => 0,
    'faculty_name'            => '',

    'opportunity_title'       => '',
    'opportunity_description' => '',
    'academic_year'           => '',
    'start_date'              => null,
    'end_date'                => null,
    'location'                => '',
    'supervisor_name'         => '',
    'supervisor_email'        => '',

    'employer_id'             => $employerId,
    'employer_company_name'   => $employerCompany,
    'employer_industry'       => '',
], $appRow);

// ============================================
// State guards
// ============================================
if ($app['status'] === 'approved') {
    setFlash('warning', 'This application has already been approved.');
    redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
    exit;
}

if ($app['status'] === 'rejected') {
    setFlash('warning', 'This application has already been rejected and cannot be approved.');
    redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
    exit;
}

// ============================================
// Sanity check: the opportunity must have the fields the internship needs
// ============================================
$missingFields = [];
if (empty($app['start_date']))       $missingFields[] = 'start date';
if (empty($app['end_date']))         $missingFields[] = 'end date';
if (empty($app['location']))         $missingFields[] = 'location';
if (empty($app['supervisor_name']))  $missingFields[] = 'supervisor name';
if (empty($app['supervisor_email'])) $missingFields[] = 'supervisor email';

$canApprove = empty($missingFields);

// ============================================
// Handle POST
// ============================================
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif (!$canApprove) {
        $errors[] = 'The opportunity is missing required fields ('
                  . implode(', ', $missingFields)
                  . ') - update the opportunity before approving.';
    } else {
        try {
            dbBeginTransaction();

            // 1. Mark the application as approved
            dbUpdate(
                'applications',
                [
                    'status'           => 'approved',
                    'reviewed_by'      => $_SESSION['user_id'],
                    'reviewed_at'      => date('Y-m-d H:i:s'),
                    'rejection_reason' => null,
                ],
                'application_id = ?',
                [$applicationId]
            );

            // 2. Create the internship row
            $internshipId = dbInsert('internships', [
                'student_id'       => (int)$app['student_id'],
                'employer_id'      => $employerId,
                'opportunity_id'   => (int)$app['opportunity_id'],
                'title'            => $app['opportunity_title'],
                'description'      => $app['opportunity_description'] ?? null,
                'academic_year'    => $app['academic_year'],
                'start_date'       => $app['start_date'],
                'end_date'         => $app['end_date'],
                'location'         => $app['location'],
                'supervisor_name'  => $app['supervisor_name'],
                'supervisor_email' => $app['supervisor_email'],
                'status'           => 'pending',
                'is_deleted'       => 0,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            if (!$internshipId) {
                throw new Exception('Failed to create internship record.');
            }

            // 3. Log the status change (only if the table exists)
            try {
                dbInsert('application_status_log', [
                    'application_id' => $applicationId,
                    'old_status'     => $app['status'],
                    'new_status'     => 'approved',
                    'changed_by'     => $_SESSION['user_id'],
                    'note'           => "Approved by {$employerCompany}. Internship #{$internshipId} created.",
                    'changed_at'     => date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable $e) {
                error_log('application_status_log insert skipped: ' . $e->getMessage());
            }

            // 4. Audit log
            if (function_exists('logAction')) {
                logAction(
                    $_SESSION['user_id'],
                    'approved_application',
                    'application',
                    $applicationId,
                    "Approved application for {$app['student_name']} ({$app['opportunity_title']})"
                );
            }

            dbCommit();

            // ----------------------------------------------------------
            // Post-commit, best-effort steps (won't roll back the approval)
            // ----------------------------------------------------------

            // 5. Generate the acceptance letter
            try {
                $letterResult = generateAcceptanceLetter($applicationId);
                if (empty($letterResult['success'])) {
                    error_log('Acceptance letter not generated: ' . ($letterResult['message'] ?? 'unknown'));
                }
            } catch (Throwable $e) {
                error_log('Acceptance letter generation crashed: ' . $e->getMessage());
            }

            // 6. Notify the student
            try {
                $studentUser = dbFetchOne(
                    "SELECT user_id FROM students WHERE student_id = ?",
                    [(int)$app['student_id']]
                );
                if ($studentUser && function_exists('notifyApplicationApproved')) {
                    notifyApplicationApproved(
                        $applicationId,
                        (int)$studentUser['user_id'],
                        $employerCompany,
                        $app['opportunity_title']
                    );
                }
            } catch (Throwable $e) {
                error_log('notifyApplicationApproved failed: ' . $e->getMessage());
            }

            setFlash('success', 'Application approved. The student has been notified and the acceptance letter is ready.');
            redirect(BASE_URL . '/employer/view_application.php?id=' . $applicationId);
            exit;

        } catch (Throwable $e) {
            dbRollback();
            error_log('Error approving application: ' . $e->getMessage());
            $errors[] = 'An error occurred while approving the application. Nothing was saved.';
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="approve-page">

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

    <?php if (!$canApprove): ?>
        <div class="alert alert-warning">
            <strong>Cannot approve yet.</strong>
            The opportunity is missing:
            <strong><?php echo htmlspecialchars(implode(', ', $missingFields)); ?></strong>.
            Please update the opportunity to fill those in before approving this application.
        </div>
    <?php endif; ?>

    <!-- Header banner -->
    <div class="approve-banner">
        <div class="banner-icon"></div>
        <div class="banner-text">
            <strong>Approve this application</strong>
            <p>Confirming will place <strong><?php echo htmlspecialchars($app['student_name']); ?></strong>
               at <strong><?php echo htmlspecialchars($employerCompany); ?></strong> for the position of
               <strong><?php echo htmlspecialchars($app['opportunity_title']); ?></strong>.</p>
        </div>
    </div>

    <!-- Summary of what will happen -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Placement Summary</h3>
        </div>
        <div class="card-body">
            <div class="detail-row">
                <span class="detail-label">Student</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($app['student_name']); ?>
                    <?php if ($app['student_number'] !== ''): ?>
                        (<?php echo htmlspecialchars($app['student_number']); ?>)
                    <?php endif; ?>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Course</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['course']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Faculty</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['faculty_name']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Position</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['opportunity_title']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Period</span>
                <span class="detail-value">
                    <?php echo formatDate($app['start_date'], 'd M Y'); ?> –
                    <?php echo formatDate($app['end_date'], 'd M Y'); ?>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Location</span>
                <span class="detail-value"><?php echo htmlspecialchars($app['location']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Supervisor</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars($app['supervisor_name']); ?>
                    <?php if (!empty($app['supervisor_email'])): ?>
                        <span class="detail-sub">(<?php echo htmlspecialchars($app['supervisor_email']); ?>)</span>
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- What happens next -->
    <div class="card info-card">
        <div class="card-body">
            <strong>What happens when you click Approve:</strong>
            <ul class="effects-list">
                <li>The application is marked as <strong>Approved</strong></li>
                <li>An internship record is created with status <strong>Pending</strong> (visible on the admin dashboard for confirmation)</li>
                <li>A PDF <strong>acceptance letter</strong> is generated and saved to the student's record</li>
                <li>The student is <strong>notified</strong> and can download the letter from their dashboard</li>
            </ul>
        </div>
    </div>

    <!-- Confirm -->
    <div class="card confirm-card">
        <div class="card-body">
            <form method="POST" action="" class="confirm-form">
                <?php echo csrfField(); ?>
                <button type="submit" class="btn btn-approve" <?php echo $canApprove ? '' : 'disabled'; ?>>
                     Confirm Approval
                </button>
                <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$applicationId; ?>"
                   class="btn btn-secondary">
                    Cancel
                </a>
            </form>
        </div>
    </div>
</div>

<style>
    .approve-page { max-width: 720px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .approve-banner {
        display: flex; align-items: flex-start; gap: 16px;
        padding: 20px 24px;
        background: #EDF7F3;
        border: 1px solid #7FB69E;
        border-radius: 12px;
        margin-bottom: 20px;
    }
    .banner-icon { font-size: 34px; flex-shrink: 0; }
    .banner-text strong { display: block; font-size: 17px; color: #2D6B56; margin-bottom: 4px; }
    .banner-text p { margin: 0; font-size: 14px; color: #2F3B52; line-height: 1.6; }

    .card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px; overflow: hidden;
    }
    .card-header {
        padding: 14px 22px; background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
    }
    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-body { padding: 16px 22px; }

    .detail-row {
        display: flex; justify-content: space-between; gap: 12px;
        padding: 8px 0; border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label { color: var(--secondary-text); font-weight: 500; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; text-align: right; }
    .detail-sub { font-size: 12.5px; color: var(--secondary-text); font-weight: 400; }

    .info-card { background: #EBF2FA; border-color: rgba(62,98,145,0.2); }
    .info-card .card-body { font-size: 14px; color: #2A4A6F; line-height: 1.6; }
    .effects-list { margin: 8px 0 0 20px; padding: 0; }
    .effects-list li { margin-bottom: 4px; }

    .confirm-card { background: #FDF9EF; border-color: #E4B75B; }
    .confirm-form { display: flex; gap: 12px; flex-wrap: wrap; }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 12px 26px; border-radius: 8px;
        font-size: 15px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-approve {
        background: #7FB69E; color: white; border-color: #7FB69E;
    }
    .btn-approve:hover:not([disabled]) {
        background: #6BA68C; border-color: #6BA68C; color: white;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(127,182,158,0.3);
    }
    .btn-approve[disabled] { opacity: 0.5; cursor: not-allowed; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger  { background: #FDF0ED; border-left-color: #D08770; color: #8A4A3A; }
    .alert-warning { background: #FDF7EB; border-left-color: #E4B75B; color: #8A6D2A; }
    .alert ul { margin: 8px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .approve-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .confirm-form { flex-direction: column; }
        .confirm-form .btn { width: 100%; justify-content: center; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>