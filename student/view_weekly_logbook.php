<?php
// student/view_weekly_logbook.php - Read or download one of the student's weekly logbooks.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$reportId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$report = dbFetchOne(
    "SELECT r.*, s.full_name AS student_name, s.student_number,
            s.registration_number, i.title AS internship_title,
            i.start_date, i.end_date, e.company_name
     FROM internship_reports r
     JOIN students s ON s.student_id = r.student_id
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE r.report_id = ? AND s.user_id = ?",
    [$reportId, (int)$_SESSION['user_id']]
);
$logbook = $report ? readWeeklyLogbookData($report) : null;

if (!$report || !$logbook) {
    setFlash('error', 'Weekly logbook not found or is unavailable.');
    redirect(BASE_URL . '/student/my_reports.php');
    exit;
}

if (isset($_GET['download']) && $_GET['download'] === '1') {
    logAction((int)$_SESSION['user_id'], 'downloaded_weekly_logbook', 'report', $reportId, 'Downloaded own weekly logbook.');
    $week = max(1, (int)($logbook['week_number'] ?? 1));
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="weekly-logbook-week-' . $week . '.html"');
    echo weeklyLogbookDocumentHtml($report, $logbook);
    exit;
}

$pageTitle = $report['title'];
$pageSubtitle = 'Your submitted weekly internship logbook';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="weekly-logbook-view">
    <div class="page-actions">
        <a href="<?php echo BASE_URL; ?>/student/my_reports.php" class="btn btn-secondary">Back to My Reports</a>
        <a href="<?php echo BASE_URL; ?>/student/view_weekly_logbook.php?id=<?php echo $reportId; ?>&download=1" class="btn btn-primary">Download Logbook</a>
    </div>
    <article class="card">
        <header class="card-header"><h1>Log Book - Periodic Record and Analysis</h1></header>
        <div class="card-body">
            <div class="logbook-meta">
                <div><strong>Name:</strong> <?php echo htmlspecialchars($report['student_name']); ?></div>
                <div><strong>Reg. No:</strong> <?php echo htmlspecialchars($report['registration_number']); ?></div>
                <div><strong>Company:</strong> <?php echo htmlspecialchars($report['company_name']); ?></div>
                <div><strong>Date:</strong> <?php echo htmlspecialchars(formatDate($logbook['record_date'] ?? '', 'j F, Y')); ?></div>
                <div><strong>Week No:</strong> <?php echo (int)($logbook['week_number'] ?? 0); ?></div>
                <div><strong>Internship:</strong> <?php echo htmlspecialchars($report['internship_title']); ?></div>
            </div>
            <?php echo renderWeeklyLogbookSections($logbook); ?>
        </div>
    </article>
</div>

<style>
.weekly-logbook-view{max-width:900px;margin:0 auto}.page-actions{display:flex;justify-content:flex-end;gap:10px;margin-bottom:16px;flex-wrap:wrap}
.card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:12px;overflow:hidden}.card-header{padding:18px 22px;border-bottom:1px solid var(--border-color);background:var(--page-bg)}
.card-header h1{font-size:22px;margin:0;color:var(--primary-text)}.card-body{padding:22px}
.logbook-meta{display:grid;grid-template-columns:1fr 1fr;gap:10px 24px;margin-bottom:26px;padding-bottom:18px;border-bottom:1px solid var(--border-color)}
.weekly-logbook-section{margin:24px 0}.weekly-logbook-section h2{font-size:18px;color:var(--accent-color);border-bottom:1px solid var(--border-color);padding-bottom:8px}
.weekly-logbook-answer{margin:18px 0}.weekly-logbook-answer h3{font-size:14px;margin:0 0 8px;color:var(--primary-text)}.weekly-logbook-answer p{line-height:1.65;color:var(--primary-text);margin:0}
.weekly-logbook-empty{color:var(--secondary-text);font-style:italic}.btn{display:inline-flex;padding:9px 14px;border-radius:7px;text-decoration:none;font-weight:600}
.btn-primary{background:var(--accent-color);color:#fff}.btn-secondary{background:var(--page-bg);color:var(--primary-text);border:1px solid var(--border-color)}
@media(max-width:640px){.logbook-meta{grid-template-columns:1fr}.card-body{padding:16px}}
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
