<?php
// student/submit_report.php - Submit internship report

// Define page title
$pageTitle = 'Submit Report';
$pageSubtitle = 'Upload your internship report for review';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions (1 directory level up)
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';

// Get student details
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, email, phone, faculty_id 
     FROM students 
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$studentId = $student['student_id'];

$currentPeriod = getCurrentInternshipPeriod();
$today = date('Y-m-d');
$sharedPeriodStarted = $currentPeriod
    && !empty($currentPeriod['started_at'])
    && isset($currentPeriod['start_date'], $currentPeriod['end_date'])
    && validateDate($currentPeriod['start_date'])
    && validateDate($currentPeriod['end_date'])
    && $currentPeriod['start_date'] <= $today
    && $currentPeriod['end_date'] >= $today;
$internshipAvailabilityCondition = $sharedPeriodStarted
    ? "(i.status IN ('in_progress', 'active', 'approved')
        OR (i.status = 'pending' AND i.start_date <= CURDATE() AND i.end_date >= CURDATE()))"
    : "i.status IN ('in_progress', 'active', 'approved')";

// Get active internships for the student
$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.start_date, i.end_date, 
            e.company_name, i.supervisor_name
     FROM internships i
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND {$internshipAvailabilityCondition} AND i.is_deleted = 0
     ORDER BY (i.start_date <= CURDATE() AND i.end_date >= CURDATE()) DESC,
              i.start_date DESC, i.internship_id DESC",
    [$studentId]
);

// Flag to track whether student has eligible internships
$activeInternship = $internships[0] ?? null;
$hasActiveInternship = $activeInternship !== null;

// Initialize variables
$errors = [];
$success = false;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasActiveInternship) {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $internship_id = (int)$activeInternship['internship_id'];
        $title = trim($_POST['title'] ?? '');
        $report_type = trim($_POST['report_type'] ?? '');
        
        // Validation
        if (empty($title)) {
            $errors[] = 'Report title is required.';
        } elseif (strlen($title) < 5) {
            $errors[] = 'Title must be at least 5 characters long.';
        }
        
        if (empty($report_type)) {
            $errors[] = 'Please select a report type.';
        }
        
        // Check if internship belongs to student
        if (empty($errors)) {
            $verify = dbFetchOne(
                "SELECT i.internship_id FROM internships i
                 WHERE i.internship_id = ? AND i.student_id = ?
                   AND {$internshipAvailabilityCondition}
                   AND i.is_deleted = 0",
                [$internship_id, $studentId]
            );
            if (!$verify) {
                $errors[] = 'Invalid internship selected.';
            }
        }
        
        // Check file upload
        if (empty($errors) && (!isset($_FILES['report_file']) || $_FILES['report_file']['error'] === UPLOAD_ERR_NO_FILE)) {
            $errors[] = 'Please select a file to upload.';
        }
        
        // If no errors, process upload
        if (empty($errors)) {
            $uploadResult = uploadFile($_FILES['report_file'], REPORT_UPLOAD_PATH, 'report_' . ($student['student_number'] ?? $studentId));
            
            if (!$uploadResult['success']) {
                $errors = array_merge($errors, $uploadResult['errors']);
            } else {
                try {
                    dbBeginTransaction();
                    
                    $reportData = [
                        'internship_id' => $internship_id,
                        'student_id' => $studentId,
                        'title' => $title,
                        'report_type' => $report_type,
                        'file_path' => $uploadResult['filename'],
                        'submission_date' => date('Y-m-d H:i:s'),
                        'status' => 'submitted'
                    ];
                    
                    $reportId = dbInsert('internship_reports', $reportData);
                    
                    if (!$reportId) {
                        throw new Exception('Failed to save report record.');
                    }
                    
                    logAction(
                        $_SESSION['user_id'],
                        'submitted_report',
                        'report',
                        $reportId,
                        "Submitted report: {$title} for internship ID: {$internship_id}"
                    );
                    
                    dbCommit();
                    
                    $success = true;
                    
                    if (function_exists('notifyReportSubmitted')) {
                        notifyReportSubmitted($reportId, $studentId);
                    }
                    
                    setFlash('success', 'Report submitted successfully! It is now pending review.');
                    $_POST = [];
                    
                } catch (Exception $e) {
                    dbRollback();
                    if (isset($uploadResult['path']) && file_exists($uploadResult['path'])) {
                        unlink($uploadResult['path']);
                    }
                    $errors[] = 'An error occurred while submitting the report: ' . $e->getMessage();
                    error_log('Error submitting report: ' . $e->getMessage());
                }
            }
        }
    }
}

// Get report types
$reportTypes = [
    'mid' => 'Mid-Internship Report',
    'final' => 'Final Internship Report',
    'other' => 'Other Report'
];

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="submit-report-page">
    
    <!-- Warning State: No Active Internship -->
    <?php if (!$hasActiveInternship): ?>
        <div class="alert alert-danger" style="background: #FFFBEB; border-left-color: #F59E0B; color: #92400E;">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>No Active Internship Found</strong>
                    <p>You currently do not have an ongoing or active internship linked to your account. Reports can only be submitted for active placements.</p>
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/student/dashboard.php" class="btn btn-secondary btn-sm">
                            Return to Dashboard
                        </a>
                        <a href="<?php echo BASE_URL; ?>/student/internships.php" class="btn btn-primary btn-sm">
                            View Internships
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Report submitted successfully!</strong>
                    <p>Your report has been uploaded and is pending review by the administrator.</p>
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/student/my_reports.php" class="btn btn-primary btn-sm">
                            View My Reports
                        </a>
                        <a href="<?php echo BASE_URL; ?>/student/submit_report.php" class="btn btn-secondary btn-sm">
                            Submit Another
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Submit Report Form -->
    <?php if (!$success && $hasActiveInternship): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Submit Internship Report</h3>
            <span class="card-subtitle">Upload your internship report for review</span>
        </div>
        
        <form method="POST" action="" class="report-form" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            
            <div class="form-row">
                <div class="form-group">
                    <div class="form-label">Current Internship</div>
                    <div class="form-control" role="status" style="height:auto;min-height:44px;">
                        <?php echo htmlspecialchars($activeInternship['title'], ENT_QUOTES, 'UTF-8'); ?>
                        — <?php echo htmlspecialchars($activeInternship['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <div class="form-hint">Your report will be linked to this internship automatically.</div>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="report_type">
                        Report Type <span class="required">*</span>
                    </label>
                    <select id="report_type" name="report_type" class="form-control" required>
                        <option value="">Select report type...</option>
                        <?php foreach ($reportTypes as $value => $label): ?>
                            <option value="<?php echo $value; ?>" 
                                    <?php echo (isset($_POST['report_type']) && $_POST['report_type'] == $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="title">
                    Report Title <span class="required">*</span>
                </label>
                <input type="text" 
                       id="title" 
                       name="title" 
                       class="form-control"
                       value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                       placeholder="e.g., Software Development Internship Report"
                       required>
                <div class="form-hint">Give your report a descriptive title</div>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="report_file">
                    Upload Report File <span class="required">*</span>
                </label>
                <input type="file" 
                       id="report_file" 
                       name="report_file" 
                       class="form-control-file"
                       accept=".pdf,.doc,.docx"
                       required>
                <div class="form-hint">Allowed formats: PDF, DOC, DOCX. Max size: 5MB.</div>
            </div>
            
            <div class="guidelines-box">
                <h4> Report Guidelines</h4>
                <ul>
                    <li><strong>Mid-Internship Report:</strong> Progress, achievements, and challenges faced so far</li>
                    <li><strong>Final Internship Report:</strong> Comprehensive overview of your internship experience</li>
                    <li><strong>Other Report:</strong> Additional required reports</li>
                    <li>Ensure clear formatting with name, student ID, and title inside the document</li>
                </ul>
            </div>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Submit Report
                </button>
                <a href="<?php echo BASE_URL; ?>/student/dashboard.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
    <?php endif; ?>
    
    <div class="info-card">
        <div class="info-icon"></div>
        <div class="info-content">
            <h4>About Report Submission</h4>
            <ul>
                <li>Submit reports for active internships</li>
                <li>Reports undergo review by course coordinators/administrators</li>
                <li>Ensure files do not exceed maximum upload sizes</li>
            </ul>
        </div>
    </div>
</div>

<style>
    .submit-report-page { max-width: 800px; margin: 0 auto; }
    .report-form { display: flex; flex-direction: column; gap: 16px; }
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger, #dc2626); }
    .form-hint { font-size: 12px; color: var(--secondary-text, #64748b); margin-top: 2px; }
    .form-control { padding: 10px 14px; border: 1px solid var(--border-color, #cbd5e1); border-radius: 8px; font-size: 14px; width: 100%; }
    .form-control:focus { outline: none; border-color: var(--accent-color, #2563eb); }
    .form-control-file { display: block; padding: 8px 0; font-size: 14px; cursor: pointer; width: 100%; }
    .guidelines-box { padding: 16px 20px; background: #EBF2FA; border-radius: 8px; border: 1px solid rgba(62, 98, 145, 0.2); }
    .guidelines-box h4 { font-size: 15px; font-weight: 600; margin: 0 0 8px 0; }
    .guidelines-box ul { margin: 0; padding-left: 20px; font-size: 14px; }
    .card { background: var(--card-bg, #ffffff); border-radius: 12px; border: 1px solid var(--border-color, #e2e8f0); padding: 20px 24px; margin-bottom: 20px; }
    .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid var(--border-color, #e2e8f0); }
    .card-title { font-size: 16px; font-weight: 600; margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text, #64748b); }
    .form-actions { display: flex; gap: 12px; padding-top: 16px; border-top: 1px solid var(--border-color, #e2e8f0); }
    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 24px; border-radius: 8px; font-size: 14px; font-weight: 500; text-decoration: none; border: 1px solid transparent; cursor: pointer; }
    .btn-primary { background: var(--accent-color, #2563eb); color: white; }
    .btn-secondary { background: var(--page-bg, #f8fafc); color: var(--primary-text, #1e293b); border-color: var(--border-color, #cbd5e1); }
    .btn-sm { padding: 6px 14px; font-size: 12px; }
    .alert { padding: 16px 20px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid transparent; }
    .alert-success { background: #EDF7F3; border-left-color: #10B981; color: #065F46; }
    .alert-danger { background: #FDF0ED; border-left-color: #EF4444; color: #991B1B; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-actions { display: flex; gap: 10px; margin-top: 12px; }
    .info-card { display: flex; align-items: flex-start; gap: 14px; background: #EBF2FA; border-radius: 12px; padding: 16px 20px; border: 1px solid rgba(62, 98, 145, 0.2); }
    .info-icon { font-size: 24px; flex-shrink: 0; }
    .info-content h4 { font-size: 15px; font-weight: 600; margin: 0 0 6px 0; }
    .info-content ul { margin: 0; padding-left: 20px; font-size: 14px; }
    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>