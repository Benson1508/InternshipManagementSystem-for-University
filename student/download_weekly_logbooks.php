<?php
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$logbookStudent = dbFetchOne(
    'SELECT student_id, full_name, student_number, registration_number
     FROM students WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$logbookStudent) {
    setFlash('error', 'Student profile not found. Please contact an administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = (int)$logbookStudent['student_id'];
$internshipId = isset($_GET['internship_id']) ? (int)$_GET['internship_id'] : 0;
$archiveUrl = BASE_URL . '/student/my_logbooks.php';

$internship = dbFetchOne(
    "SELECT i.internship_id, i.title AS internship_title, i.start_date, i.end_date,
            e.company_name
     FROM internships i
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE i.internship_id = ? AND i.student_id = ? AND i.is_deleted = 0",
    [$internshipId, $studentId]
);

if (!$internship) {
    setFlash('error', 'Internship not found.');
    redirect($archiveUrl);
    exit;
}

$reports = dbFetchAll(
    "SELECT r.report_id, r.internship_id, r.student_id, r.title,
            r.report_type, r.file_path, r.submission_date
     FROM internship_reports r
     WHERE r.student_id = ?
       AND r.internship_id = ?
       AND r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
     ORDER BY CAST(SUBSTRING_INDEX(r.title, ' ', -1) AS UNSIGNED) ASC,
              r.submission_date ASC, r.report_id ASC",
    [$studentId, $internshipId]
);

$weeklyReports = [];
foreach ($reports as $report) {
    if (isWeeklyLogbookReport($report)) {
        $weeklyReports[] = $report;
    }
}

if (!$weeklyReports) {
    setFlash('error', 'No submitted weekly logbooks were found for this internship.');
    redirect($archiveUrl);
    exit;
}

$logbooks = [];
foreach ($weeklyReports as $report) {
    $data = readWeeklyLogbookData($report);
    if (!$data) {
        error_log('Weekly logbook compilation could not read report ' . (int)$report['report_id'] . '.');
        setFlash('error', 'A saved weekly logbook is missing or unreadable, so the complete PDF could not be created. Please contact your administrator.');
        redirect($archiveUrl);
        exit;
    }
    $logbooks[] = ['report' => $report, 'data' => $data];
}

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    setFlash('error', 'PDF generation is unavailable. Please contact your administrator.');
    redirect($archiveUrl);
    exit;
}
require_once $autoload;

if (!class_exists('\Dompdf\Dompdf')) {
    setFlash('error', 'PDF generation is unavailable. Please contact your administrator.');
    redirect($archiveUrl);
    exit;
}

$html = '<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
@page{margin:18mm 16mm}
body{font-family:"DejaVu Sans",sans-serif;color:#253247;font-size:10.5px;line-height:1.55}
h1{color:#294e78;font-size:22px;margin:0 0 8px}
h2{color:#294e78;font-size:17px;margin:0 0 12px;border-bottom:1px solid #dce2e9;padding-bottom:7px}
h3{font-size:12px;margin:0 0 6px}
.document-heading{margin-bottom:22px;padding-bottom:14px;border-bottom:2px solid #294e78}
.document-meta{display:table;width:100%;margin:14px 0 24px}
.document-meta div{display:table-cell;width:50%;padding:5px 10px 5px 0}
.muted{color:#657186}
.weekly-logbook-week+.weekly-logbook-week{page-break-before:always}
.week-meta{color:#657186;margin:0 0 18px}
.weekly-logbook-section{margin:18px 0;page-break-inside:auto}
.weekly-logbook-section h2{font-size:14px;margin:0 0 10px}
.weekly-logbook-answer{margin:13px 0;page-break-inside:avoid}
.weekly-logbook-answer p{margin:0;line-height:1.55}
.weekly-logbook-empty{color:#687386;font-style:italic}
</style>
</head>
<body>
<main>
<header class="document-heading">
<h1>Weekly Logbook Collection</h1>
<div>' . weeklyLogbookEscape($internship['internship_title']) . ' · ' . weeklyLogbookEscape($internship['company_name']) . '</div>
</header>
<div class="document-meta">
<div><strong>Student:</strong> ' . weeklyLogbookEscape($logbookStudent['full_name']) . '</div>
<div><strong>Student number:</strong> ' . weeklyLogbookEscape($logbookStudent['student_number']) . '</div>
<div><strong>Registration number:</strong> ' . weeklyLogbookEscape(trim((string)($logbookStudent['registration_number'] ?? '')) ?: 'Not provided') . '</div>
<div><strong>Internship dates:</strong> ' . weeklyLogbookEscape(formatDate($internship['start_date'], 'd M Y')) . ' – ' . weeklyLogbookEscape(formatDate($internship['end_date'], 'd M Y')) . '</div>
</div>';

foreach ($logbooks as $entry) {
    $report = $entry['report'];
    $data = $entry['data'];
    $weekNumber = (int)($data['week_number'] ?? 0);
    if ($weekNumber < 1 && preg_match('/Week (\d+)$/', $report['title'], $matches)) {
        $weekNumber = (int)$matches[1];
    }
    $recordDate = trim((string)($data['record_date'] ?? ''));
    $recordDateLabel = $recordDate !== '' && validateDate($recordDate)
        ? formatDate($recordDate, 'j F, Y')
        : 'Not provided';

    $html .= '<section class="weekly-logbook-week">
        <h2>Week ' . $weekNumber . '</h2>
        <p class="week-meta">Record date: ' . weeklyLogbookEscape($recordDateLabel)
        . ' · Submitted: ' . weeklyLogbookEscape(formatDate($report['submission_date'], 'd M Y')) . '</p>'
        . renderWeeklyLogbookSections($data)
        . '</section>';
}

$html .= '</main></body></html>';

try {
    $options = new \Dompdf\Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);

    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $pdf = $dompdf->output();
    if (strncmp($pdf, '%PDF-', 5) !== 0) {
        throw new RuntimeException('Dompdf did not produce a valid PDF document.');
    }
} catch (Throwable $exception) {
    error_log('Weekly logbook PDF generation failed: ' . $exception->getMessage());
    setFlash('error', 'The weekly logbook PDF could not be generated. Please try again later.');
    redirect($archiveUrl);
    exit;
}

logAction(
    (int)$_SESSION['user_id'],
    'downloaded_weekly_logbook_collection',
    'internship',
    $internshipId,
    'Downloaded ' . count($logbooks) . ' weekly logbooks as one PDF.'
);

$safeStudentNumber = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$logbookStudent['student_number']);
$filename = 'Weekly_Logbooks_' . ($safeStudentNumber ?: 'student') . '_Internship_' . $internshipId . '.pdf';
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
echo $pdf;
exit;
