<?php
// supervisor/download_weekly_logbook.php - Download a logbook for an assigned student.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$reportId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$report = dbFetchOne(
    "SELECT r.*, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, i.title AS internship_title,
            i.start_date, i.end_date, e.company_name
     FROM internship_reports r
     JOIN students s ON s.student_id = r.student_id
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
       AND sa.supervisor_id = (SELECT supervisor_id FROM university_supervisors WHERE user_id = ?)
       AND sa.status = 'active'
     WHERE r.report_id = ? AND i.is_deleted = 0",
    [(int)$_SESSION['user_id'], $reportId]
);
$logbook = $report ? readWeeklyLogbookData($report) : null;

if (!$report || !$logbook) {
    setFlash('error', 'Weekly logbook not found or it is not assigned to you.');
    redirect(BASE_URL . '/supervisor/weekly_logbooks.php');
    exit;
}

logAction((int)$_SESSION['user_id'], 'downloaded_weekly_logbook', 'report', $reportId, 'Downloaded assigned student weekly logbook.');
$week = max(1, (int)($logbook['week_number'] ?? 1));
header('Content-Type: text/html; charset=utf-8');
header('Content-Disposition: attachment; filename="weekly-logbook-week-' . $week . '.html"');
echo weeklyLogbookDocumentHtml($report, $logbook);
exit;
