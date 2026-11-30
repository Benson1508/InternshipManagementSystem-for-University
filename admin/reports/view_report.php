<?php
// admin/reports/view_report.php - View report metadata (read-only)
// Scoped: faculty admin can only view reports from their faculty.

$pageTitle = 'View Report';
$pageSubtitle = 'Report details and download';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/weekly_logbook.php';

$facultyScope = getFacultyScope();

$reportId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($reportId <= 0) {
    setFlash('error', 'Invalid report ID.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

// ============================================
// Load the report + related rows.
// LEFT JOINs so the page still renders if any of the related
// records are missing or soft-deleted (student without a faculty,
// missing internship, etc.).
// ============================================
$report = dbFetchOne(
    "SELECT r.*,
            s.full_name   AS student_name,
            s.student_number,
            s.registration_number,
            s.course,
            s.faculty_id,
            s.email       AS student_email,
            f.faculty_name,
            i.internship_id,
            i.title       AS internship_title,
            i.start_date,
            i.end_date,
            i.supervisor_name,
            i.supervisor_email,
            i.academic_year,
            e.company_name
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
    setFlash('error', 'You do not have permission to view that report.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

// Small safe-accessor so the template stays readable
$v = function ($key, $default = '—') use ($report) {
    $val = $report[$key] ?? null;
    return ($val === null || $val === '') ? $default : $val;
};
$weeklyLogbook = isWeeklyLogbookReport($report) ? readWeeklyLogbookData($report) : null;

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="view-report-page">
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/admin/reports/list_reports.php" class="btn btn-secondary">
            ← Back to List
        </a>
        <?php if (!empty($report['file_path'])): ?>
            <a href="<?php echo BASE_URL; ?>/admin/reports/download_report.php?id=<?php echo (int)$reportId; ?>"
               class="btn btn-success">
                 <?php echo isWeeklyLogbookReport($report) ? 'Download Logbook' : 'Download Report'; ?>
            </a>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> <?php echo htmlspecialchars($v('title', 'Untitled report')); ?></h3>
            <span class="card-subtitle">
                <?php echo htmlspecialchars($v('internship_title', 'Internship')); ?>
            </span>
        </div>
        <div class="card-body">

            <div class="detail-row">
                <span class="detail-label">Student</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('student_name')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Student No.</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('student_number')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Course</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('course')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Faculty</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('faculty_name')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Company</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('company_name')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Supervisor</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('supervisor_name')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Academic Year</span>
                <span class="detail-value"><?php echo htmlspecialchars($v('academic_year')); ?></span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Submitted</span>
                <span class="detail-value">
                    <?php
                    echo !empty($report['submission_date'])
                        ? htmlspecialchars(formatDateTime($report['submission_date']))
                        : '—';
                    ?>
                </span>
            </div>

            <div class="detail-row">
                <span class="detail-label">Status</span>
                <span class="detail-value">
                    <?php echo htmlspecialchars(ucfirst($v('status', 'unknown'))); ?>
                </span>
            </div>

            <?php if (!empty($report['admin_remarks'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Remarks</span>
                    <span class="detail-value">
                        <?php echo nl2br(htmlspecialchars($report['admin_remarks'])); ?>
                    </span>
                </div>
            <?php endif; ?>

        </div>
        <?php if (isWeeklyLogbookReport($report) && $weeklyLogbook): ?>
            <div class="card weekly-logbook-content">
                <div class="card-header">
                    <h3 class="card-title">Weekly Logbook Contents</h3>
                </div>
                <div class="card-body">
                    <div class="detail-row"><span class="detail-label">Date</span><span class="detail-value"><?php echo htmlspecialchars(formatDate($weeklyLogbook['record_date'] ?? '', 'j F, Y')); ?></span></div>
                    <div class="detail-row"><span class="detail-label">Week</span><span class="detail-value"><?php echo (int)($weeklyLogbook['week_number'] ?? 0); ?></span></div>
                    <?php echo renderWeeklyLogbookSections($weeklyLogbook); ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    .view-report-page { max-width: 900px; margin: 0 auto; }
    .page-actions-top { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
    .card { background: var(--card-bg); border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 1px 3px rgba(0,0,0,0.06); overflow: hidden; }
    .card-header { padding: 16px 20px; border-bottom: 1px solid var(--border-color); background: var(--page-bg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }
    .card-body { padding: 16px 20px; }
    .detail-row { display: flex; padding: 8px 0; border-bottom: 1px solid var(--border-color); font-size: 14px; }
    .detail-row:last-child { border-bottom: none; }
    .detail-label { min-width: 140px; color: var(--secondary-text); font-weight: 500; }
    .detail-value { color: var(--primary-text); font-weight: 500; }
    .weekly-logbook-content { margin-top: 18px; }
    .weekly-logbook-content .weekly-logbook-section { margin: 24px 0; }
    .weekly-logbook-content .weekly-logbook-section h2 { color: var(--accent-color); font-size: 17px; }
    .weekly-logbook-content .weekly-logbook-answer { margin: 18px 0; }
    .weekly-logbook-content .weekly-logbook-answer h3 { font-size: 14px; }
    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; border-radius: 8px; font-size: 14px; font-weight: 500; text-decoration: none; border: 1px solid transparent; cursor: pointer; transition: all 0.2s ease; font-family: inherit; line-height: 1.4; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-success { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; }
    @media (max-width: 768px) {
        .detail-row { flex-direction: column; gap: 2px; }
        .detail-label { min-width: auto; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>