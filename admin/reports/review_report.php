<?php
// admin/reports/review_report.php - Review an internship report
// Scoped: a faculty admin can only review reports from students in
// their own faculty. The guard runs before any UPDATE.

$pageTitle = 'Review Report';
$pageSubtitle = 'Review, comment on, and mark a submitted report';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/weekly_logbook.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

$facultyScope = getFacultyScope();

$reportId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($reportId <= 0) {
    setFlash('error', 'Invalid report ID.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

// ============================================
// Load the report (LEFT JOINs so the page renders even if related rows
// are missing — student without a faculty, missing internship, etc.)
// ============================================
$report = dbFetchOne(
    "SELECT r.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            s.phone as student_phone,
            f.faculty_name,
            i.internship_id,
            i.title as internship_title,
            i.academic_year,
            i.start_date,
            i.end_date,
            i.location,
            i.supervisor_name,
            i.supervisor_email,
            e.company_name,
            e.contact_name as employer_contact
     FROM internship_reports r
     LEFT JOIN students   s ON r.student_id    = s.student_id
     LEFT JOIN faculties  f ON s.faculty_id    = f.faculty_id
     LEFT JOIN internships i ON r.internship_id = i.internship_id
     LEFT JOIN employers  e ON i.employer_id   = e.employer_id
     WHERE r.report_id = ?",
    [$reportId]
);

if (!$report) {
    setFlash('error', 'Report not found.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

if ($facultyScope !== null
    && (empty($report['faculty_id']) || (int)$report['faculty_id'] !== (int)$facultyScope)) {
    setFlash('error', 'You do not have permission to review that report.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

// ============================================
// Handle POST — mark reviewed / update remarks / revert
// ============================================
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action  = $_POST['action'] ?? '';
        $remarks = trim($_POST['admin_remarks'] ?? '');

        if ($action === 'mark_reviewed') {
            try {
                dbUpdate(
                    'internship_reports',
                    [
                        'status'        => 'reviewed',
                        'admin_remarks' => $remarks !== '' ? $remarks : null,
                    ],
                    'report_id = ?',
                    [$reportId]
                );

                logAction(
                    $_SESSION['user_id'],
                    'reviewed_report',
                    'report',
                    $reportId,
                    "Marked report as reviewed for student: {$report['student_name']}"
                );

                // Notify the student their report has been reviewed
                try {
                    if (function_exists('createNotification') && !empty($report['student_id'])) {
                        $studentUser = dbFetchOne(
                            "SELECT user_id FROM students WHERE student_id = ?",
                            [(int)$report['student_id']]
                        );
                        if ($studentUser && !empty($studentUser['user_id'])) {
                            $msg = "Your internship report '{$report['title']}' has been reviewed.";
                            if ($remarks !== '') {
                                $msg .= " Remarks: " . mb_substr($remarks, 0, 120);
                            }
                            createNotification(
                                (int)$studentUser['user_id'],
                                $msg,
                                BASE_URL . '/student/my_reports.php',
                                'success'
                            );
                        }
                    }
                } catch (Throwable $e) {
                    error_log('notify reviewed report failed: ' . $e->getMessage());
                }

                setFlash('success', 'Report marked as reviewed.');
                redirect(BASE_URL . '/admin/reports/review_report.php?id=' . $reportId);
                exit;

            } catch (Throwable $e) {
                error_log('Error marking report reviewed: ' . $e->getMessage());
                $errors[] = 'An error occurred while updating the report.';
            }

        } elseif ($action === 'save_remarks') {
            // Just update remarks, leave status alone
            try {
                dbUpdate(
                    'internship_reports',
                    ['admin_remarks' => $remarks !== '' ? $remarks : null],
                    'report_id = ?',
                    [$reportId]
                );

                logAction(
                    $_SESSION['user_id'],
                    'updated_report_remarks',
                    'report',
                    $reportId,
                    "Updated admin remarks for student: {$report['student_name']}"
                );

                setFlash('success', 'Remarks saved.');
                redirect(BASE_URL . '/admin/reports/review_report.php?id=' . $reportId);
                exit;

            } catch (Throwable $e) {
                error_log('Error saving remarks: ' . $e->getMessage());
                $errors[] = 'An error occurred while saving remarks.';
            }

        } elseif ($action === 'revert_to_submitted') {
            // Allow an admin to reopen a reviewed report
            try {
                dbUpdate(
                    'internship_reports',
                    ['status' => 'submitted'],
                    'report_id = ?',
                    [$reportId]
                );

                logAction(
                    $_SESSION['user_id'],
                    'reopened_report',
                    'report',
                    $reportId,
                    "Reverted report to submitted for student: {$report['student_name']}"
                );

                setFlash('success', 'Report reopened for review.');
                redirect(BASE_URL . '/admin/reports/review_report.php?id=' . $reportId);
                exit;

            } catch (Throwable $e) {
                error_log('Error reverting report: ' . $e->getMessage());
                $errors[] = 'An error occurred while reverting the report.';
            }
        }
    }
}

// ============================================
// Reload so the page reflects any change that just happened
// ============================================
$report = dbFetchOne(
    "SELECT r.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            s.phone as student_phone,
            f.faculty_name,
            i.internship_id,
            i.title as internship_title,
            i.academic_year,
            i.start_date,
            i.end_date,
            i.location,
            i.supervisor_name,
            i.supervisor_email,
            e.company_name,
            e.contact_name as employer_contact
     FROM internship_reports r
     LEFT JOIN students   s ON r.student_id    = s.student_id
     LEFT JOIN faculties  f ON s.faculty_id    = f.faculty_id
     LEFT JOIN internships i ON r.internship_id = i.internship_id
     LEFT JOIN employers  e ON i.employer_id   = e.employer_id
     WHERE r.report_id = ?",
    [$reportId]
);

$isWeeklyLogbook = isWeeklyLogbookReport($report);
$filePath = !empty($report['file_path'])
    ? REPORT_UPLOAD_PATH . ($isWeeklyLogbook ? '/weekly-logbooks/' : '/') . basename($report['file_path'])
    : null;
$fileExists = $filePath && file_exists($filePath);
$fileExt = $fileExists ? strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) : '';
$fileSize = $fileExists ? filesize($filePath) : 0;

// Public URL for preview links — fall back to BASE_URL if PUBLIC_URL isn't defined
$publicUrl = defined('PUBLIC_URL') ? PUBLIC_URL : BASE_URL . '/public';

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="review-report-page">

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

    <!-- Top Actions -->
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php" class="btn btn-secondary">
            ← Back to List
        </a>
        <?php if ($fileExists): ?>
            <a href="<?php echo BASE_URL; ?>/admin/reports/download_report.php?id=<?php echo (int)$reportId; ?>"
               class="btn btn-success">
                 Download Report
            </a>
        <?php endif; ?>
    </div>

    <!-- Status Banner -->
    <div class="status-banner <?php echo htmlspecialchars($report['status']); ?>">
        <div class="banner-icon">
            <?php echo $report['status'] === 'reviewed' ? '' : ''; ?>
        </div>
        <div class="banner-content">
            <div class="banner-title">
                Status: <?php echo ucfirst(htmlspecialchars($report['status'])); ?>
            </div>
            <div class="banner-subtitle">
                Submitted on <?php echo htmlspecialchars(formatDateTime($report['submission_date'])); ?>
                <?php if ($report['status'] === 'reviewed'): ?>
                    · Reviewed
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Report Details -->
    <div class="details-grid">

        <!-- Student -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">‍ Student</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['student_name'] ?? '—'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student No.</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['student_number'] ?? '—'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['course'] ?? '—'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['faculty_name'] ?? '—'); ?></span>
                </div>
                <?php if (!empty($report['student_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($report['student_email']); ?>">
                            <?php echo htmlspecialchars($report['student_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($report['student_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['student_phone']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Internship -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Internship</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Title</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['internship_title'] ?? '—'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['company_name'] ?? '—'); ?></span>
                </div>
                <?php if (!empty($report['location'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['location']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($report['start_date']) && !empty($report['end_date'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Period</span>
                    <span class="detail-value">
                        <?php echo htmlspecialchars(formatDate($report['start_date'])); ?>
                        –
                        <?php echo htmlspecialchars(formatDate($report['end_date'])); ?>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($report['academic_year'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['academic_year']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($report['supervisor_name'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['supervisor_name']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($report['supervisor_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($report['supervisor_email']); ?>">
                            <?php echo htmlspecialchars($report['supervisor_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Report File -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Report File</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Title</span>
                    <span class="detail-value"><?php echo htmlspecialchars($report['title'] ?? '—'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Submitted</span>
                    <span class="detail-value">
                        <?php echo htmlspecialchars(!empty($report['submission_date']) ? formatDateTime($report['submission_date']) : '—'); ?>
                    </span>
                </div>
                <?php if ($fileExists): ?>
                    <div class="detail-row">
                        <span class="detail-label">File</span>
                        <span class="detail-value"><?php echo htmlspecialchars($report['file_path']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Size</span>
                        <span class="detail-value">
                            <?php echo htmlspecialchars(function_exists('getFileSize') ? getFileSize($fileSize) : round($fileSize / 1024) . ' KB'); ?>
                        </span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Preview</span>
                        <span class="detail-value">
                            <?php if ($isWeeklyLogbook): ?>
                                <a href="<?php echo BASE_URL; ?>/admin/reports/view_report.php?id=<?php echo (int)$reportId; ?>"
                                   class="btn btn-sm btn-secondary">Read Online</a>
                            <?php elseif ($fileExt === 'pdf'): ?>
                                <a href="<?php echo htmlspecialchars($publicUrl); ?>/uploads/reports/<?php echo rawurlencode($report['file_path']); ?>"
                                   target="_blank" rel="noopener"
                                   class="btn btn-sm btn-secondary">
                                     Open in new tab
                                </a>
                            <?php elseif (in_array($fileExt, ['doc', 'docx'], true)): ?>
                                <span class="text-muted">Word document — download to view</span>
                            <?php else: ?>
                                <a href="<?php echo htmlspecialchars($publicUrl); ?>/uploads/reports/<?php echo rawurlencode($report['file_path']); ?>"
                                   target="_blank" rel="noopener"
                                   class="btn btn-sm btn-secondary">
                                     Open
                                </a>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php else: ?>
                    <div class="detail-row">
                        <span class="detail-label">File</span>
                        <span class="detail-value text-danger">Not available on the server</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Current Remarks -->
        <?php if (!empty($report['admin_remarks'])): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Current Admin Remarks</h3>
            </div>
            <div class="card-body">
                <div class="remarks-readonly">
                    <?php echo nl2br(htmlspecialchars($report['admin_remarks'])); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Review Action -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Review Decision</h3>
            <span class="card-subtitle">Add remarks and mark the report as reviewed</span>
        </div>
        <div class="card-body">
            <form method="POST" action="" class="review-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="<?php echo $report['status'] === 'reviewed' ? 'save_remarks' : 'mark_reviewed'; ?>">

                <div class="form-group">
                    <label class="form-label" for="admin_remarks">Admin Remarks</label>
                    <textarea id="admin_remarks"
                              name="admin_remarks"
                              class="form-control"
                              rows="5"
                              placeholder="Optional comments visible to the student (e.g. report accepted, points to address, follow-up needed…)"><?php echo htmlspecialchars($report['admin_remarks'] ?? ''); ?></textarea>
                    <div class="form-hint">
                        The student will see these remarks alongside the report in their portal.
                    </div>
                </div>

                <div class="form-actions">
                    <?php if ($report['status'] !== 'reviewed'): ?>
                        <button type="submit" class="btn btn-primary">
                             Mark as Reviewed
                        </button>
                    <?php else: ?>
                        <button type="submit" class="btn btn-primary">
                             Save Remarks
                        </button>
                        <button type="button"
                                class="btn btn-secondary"
                                onclick="revertReport()">
                            ↩ Reopen for Review
                        </button>
                    <?php endif; ?>
                    <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php" class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>

            <?php if ($report['status'] === 'reviewed'): ?>
            <form id="revertForm" method="POST" action="" style="display:none;">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="revert_to_submitted">
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .review-report-page { max-width: 1100px; margin: 0 auto; }

    .page-actions-top {
        display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;
    }

    .status-banner {
        display: flex; align-items: center; gap: 16px;
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 24px; border-left: 4px solid transparent;
    }
    .status-banner.submitted { background: #FDF7EB; border-left-color: #E4B75B; }
    .status-banner.reviewed  { background: #EDF7F3; border-left-color: #7FB69E; }
    .banner-icon { font-size: 32px; flex-shrink: 0; }
    .banner-content { flex: 1; }
    .banner-title { font-size: 18px; font-weight: 700; color: var(--primary-text); }
    .banner-subtitle { font-size: 14px; color: var(--secondary-text); margin-top: 2px; }

    .details-grid {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 20px; margin-bottom: 20px;
    }

    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px; overflow: hidden;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 14px 20px; border-bottom: 1px solid var(--border-color);
        background: var(--page-bg); flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 12px; color: var(--secondary-text); }
    .card-body { padding: 14px 20px; }

    .detail-row {
        display: flex; padding: 6px 0;
        border-bottom: 1px solid var(--border-color); font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label {
        min-width: 140px; color: var(--secondary-text);
        font-weight: 500; flex-shrink: 0;
    }
    .detail-value { color: var(--primary-text); font-weight: 500; }
    .detail-value a { color: var(--accent-color); text-decoration: none; }
    .detail-value a:hover { text-decoration: underline; }
    .text-muted { color: var(--secondary-text); font-weight: 400; }
    .text-danger { color: var(--danger); }

    .remarks-readonly {
        background: var(--page-bg); border-radius: 8px;
        padding: 14px 16px; font-size: 14px;
        line-height: 1.7; color: var(--primary-text);
        border: 1px solid var(--border-color);
    }

    .review-form { display: flex; flex-direction: column; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }
    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        transition: all 0.2s ease; background: white;
        color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    textarea.form-control { resize: vertical; font-family: inherit; }

    .form-actions {
        display: flex; gap: 12px; padding-top: 12px;
        border-top: 1px solid var(--border-color); flex-wrap: wrap;
    }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 22px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-success   { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; border-color: #6BA68C; }
    .btn-sm { padding: 6px 14px; font-size: 12px; }

    .alert {
        padding: 14px 18px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
    }
    .alert-success { background: #EDF7F3; border-left-color: var(--success); color: #2D6B56; }
    .alert-danger  { background: #FDF0ED; border-left-color: var(--danger);  color: #8A4A3A; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 22px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }
    .alert-content p { margin: 4px 0 0 0; }

    @media (max-width: 1024px) {
        .details-grid { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .detail-row { flex-direction: column; gap: 2px; }
        .detail-label { min-width: auto; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<script>
function revertReport() {
    if (!confirm('Reopen this report for review? The status will go back to "submitted".')) return;
    document.getElementById('revertForm').submit();
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>