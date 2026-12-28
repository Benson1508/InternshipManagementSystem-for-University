<?php
$pageTitle = 'My Weekly Logbooks';
$pageSubtitle = 'Review submitted weeks and download them together for report writing';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$logbookStudent = dbFetchOne(
    'SELECT student_id FROM students WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$logbookStudent) {
    setFlash('error', 'Student profile not found. Please contact an administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$reports = dbFetchAll(
    "SELECT r.report_id, r.internship_id, r.student_id, r.title,
            r.report_type, r.file_path, r.submission_date, r.status,
            i.title AS internship_title, i.start_date, i.end_date,
            e.company_name
     FROM internship_reports r
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE r.student_id = ?
       AND i.student_id = ?
       AND i.is_deleted = 0
       AND r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
     ORDER BY i.start_date DESC, i.internship_id DESC,
              CAST(SUBSTRING_INDEX(r.title, ' ', -1) AS UNSIGNED) ASC,
              r.submission_date ASC, r.report_id ASC",
    [(int)$logbookStudent['student_id'], (int)$logbookStudent['student_id']]
);

$logbooksByInternship = [];
foreach ($reports as $report) {
    if (!isWeeklyLogbookReport($report)) {
        continue;
    }

    $internshipId = (int)$report['internship_id'];
    if (!isset($logbooksByInternship[$internshipId])) {
        $logbooksByInternship[$internshipId] = [
            'internship_title' => $report['internship_title'],
            'company_name' => $report['company_name'],
            'start_date' => $report['start_date'],
            'end_date' => $report['end_date'],
            'reports' => [],
        ];
    }
    $logbooksByInternship[$internshipId]['reports'][] = $report;
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="my-logbooks-page">
    <section class="card logbooks-intro">
        <div class="card-body">
            <p>Your submitted weekly logbooks are saved here, including logbooks from completed internships. Download all weeks for an internship as one PDF when preparing your final report.</p>
        </div>
    </section>

    <?php if (!$logbooksByInternship): ?>
        <section class="card empty-state">
            <div class="card-body">
                <h2>No weekly logbooks submitted yet</h2>
                <p>After you submit weekly logbooks, they will appear here for review and PDF download.</p>
                <a href="<?php echo BASE_URL; ?>/student/weekly_logbook.php" class="btn btn-primary">Open Weekly Logbook</a>
            </div>
        </section>
    <?php else: ?>
        <?php foreach ($logbooksByInternship as $internshipId => $internship): ?>
            <section class="card logbook-archive-card">
                <div class="card-header">
                    <div>
                        <h2><?php echo htmlspecialchars($internship['internship_title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                        <p><?php echo htmlspecialchars($internship['company_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <a
                        href="<?php echo BASE_URL; ?>/student/download_weekly_logbooks.php?internship_id=<?php echo (int)$internshipId; ?>"
                        class="btn btn-primary"
                    >Download all <?php echo count($internship['reports']); ?> weeks as PDF</a>
                </div>
                <div class="card-body">
                    <p class="logbook-archive-dates">
                        Internship dates:
                        <?php echo htmlspecialchars(formatDate($internship['start_date'], 'd M Y'), ENT_QUOTES, 'UTF-8'); ?>
                        – <?php echo htmlspecialchars(formatDate($internship['end_date'], 'd M Y'), ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                    <h3>Saved weeks</h3>
                    <ul class="logbook-archive-list">
                        <?php foreach ($internship['reports'] as $report): ?>
                            <li>
                                <a href="<?php echo BASE_URL; ?>/student/view_weekly_logbook.php?id=<?php echo (int)$report['report_id']; ?>">
                                    <?php echo htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                                <span>
                                    Submitted <?php echo htmlspecialchars(formatDate($report['submission_date'], 'd M Y'), ENT_QUOTES, 'UTF-8'); ?>
                                    · <?php echo htmlspecialchars(ucfirst($report['status']), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<style>
.my-logbooks-page{max-width:1050px;margin:0 auto}
.logbooks-intro{margin-bottom:1.25rem}
.logbook-archive-card{margin-bottom:1.25rem}
.logbook-archive-card .card-header{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap}
.logbook-archive-card .card-header h2{margin:0 0 .25rem}
.logbook-archive-card .card-header p,.logbook-archive-dates{color:var(--secondary-text);margin:0}
.logbook-archive-card .card-body h3{margin:1.25rem 0 .5rem}
.logbook-archive-list{list-style:none;padding:0;margin:0}
.logbook-archive-list li{display:flex;justify-content:space-between;gap:1rem;padding:.75rem 0;border-bottom:1px solid var(--border-color)}
.logbook-archive-list li:last-child{border-bottom:0}
.logbook-archive-list span{color:var(--secondary-text);font-size:.9rem}
@media(max-width:640px){.logbook-archive-list li{display:block}.logbook-archive-list span{display:block;margin-top:.25rem}.logbook-archive-card .card-header .btn{width:100%;justify-content:center}}
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
